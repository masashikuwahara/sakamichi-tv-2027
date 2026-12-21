<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Models\{AppearanceCandidate as Candidate,ReviewAction};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiMusicPerformanceTest extends TestCase
{
    private const URL = 'http://localhost/music-performances';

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
        try { $this->travelTo(now()->setDate(2028,2,1)); $test($this->setupData()); }
        finally { $this->travelBack(); DB::rollBack(); }
        self::assertSame(0, DB::transactionLevel());
    }

    private function evidence(string $kind): int
    {
        return F::insert('evidence_items',['evidence_kind'=>$kind,'source_class'=>'broadcaster','url'=>'https://example.invalid/official',
            'observed_at'=>'2027-02-01 00:00:00','excerpt_or_note'=>'公式記録']);
    }

    private function setupData(): array
    {
        $f=F::create();
        DB::table('programs')->where('id',$f['program'])->update(['crown_review_evidence_id'=>$this->evidence('crown')]);
        foreach (['e1','e2','old'] as $key) {
            DB::table('episodes')->where('id',$f[$key])->update(['first_tv_evidence_item_id'=>$this->evidence('first_air')]);
            $ids=DB::table('broadcasts')->where('episode_id',$f[$key])->pluck('id');
            DB::table('broadcasts')->whereIn('id',$ids)->update(['actual_end_at'=>DB::raw('DATE_ADD(actual_start_at, INTERVAL 1 HOUR)')]);
            DB::table('broadcast_evidence_links')->whereIn('broadcast_id',$ids)->update(['evidence_item_id'=>$this->evidence('broadcast')]);
        }
        return $f;
    }

    private function data(array $f): array
    {
        return ['episode_id'=>$f['e1'],'revision'=>(new \App\Services\Media\EpisodeRevision())->digest([$f['e1']]),
            'quality'=>'confirmed','group_id'=>$f['g']['nogi'],'songs'=>"曲A\r\n曲B\n曲C",'reason'=>'番組記録で確認',
            'source_class'=>'program_official','url'=>'https://example.invalid/music','excerpt_or_note'=>'放送後確認','checked'=>'1'];
    }

    public function test_three_songs_one_row_no_personal_appearances(): void
    {
        $this->isolated(function($f) {
            $original=DB::table('appearances')->orderBy('id')->get()->toJson();
            $this->get(self::URL.'/create')->assertOk()->assertSee('登録状況を確認');
            $this->get(self::URL.'/create?episode_id='.$f['e1'])->assertOk()->assertSee('歌唱1件を登録');
            $d=$this->data($f);
            $response=$this->post(self::URL,$d);
            $p=\App\Models\GroupPerformance::where('episode_id',$f['e1'])->where('group_id',$d['group_id'])->sole();
            $response->assertRedirect(self::URL.'/'.$p->id);
            self::assertSame('performance',$p->evidenceItem->evidence_kind->value);
            self::assertSame(['曲A','曲B','曲C'],$p->songs()->orderBy('performance_order')->pluck('song_title')->all());
            $this->get(self::URL.'/'.$p->id)->assertOk()->assertSee('3曲')->assertSee('曲目を追記');
            $this->get(self::URL.'?group='.$d['group_id'])->assertOk()->assertSeeInOrder(['曲A','曲B','曲C']);
            self::assertSame($original,DB::table('appearances')->orderBy('id')->get()->toJson());
            $this->post(self::URL,$d)->assertStatus(409);
            $this->post(self::URL,$this->data($f))->assertStatus(409);
            $p->lifecycle_status='revoked'; $p->saveOrFail();
            $this->post(self::URL,$this->data($f))->assertStatus(409);
        });
    }

    public function test_ordered_append_and_conflict(): void
    {
        $this->isolated(function($f) {
            $d=$this->data($f);
            $this->post(self::URL,['quality'=>'provisional']+$d)->assertRedirect();
            $p=\App\Models\GroupPerformance::where('episode_id',$f['e1'])->where('group_id',$d['group_id'])->sole();
            $url=self::URL.'/'.$p->id;
            $append=['episode_id'=>$f['e1'],'revision'=>$this->data($f)['revision'],'reason'=>'曲目追記','songs'=>'<曲D>','checked'=>'1'];
            $this->post($url.'/songs',$append)->assertRedirect($url);
            $this->post($url.'/songs',$append)->assertStatus(409);
            $this->get($url)->assertOk()->assertSee('簡易採用')->assertSee('4. &lt;曲D&gt;',false);
            self::assertSame(2,$p->refresh()->lock_version);
            self::assertSame(2,ReviewAction::where('target_type','group_performances')->where('target_id',$p->id)->count());
        });
    }

    public function test_reject_incomplete_and_unsafe_input(): void
    {
        $this->isolated(function($f) {
            $d=$this->data($f);
            foreach (['checked'=>0,'reason'=>'　','url'=>'https://u:p@example.invalid','source_class'=>'other','songs'=>str_repeat('曲',256),'member_id'=>1] as $k=>$v) {
                $this->post(self::URL,[$k=>$v]+$d)->assertStatus(422);
            }
            DB::table('broadcasts')->where('episode_id',$f['e1'])->update(['actual_end_at'=>null]);
            $this->post(self::URL,$d)->assertStatus(409);
            $this->post(self::URL,$this->data($f))->assertStatus(422);
        });
    }

    public function test_audit_failure_rolls_back_songs_proof_and_entry(): void
    {
        $this->isolated(function($f) {
            $tables=['group_performances','group_performance_songs','evidence_items','review_actions'];
            $counts=fn()=>array_map(fn($t)=>DB::table($t)->count(),$tables);
            $old=$counts();
            $events=ReviewAction::getEventDispatcher();
            ReviewAction::setEventDispatcher(clone $events);
            try {
                ReviewAction::creating(fn($a)=>$a->target_type!=='group_performance_songs' || $a->new_values['performance_order']!==3);
                (new \App\Services\Media\MusicPerformanceService())->save($this->data($f));
                self::fail('監査中止が必要です');
            } catch (\RuntimeException $e) {
                self::assertSame('監査保存中止',$e->getMessage());
            } finally { ReviewAction::setEventDispatcher($events); }
            self::assertSame($old,$counts());
        });
    }
}
