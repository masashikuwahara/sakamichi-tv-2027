<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\{ReviewAction,SourceDefinition};
use App\Services\Media\{OfflineCollectionService,OfflineRecoveryService,CoverageRecoveryPlanner};
use Illuminate\Support\Facades\{DB,Http};
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

final class SakamichiOfflineRecoveryTest extends TestCase
{
    private const DAY='2027-01-01';

    private function isolated(callable $test): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql',DB::connection()->getDriverName());
        self::assertSame('sakamichi_tv_2027_test',DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('+00:00',DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        self::assertSame(1,(int)DB::selectOne('SELECT @@foreign_key_checks AS enabled')->enabled);
        self::assertSame(0,DB::transactionLevel());
        Http::preventStrayRequests();
        Http::fake();
        DB::beginTransaction();
        try {
            $this->travelTo(new \DateTimeImmutable("2027-01-04 15:00:00 UTC"));
            $s=SourceDefinition::create(['code'=>'fixture_'.bin2hex(random_bytes(6)),'source_type'=>'other']);
            $test(new OfflineCollectionService(),$s);
            self::assertFalse($s->refresh()->enabled);
            Http::assertNothingSent();
        } finally { $this->travelBack(); DB::rollBack(); }
        self::assertSame(0,DB::transactionLevel());
    }

    private function item(string $text='A'): array
    {
        return ['id'=>'article1','url'=>'https://example.invalid/show','text'=>$text,
            'slots'=>['guest1'=>['raw_member_text'=>'架空出演者','raw_program_text'=>'架空番組','raw_schedule_text'=>$text]]];
    }

    public function test_gaps_and_retry_across_year_boundary_respect_cap(): void
    {
        $this->isolated(function($single,$s) {
            $s->update(['settings_json'=>['max_days_per_run'=>2]]);
            $single->replay($s->code,'2026-12-31','complete');
            $single->replay($s->code,'2027-01-01','failed');
            $single->replay($s->code,'2027-01-02','unavailable');
            $single->replay($s->code,'2027-01-03','partial');
            $single->replay($s->code,'2027-01-04','complete',[$this->item()]);
            $states=['not_checked','partial','failed'];
            $recovery=new OfflineRecoveryService();
            $done=['outcome'=>'complete','items'=>[$this->item()]];
            $first=$recovery->recover($s->code,'2026-12-30','2027-01-10',$states,10,[
                '2026-12-30'=>$done,'2027-01-01'=>['outcome'=>'failed']]);
            self::assertSame(2,$first['limit']);
            self::assertSame(['2026-12-30'=>'not_checked','2027-01-01'=>'failed'],$first['days']);
            self::assertSame(['2027-01-02'],$first['unavailable']);
            self::assertSame('2027-01-03',$first['resume_from']);
            self::assertSame('failed',$first['runs']['2027-01-01']['status']);
            $next=$recovery->recover($s->code,$first['resume_from'],'2027-01-10',$states,2,[
                '2027-01-03'=>$done,'2027-01-05'=>$done]);
            self::assertSame(['2027-01-03'=>'partial','2027-01-05'=>'not_checked'],$next['days']);
            self::assertNull($next['resume_from']);
            $last=$recovery->recover($s->code,'2026-12-30','2027-01-10',['failed'],2,['2027-01-01'=>$done]);
            self::assertSame(['2027-01-01'],array_keys($last['runs']));
            self::assertSame('complete',$last['runs']['2027-01-01']['coverage']);
            self::assertSame([],$recovery->recover($s->code,'2026-12-30','2027-01-10',$states,2,[])['runs']);
            self::assertSame(10,$s->collectionRuns()->count());
            self::assertSame(1,$s->sourceRecords()->sole()->versions()->count());
            self::assertSame(1,$s->sourceRecords()->sole()->appearanceCandidates()->count());
            self::assertSame('unavailable',$s->coverageDays()->where('target_date_jst','2027-01-02')->sole()->coverage_status->value);
        });
    }

    public function test_explicit_rescan_detects_revision_and_keeps_other_sources_separate(): void
    {
        $this->isolated(function($single,$s) {
            $other=SourceDefinition::create(['code'=>$s->code.'_other','source_type'=>'other']);
            $single->replay($s->code,self::DAY,'complete',[$this->item()]);
            $single->replay($other->code,self::DAY,'failed');
            $r=new OfflineRecoveryService();
            self::assertSame([],$r->recover($s->code,self::DAY,self::DAY,['failed'],1,[])['days']);
            $out=$r->recover($s->code,self::DAY,self::DAY,['complete'],1,[
                self::DAY=>['outcome'=>'complete','items'=>[$this->item('B')]]]);
            self::assertSame(1,$out['runs'][self::DAY]['versions_written']);
            self::assertSame(2,$s->sourceRecords()->sole()->appearanceCandidates()->sole()->review_revision);
            self::assertSame('failed',$other->coverageDays()->sole()->coverage_status->value);
            self::assertSame(1,$other->collectionRuns()->count());
        });
    }

    public function test_invalid_requests_and_missing_results_do_not_become_empty_success(): void
    {
        $this->isolated(function($single,$s) {
            $planner=new CoverageRecoveryPlanner();
            foreach ([['2027-02-29','2027-03-01',['failed'],1],['2027-01-02',self::DAY,['failed'],1],
                [self::DAY,self::DAY,[],1],[self::DAY,self::DAY,['unavailable'],1],
                [self::DAY,self::DAY,['not_checked'],0],[self::DAY,self::DAY,['not_checked'],32]] as $args) {
                try { $planner->plan($s,...$args); self::fail('Invalid request accepted'); }
                catch (\InvalidArgumentException $e) { self::assertNotEmpty($e->getMessage()); }
            }
            try {
                (new OfflineRecoveryService())->recover($s->code,self::DAY,'2027-01-02',['not_checked'],2,
                    [self::DAY=>['outcome'=>'complete']]);
                self::fail('Missing fixture');
            } catch (\InvalidArgumentException $e) { self::assertStringContainsString('2027-01-02',$e->getMessage()); }
            self::assertSame(0,$s->coverageDays()->count());
            self::assertSame(0,$s->collectionRuns()->count());
        });
    }

    public function test_second_database_session_blocks_only_same_source(): void
    {
        $this->isolated(function($single,$s) {
            $other=SourceDefinition::create(['code'=>$s->code.'_other','source_type'=>'other']);
            $r=new OfflineRecoveryService();
            $cfg=DB::connection()->getConfig();
            $cfg['name']='sktv_recovery_probe';
            $peer=DB::build($cfg);
            $name='sktv:offline:recovery:'.$s->id;
            try {
                self::assertSame('sakamichi_tv_2027_test',$peer->selectOne('SELECT DATABASE() AS db')->db);
                self::assertNotSame(DB::selectOne('SELECT CONNECTION_ID() AS id')->id,$peer->selectOne('SELECT CONNECTION_ID() AS id')->id);
                self::assertSame(1,(int)$peer->selectOne('SELECT GET_LOCK(?,0) AS ok',[$name],false)->ok);
                try {
                    $r->recover($s->code,self::DAY,self::DAY,['not_checked'],1,[self::DAY=>['outcome'=>'complete']]);
                    self::fail('Concurrent run');
                } catch (ConflictHttpException $e) { self::assertSame(409,$e->getStatusCode()); }
                self::assertSame(0,$s->collectionRuns()->count());
                $r->recover($other->code,self::DAY,self::DAY,['not_checked'],1,[self::DAY=>['outcome'=>'complete']]);
                self::assertSame(1,$other->collectionRuns()->count());
            } finally {
                $peer->selectOne('SELECT RELEASE_LOCK(?) AS released',[$name],false);
                DB::purge($cfg['name']);
            }
        });
    }

    public function test_interruption_retains_previous_day_and_releases_lock(): void
    {
        $this->isolated(function($single,$s) {
            $r=new OfflineRecoveryService();
            $input=[self::DAY=>['outcome'=>'complete'],'2027-01-02'=>['outcome'=>'complete','items'=>[$this->item()]]];
            $events=ReviewAction::getEventDispatcher();
            ReviewAction::setEventDispatcher(clone $events);
            try {
                ReviewAction::creating(fn()=>false);
                $r->recover($s->code,self::DAY,'2027-01-02',['not_checked'],2,$input);
                self::fail('Expected write failure');
            } catch (\RuntimeException $e) { self::assertSame('Offline write aborted.',$e->getMessage()); }
            finally { ReviewAction::setEventDispatcher($events); }
            self::assertSame(1,$s->collectionRuns()->count());
            self::assertSame(self::DAY,$s->coverageDays()->sole()->target_date_jst);
            self::assertSame(1,(int)DB::selectOne('SELECT IS_FREE_LOCK(?) AS ok',['sktv:offline:recovery:'.$s->id],false)->ok);
            $out=$r->recover($s->code,self::DAY,'2027-01-02',['not_checked'],2,$input);
            self::assertSame(['2027-01-02'],array_keys($out['runs']));
            self::assertSame(2,$s->collectionRuns()->count());
        });
    }

    public function test_nested_execution_is_rejected_on_same_session(): void
    {
        $this->isolated(function($single,$s) {
            $name='sktv:offline:recovery:'.$s->id;
            try {
                self::assertSame(1,(int)DB::selectOne('SELECT GET_LOCK(?,0) AS ok',[$name],false)->ok);
                try {
                    (new OfflineRecoveryService())->recover($s->code,self::DAY,self::DAY,['not_checked'],1,[self::DAY=>['outcome'=>'complete']]);
                    self::fail('Nested recovery');
                } catch (ConflictHttpException $e) { self::assertSame(409,$e->getStatusCode()); }
                self::assertSame(0,$s->collectionRuns()->count());
            } finally {
                DB::selectOne('SELECT RELEASE_LOCK(?) AS released',[$name],false);
            }
        });
    }
}
