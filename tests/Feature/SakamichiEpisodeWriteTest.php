<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\{Episode,Broadcast,ReviewAction,EvidenceItem,BroadcastEvidenceLink,Program,Channel};
use App\Services\Media\EpisodeWriteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class SakamichiEpisodeWriteTest extends TestCase
{
    private const URL='http://localhost/episodes';
    private EpisodeWriteService $service;
    private int $program;
    private int $channel;

    private function isolated(callable $test): void
    {
        $this->withoutVite();
        config(['session.driver'=>'array','cache.default'=>'array']);
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', DB::connection()->getDriverName());
        self::assertSame('sakamichi_tv_2027_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC',config('app.timezone'));
        self::assertSame('UTC',date_default_timezone_get());
        self::assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        self::assertSame(1,(int)DB::selectOne('SELECT @@session.foreign_key_checks AS enabled')->enabled);
        self::assertSame(0,DB::transactionLevel());
        DB::beginTransaction();
        try {
            $this->service=app(EpisodeWriteService::class);
            $this->program=Program::create(['canonical_name'=>'放送回検証用'])->id;
            $this->channel=Channel::create(['name'=>'テスト地上波','code'=>'test_'.bin2hex(random_bytes(6)),'broadcast_type'=>'terrestrial'])->id;
            $test();
        } finally { DB::rollBack(); }
        self::assertSame(0,DB::transactionLevel());
    }

    private function episode(?int $version=null): array
    {
        return ($version===null ? ['program_id'=>$this->program,'identifier'=>'  特番-1　'] : ['expected_lock_version'=>$version])
            + ['title'=>'テスト','episode_no'=>'1','content_variant'=>'special','first_tv_verification'=>'unknown',
                'first_tv_aired_at'=>null,'genre_override'=>null,'notes'=>null,'reason'=>'内容確認'];
    }

    private function broadcast(int $version=1,?int $child=null): array
    {
        return ($child===null ? ['identifier'=>'station-1'] : ['expected_row_lock_version'=>$child])
            + ['expected_lock_version'=>$version,'channel_id'=>$this->channel,'air_status'=>'scheduled',
                'broadcast_kind'=>'original','scheduled_start_at'=>'2026-12-31 25:30','original_schedule_text'=>null,
                'actual_start_at'=>null,'actual_end_at'=>null,'rerun_of_broadcast_id'=>null,'reason'=>'予定登録'];
    }

    private function proof(): array
    {
        return ['evidence_source'=>'broadcaster','evidence_url'=>'https://example.invalid/schedule',
            'evidence_note'=>'日時確認済み','checked'=>'1'];
    }

    private function aired(): array
    {
        return ['air_status'=>'aired','actual_start_at'=>'2026-12-31 25:30','actual_end_at'=>'2026-12-31 26:00']+$this->proof();
    }

    private function reject(callable $operation): void
    {
        $before=[Episode::count(),Broadcast::count(),EvidenceItem::count(),BroadcastEvidenceLink::count(),ReviewAction::count()];
        try { $operation(); self::fail('Expected validation error'); }
        catch (ValidationException $error) { self::assertNotEmpty($error->errors()); }
        self::assertSame($before,[Episode::count(),Broadcast::count(),EvidenceItem::count(),BroadcastEvidenceLink::count(),ReviewAction::count()]);
    }

    public function test_identifier_scope_duplicate_key_stability_and_original_schedule(): void
    {
        $this->isolated(function () {
            $s=$this->service;
            $e=$s->createEpisode($this->episode());
            self::assertSame(hash('sha256','特番-1'),$e->logical_episode_key);
            $this->reject(fn()=>$s->createEpisode(['identifier'=>'特番-1']+$this->episode()));
            $p=Program::create(['canonical_name'=>'別の番組']);
            $other=$s->createEpisode(['program_id'=>$p->id]+$this->episode());
            $row=$s->createBroadcast($e->id,$this->broadcast());
            self::assertSame('2026-12-31 16:30:00.000000',$row->getRawOriginal('scheduled_start_at'));
            self::assertSame('2026-12-31 25:30',$row->original_schedule_text);
            self::assertSame(hash('sha256','station-1'),$row->broadcast_key);
            self::assertNull($e->fresh()->first_tv_aired_at);
            $this->reject(fn()=>$s->createBroadcast($e->id,$this->broadcast(2)));
            self::assertSame($row->broadcast_key,$s->createBroadcast($other->id,$this->broadcast())->broadcast_key);
            $updated=$s->updateBroadcast($e->id,$row->id,['scheduled_start_at'=>'2027-01-01 03:00']+$this->broadcast(2,1));
            self::assertSame($row->broadcast_key,$updated->broadcast_key);
            self::assertSame(2,$updated->lock_version);
            self::assertSame(3,$e->fresh()->lock_version);
            $this->assertDatabaseHas('review_actions',['target_type'=>'broadcasts','target_id'=>$row->id,
                'action'=>'update','actor'=>'local_admin','reason'=>'予定登録']);
        });
    }

    public function test_first_air_requires_matching_official_evidence_and_never_uses_oldest_observation(): void
    {
        $this->isolated(function () {
            $s=$this->service;
            $e=$s->createEpisode($this->episode());
            $row=$s->createBroadcast($e->id,$this->aired()+$this->broadcast());
            self::assertNull($e->fresh()->first_tv_aired_at);
            $known=['first_tv_verification'=>'confirmed','first_tv_aired_at'=>'2027-01-01 01:30']+$this->episode(2);
            foreach ([$known,['evidence_source'=>'epg']+$known+$this->proof(),
                ['first_tv_aired_at'=>'2027-01-01 01:31']+$known+$this->proof(),
                ['checked'=>'0']+$known+$this->proof(),
                ['checked'=>'1','evidence_id'=>$row->evidenceLinks()->first()->evidence_item_id]+$known,
                ['first_tv_verification'=>'provisional']+$known] as $bad) {
                $this->reject(fn()=>$s->updateEpisode($e->id,$bad));
            }
            $result=$s->updateEpisode($e->id,$known+$this->proof());
            self::assertSame('first_air',$result->firstTvEvidence->evidence_kind->value);
            self::assertSame('2026-12-31 16:30:00.000000',$result->getRawOriginal('first_tv_aired_at'));
            $this->reject(fn()=>$s->createBroadcast($e->id,['identifier'=>'second','actual_start_at'=>'2026-12-30 19:00']+$this->aired()+$this->broadcast(3)));
            $next=$s->updateEpisode($e->id,['expected_lock_version'=>3,'first_tv_verification'=>'provisional',
                'evidence_id'=>$result->first_tv_evidence_item_id,'checked'=>'1']+$known);
            self::assertSame('provisional',$next->first_tv_verification->value);
        });
    }

    public function test_invalid_times_status_and_input_rejected(): void
    {
        $this->isolated(function () {
            $s=$this->service;
            $e=$s->createEpisode($this->episode());
            foreach ([['scheduled_start_at'=>'2026-02-29 25:00'],['scheduled_start_at'=>'2026-12-31 48:00'],
                ['air_status'=>'aired'],['actual_start_at'=>'2027-01-01 00:00'],['broadcast_key'=>'x'],
                ['reason'=>'　'],['identifier'=>[]],['air_status'=>'invalid'],['actual_end_at'=>'2026-12-31 25:30']+$this->aired(),
                ['actual_end_at'=>null]+$this->aired(),['evidence_url'=>'https://user:pass@example.invalid']+$this->aired(),
                ['air_status'=>'aired','actual_start_at'=>'2027-01-01 01:00','actual_end_at'=>'2027-01-01 02:00']] as $bad) {
                $this->reject(fn()=>$s->createBroadcast($e->id,$bad+$this->broadcast()));
            }
            foreach (['logical_episode_key','crown_override','program_id','merged_into_episode_id','lock_version','identifier'] as $k) {
                $this->reject(fn()=>$s->updateEpisode($e->id,[$k=>'1']+$this->episode(1)));
            }
            self::assertSame(1,$e->fresh()->lock_version);
        });
    }

    public function test_rerun_links_are_scoped_chronological_and_acyclic(): void
    {
        $this->isolated(function () {
            $s=$this->service;
            $e=$s->createEpisode(['first_tv_verification'=>'confirmed','first_tv_aired_at'=>'2026-12-20 20:00']+$this->proof()+$this->episode());
            $other=$s->createEpisode(['identifier'=>'別回']+$this->episode());
            $original=$s->createBroadcast($e->id,['actual_start_at'=>'2026-12-20 20:00','actual_end_at'=>'2026-12-20 21:00']+$this->aired()+$this->broadcast());
            $rerun=['identifier'=>'station-r','broadcast_kind'=>'rerun','rerun_of_broadcast_id'=>$original->id]+$this->aired();
            $this->reject(fn()=>$s->createBroadcast($other->id,$rerun+$this->broadcast()));
            $b=$s->createBroadcast($e->id,$rerun+$this->broadcast(2));
            self::assertSame('rerun',$b->evidenceLinks()->first()->evidence_role->value);
            self::assertSame(2,$e->broadcasts()->count());
            self::assertSame('2026-12-20',$e->fresh()->first_tv_aired_at->format('Y-m-d'));
            $this->reject(fn()=>$s->updateBroadcast($e->id,$b->id,['rerun_of_broadcast_id'=>$b->id,'broadcast_kind'=>'rerun']+$this->aired()+$this->broadcast(3,1)));
            $this->reject(fn()=>$s->updateBroadcast($e->id,$original->id,['broadcast_kind'=>'rerun','rerun_of_broadcast_id'=>$b->id,
                'actual_start_at'=>'2027-01-03 10:00','actual_end_at'=>'2027-01-03 11:00']+$this->aired()+$this->broadcast(3,1)));
        });
    }

    public function test_web_forms_updates_409_old_input_parent_mismatch_and_local_guard(): void
    {
        $this->isolated(function () {
            $this->get(self::URL.'/create')->assertOk()->assertSee('name="_token"',false);
            $this->post(self::URL,$this->episode())->assertRedirect();
            $e=Episode::where('program_id',$this->program)->firstOrFail();
            $url=self::URL.'/'.$e->id;
            $this->get($url.'/edit')->assertOk()->assertSee('放送回を編集');
            $this->patch($url,['title'=>'変更']+$this->episode(1))->assertRedirect($url);
            $this->patch($url,['reason'=>'']+$this->episode(1))->assertSessionHasErrors('reason');
            $this->get($url.'/edit')->assertOk()->assertSee('name="expected_lock_version" value="1"',false);
            $this->patch($url,$this->episode(1))->assertStatus(409);
            $this->get($url.'/broadcasts/create')->assertOk()->assertSee('局別放送を登録');
            $this->post($url.'/broadcasts',$this->broadcast(2))->assertRedirect($url);
            $b=$e->broadcasts()->firstOrFail();
            $child=$url.'/broadcasts/'.$b->id;
            $this->get($child.'/edit')->assertOk()->assertSee('局別放送を編集');
            $this->patch($child,$this->broadcast(3,2))->assertStatus(409);
            $this->patch($child,$this->broadcast(2,1))->assertStatus(409);
            $this->patch($child,$this->aired()+$this->broadcast(3,1))->assertRedirect($url);
            $this->get($url)->assertOk()->assertSee('2027/01/01 01:30:00')->assertSee('未確認・集計保留');
            $other=$this->service->createEpisode(['identifier'=>'other']+$this->episode());
            $wrong=self::URL.'/'.$other->id.'/broadcasts/'.$b->id;
            $this->get($wrong.'/edit')->assertNotFound();
            $this->patch($wrong,$this->broadcast(1,2))->assertNotFound();
            $this->post(self::URL.'?extra=1',$this->episode())->assertStatus(422);
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.1'])->post(self::URL,$this->episode())->assertForbidden();
        });
    }

    public function test_noop_and_merged_protection(): void
    {
        $this->isolated(function () {
            $s=$this->service;
            $e=$s->createEpisode($this->episode());
            $b=$s->createBroadcast($e->id,$this->broadcast());
            $count=ReviewAction::count();
            $s->updateEpisode($e->id,$this->episode(2));
            $s->updateBroadcast($e->id,$b->id,$this->broadcast(2,1));
            self::assertSame($count,ReviewAction::count());
            self::assertSame(2,$e->fresh()->lock_version);
            $other=$s->createEpisode(['identifier'=>'other']+$this->episode());
            $e->merged_into_episode_id=$other->id;
            $e->saveOrFail();
            $this->reject(fn()=>$s->updateEpisode($e->id,$this->episode(2)));
            $this->reject(fn()=>$s->updateBroadcast($e->id,$b->id,$this->broadcast(2,1)));
            $this->get(self::URL.'/'.$e->id.'/edit')->assertStatus(409);
        });
    }

    public function test_parent_audit_failure_rolls_back_every_table(): void
    {
        $this->isolated(function () {
            $e=$this->service->createEpisode($this->episode());
            $counts=fn()=>[ReviewAction::count(),Broadcast::count(),EvidenceItem::count(),BroadcastEvidenceLink::count()];
            $before=$counts();
            $dispatcher=ReviewAction::getEventDispatcher();
            ReviewAction::setEventDispatcher(clone $dispatcher);
            try {
                ReviewAction::creating(static function ($action) {
                    if ($action->target_type==='episodes') { throw new RuntimeException('injected audit failure'); }
                });
                try {
                    $this->service->createBroadcast($e->id,$this->aired()+$this->broadcast());
                    self::fail('audit failure expected');
                } catch (RuntimeException $ex) { self::assertSame('injected audit failure',$ex->getMessage()); }
                self::assertSame($before,$counts());
                self::assertSame(1,$e->fresh()->lock_version);
            } finally { ReviewAction::setEventDispatcher($dispatcher); }
        });
    }
}
