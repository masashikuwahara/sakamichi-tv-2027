<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Episode;
use Illuminate\Support\Facades\DB;
use App\Models\ReviewAction;
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiEpisodeReconciliationTest extends TestCase
{
    private const URL = 'http://localhost/episodes';
    private int $beforeAudit;

    private function isolated(callable $test): void
    {
        $this->withoutVite();
        config(['session.driver'=>'array','cache.default'=>'array']);
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', DB::connection()->getDriverName());
        self::assertSame('sakamichi_tv_2027_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC', config('app.timezone'));
        self::assertSame('UTC', date_default_timezone_get());
        self::assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        self::assertSame(1, (int) DB::selectOne('SELECT @@session.foreign_key_checks AS enabled')->enabled);
        self::assertSame(0, DB::transactionLevel());
        DB::beginTransaction();
        try { $fixture=F::create(); $this->beforeAudit=ReviewAction::count(); $test($fixture); }
        finally { DB::rollBack(); }
        self::assertSame(0, DB::transactionLevel());
    }

    private function pair(array $f): array
    {
        $proof=F::insert('evidence_items',['url'=>'https://example.invalid/first','evidence_kind'=>'first_air',
            'source_class'=>'broadcaster','observed_at'=>'2027-01-01 00:00:00','excerpt_or_note'=>'初回公式']);
        $e=Episode::findOrFail($f['e1']);
        $e->update(['first_tv_evidence_item_id'=>$proof,'content_variant'=>'standard']);
        $t=$e->replicate();
        $t->logical_episode_key=hash('sha256','duplicate');
        $t->saveOrFail();
        $c=F::insert('appearance_candidates',['episode_id'=>$e->id,'appearance_id'=>$f['a1'],'candidate_key'=>hash('sha256','transfer')]);
        F::insert('candidate_evidence_links',['candidate_id'=>$c,'evidence_item_id'=>$f['ev']]);
        return [self::URL.'/'.$e->id,$t->id,$c,$proof];
    }

    private function plan(string $url,int $target): array
    {
        $r=$this->post($url.'/merge-preview',['version'=>1,'target_episode_id'=>$target])->assertOk()->assertSee('統合を確定');
        return ['ticket'=>$r->viewData('ticket'),'reason'=>'根拠を確認','confirmed'=>'1'];
    }

    private function splitPlan(string $url,int $proof): array
    {
        $rows=$this->get($url.'/reconcile')->viewData('source')['rows'];
        $choices=[];
        foreach ($rows as $k=>$r) { $choices[$k]=$k[0]==='b' ? 'keep':'move'; }
        $r=$this->post($url.'/split-preview',compact('choices')+['version'=>1])->assertOk()->assertSee('分割を確定');
        return ['ticket'=>$r->viewData('ticket'),'reason'=>'別の内容','confirmed'=>'1','new'=>[
            'identifier'=>'split-A','title'=>'別の回','episode_no'=>null,'content_variant'=>'standard','genre_override'=>null,
            'first_tv_verification'=>'confirmed','first_tv_aired_at'=>'2026-12-31 24:30','evidence_id'=>$proof]];
    }

    public function test_merge_preserves_ids_proofs_songs_and_audit(): void
    {
        $this->isolated(function($f) {
            [$url,$target,$c]=$this->pair($f);
            $input=$this->plan($url,$target);
            $this->post($url.'/merge',$input)->assertRedirect(self::URL.'/'.$target);
            self::assertSame($target,Episode::find($f['e1'])->merged_into_episode_id);
            self::assertSame(2,Episode::find($target)->lock_version);
            foreach (['appearances'=>2,'group_performances'=>1,'broadcasts'=>2,'appearance_candidates'=>1] as $table=>$count) {
                self::assertSame($count,DB::table($table)->where('episode_id',$target)->count());
            }
            $this->assertDatabaseHas('appearance_candidates',['id'=>$c,'appearance_id'=>$f['a1'],'review_revision'=>2]);
            $this->assertDatabaseHas('candidate_evidence_links',['candidate_id'=>$c,'evidence_item_id'=>$f['ev']]);
            $this->assertDatabaseHas('appearances',['id'=>$f['a1'],'episode_id'=>$target,'lock_version'=>2]);
            self::assertSame(3,DB::table('group_performance_songs')->where('group_performance_id',$f['performance'])->count());
            self::assertSame(8,ReviewAction::where('reason','like',"[merge #% → #$target] %")->where('action','merge')->count());
            $this->post($url.'/merge',$input)->assertStatus(409);
            $this->get($url)->assertOk()->assertSee('統合済み');
        });
    }

    public function test_split_moves_only_assigned_rows_and_keeps_original(): void
    {
        $this->isolated(function($f) {
            [$url,$target,$c,$proof]=$this->pair($f);
            $input=$this->splitPlan($url,$proof);
            $this->post($url.'/split',$input)->assertRedirect();
            $dest=Episode::where('logical_episode_key',hash('sha256','split-A'))->firstOrFail();
            $old=Episode::find($f['e1']);
            self::assertNull($old->merged_into_episode_id);
            self::assertSame(2,$old->broadcasts()->count());
            self::assertSame(2,$old->lock_version);
            self::assertSame(0,$dest->broadcasts()->count());
            self::assertSame(2,$dest->appearances()->count());
            self::assertSame(1,$dest->groupPerformances()->count());
            $this->assertDatabaseHas('appearance_candidates',['id'=>$c,'episode_id'=>$dest->id,'review_revision'=>2]);
            self::assertSame(5,ReviewAction::where('reason','like',"[split #% → #$dest->id] %")->where('action','split')->count());
            $this->post($url.'/split',$input)->assertStatus(409);
        });
    }

    public function test_stale_evidence_songs_target_and_new_collision_block_merge(): void
    {
        $this->isolated(function($f) {
            [$url,$target,$c,$proof]=$this->pair($f);
            foreach ([
                fn()=>DB::table('evidence_items')->where('id',$proof)->update(['excerpt_or_note'=>'変更']),
                fn()=>DB::table('group_performance_songs')->where('group_performance_id',$f['performance'])->update(['song_title'=>'改題']),
                fn()=>Episode::whereKey($target)->increment('lock_version'),
                fn()=>F::insert('group_performances',['episode_id'=>$target,'group_id'=>$f['g']['aoba'],'verification_status'=>'confirmed','evidence_item_id'=>$proof]),
            ] as $edit) {
                $input=$this->plan($url,$target);
                $edit();
                $this->post($url.'/merge',$input)->assertStatus(409);
            }
            $r=$this->post($url.'/merge-preview',['version'=>1,'target_episode_id'=>$target])->assertDontSee('統合を確定');
            self::assertNull($r->viewData('ticket'));
            self::assertNull(Episode::find($f['e1'])->merged_into_episode_id);
            self::assertSame($this->beforeAudit,ReviewAction::count());
        });
    }

    public function test_tamper_missing_reason_wrong_route_and_remote_guard(): void
    {
        $this->isolated(function($f) {
            [$url,$target]=$this->pair($f);
            $input=$this->plan($url,$target);
            $this->post($url.'/merge',['ticket'=>'fake']+$input)->assertStatus(409);
            $this->post(self::URL.'/'.$target.'/merge',$input)->assertStatus(409);
            $this->post($url.'/split',$input+['new'=>['title'=>'x']])->assertStatus(409);
            $this->post($url.'/merge',$input+['target'=>1])->assertStatus(422);
            foreach (['reason','confirmed'] as $key) {
                $this->post($url.'/merge',[$key=>'']+$input)->assertSessionHasErrors($key);
            }
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.3'])->post($url.'/merge',$input)->assertForbidden();
            self::assertSame($this->beforeAudit,ReviewAction::count());
        });
    }

    public function test_split_rolls_back_new_episode_and_new_proof_when_dates_change(): void
    {
        $this->isolated(function($f) {
            [$url,$target,$c,$proof]=$this->pair($f);
            $input=$this->splitPlan($url,$proof);
            $input['new']=array_replace($input['new'],['first_tv_aired_at'=>'2027-02-01 00:00','evidence_id'=>null,
                'evidence_source'=>'broadcaster','evidence_url'=>'https://example.invalid/rollback','evidence_note'=>'確認']);
            $this->post($url.'/split',$input)->assertStatus(409)->assertSee('再審査');
            $this->assertDatabaseMissing('episodes',['logical_episode_key'=>hash('sha256','split-A')]);
            $this->assertDatabaseMissing('evidence_items',['url'=>'https://example.invalid/rollback']);
            self::assertSame($this->beforeAudit,ReviewAction::count());
        });
    }

    public function test_last_audit_failure_rolls_back_all_transfers(): void
    {
        $this->isolated(function($f) {
            [$url,$target]=$this->pair($f);
            $input=$this->plan($url,$target);
            $events=ReviewAction::getEventDispatcher();
            ReviewAction::setEventDispatcher(clone $events);
            try {
                ReviewAction::creating(function($record) use ($target) {
                    if ($record->target_type==='episodes' && $record->target_id===$target) { throw new \RuntimeException('audit failure'); }
                });
                $this->withoutExceptionHandling();
                try {
                    $this->post($url.'/merge',$input);
                    self::fail('missing exception');
                } catch (\RuntimeException $ex) { self::assertSame('audit failure',$ex->getMessage()); }
                self::assertSame($this->beforeAudit,ReviewAction::count());
                self::assertNull(Episode::find($f['e1'])->merged_into_episode_id);
                self::assertSame(0,Episode::find($target)->broadcasts()->count());
                self::assertSame(2,Episode::find($f['e1'])->appearances()->count());
            } finally { ReviewAction::setEventDispatcher($events); }
        });
    }

    public function test_split_with_new_evidence_and_broadcast_checks(): void
    {
        $this->isolated(function($f) {
            [$url,$target,$c,$proof]=$this->pair($f);
            $rows=$this->get($url.'/reconcile')->viewData('source')['rows'];
            $choices=array_fill_keys(array_keys($rows),'keep');
            $key=array_key_first($rows);
            $choices[$key]='move';
            $ticket=$this->post($url.'/split-preview',['version'=>1,'choices'=>$choices])->assertOk()->viewData('ticket');
            $new=['identifier'=>'new-'.bin2hex(random_bytes(6)),'episode_no'=>'1','title'=>'番組','content_variant'=>'standard',
                'first_tv_verification'=>'confirmed','genre_override'=>null,'first_tv_aired_at'=>'2027-01-02 00:30',
                'evidence_source'=>'program_official','evidence_url'=>'https://example.invalid/new-air','evidence_note'=>'日時照合'];
            $data=['reason'=>'別内容の初回','ticket'=>$ticket,'confirmed'=>'1'];
            $this->post($url.'/split',$data+['new'=>$new])->assertSessionHasErrors('actual_start_at');
            self::assertSame($this->beforeAudit,ReviewAction::count());
            $new['first_tv_aired_at']='2027-01-01 00:30';
            $this->post($url.'/split',$data+['new'=>$new])->assertRedirect();
            $dest=Episode::where('logical_episode_key',hash('sha256',$new['identifier']))->firstOrFail();
            self::assertNotSame($proof,$dest->first_tv_evidence_item_id);
            self::assertSame(1,$dest->broadcasts()->count());
            self::assertSame((int)substr($key,1),$dest->broadcasts()->first()->id);
            self::assertSame($this->beforeAudit+4,ReviewAction::count());
        });
    }
}
