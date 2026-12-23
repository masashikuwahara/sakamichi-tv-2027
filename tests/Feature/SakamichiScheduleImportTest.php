<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\{ReviewAction,SourceDefinition};
use App\Services\Media\{ScheduleImportService,HinataSchedule};
use Illuminate\Support\Facades\{DB,Http};
use Database\Seeders\SakamichiMasterSeeder;
use Tests\TestCase;

final class SakamichiScheduleImportTest extends TestCase
{
    private const CODE=HinataSchedule::SOURCE;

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
            (new SakamichiMasterSeeder())->run();
            $s=SourceDefinition::where("code",self::CODE)->sole();
            $test(new ScheduleImportService(),$s);
            self::assertFalse($s->refresh()->enabled);
            Http::assertNothingSent();
        } finally { DB::rollBack(); }
        self::assertSame(0,DB::transactionLevel());
    }

    private function page(string $name='A',string $extra=''): string
    {
        return '<html><body>2027年1月<div>1金</div><a href="/s/official/media/detail/912345678?ima=01">'
            .'テレビ 24:30～ 架空局「'.$name.'」</a>'.$extra.'</body></html>';
    }

    public function test_preview_repeat_and_no_implicit_broadcast_or_coverage(): void
    {
        $this->isolated(function($service,$s) {
            $n=$s->collectionRuns()->count();
            $coverage=$s->coverageDays()->count();
            $actual=DB::table('appearances')->count();
            $args=[self::CODE,'2027-01',$this->page()];
            self::assertFalse($service->import(...$args)['saved']);
            self::assertSame($n,$s->collectionRuns()->count());
            $first=$service->import(...$args,save:true);
            self::assertSame([1,1,'partial'],[$first['versions_written'],$first['candidates_upserted'],$first['status']]);
            $again=$service->import(self::CODE,'2027-01',str_replace('ima=01','ima=02',$args[2]),true);
            self::assertSame([0,0],[$again['versions_written'],$again['candidates_upserted']]);
            $v=$s->collectionRuns()->findOrFail($first['run_id'])->sourceRecordVersions()->sole();
            $proof=$v->evidenceItems()->sole();
            self::assertSame('group_official',$proof->source_class->value);
            self::assertSame('other',$proof->evidence_kind->value);
            self::assertSame(1,$proof->candidateLinks()->count());
            self::assertSame($actual,DB::table('appearances')->count());
            self::assertSame($coverage,$s->coverageDays()->count());
            self::assertSame($n+2,$s->collectionRuns()->count());
            $this->withoutVite();
            $this->get('/collection-runs/'.$first['run_id'])->assertOk()->assertSee('候補');
        });
    }

    public function test_revision_a_b_a_preserves_the_review_and_marks_recheck(): void
    {
        $this->isolated(function($service,$s) {
            $ids=[];
            foreach (['A','B','A'] as $title) {
                $run=$service->import(self::CODE,'2027-01',$this->page($title),true);
                $v=$s->collectionRuns()->findOrFail($run['run_id'])->sourceRecordVersions()->sole();
                $ids[]=$v->evidenceItems()->sole()->candidateLinks()->sole()->candidate_id;
                if (count($ids)===1) {
                    DB::table('appearance_candidates')->where('id',$ids[0])->update(['review_status'=>'awaiting_evidence']);
                }
            }
            self::assertCount(1,array_unique($ids));
            $c=DB::table('appearance_candidates')->find($ids[0]);
            self::assertSame('awaiting_evidence',$c->review_status);
            self::assertSame(3,$c->review_revision);
            self::assertNotNull($c->requires_recheck_at);
            self::assertSame('架空局「A」',$c->raw_program_text);
            self::assertNull($c->appearance_id);
            self::assertSame(3,DB::table('source_record_versions')->where('source_record_id',$c->source_record_id)->count());
        });
    }

    public function test_unsafe_sources_and_parse_warnings_leave_no_history(): void
    {
        $this->isolated(function($service,$s) {
            $n=$s->collectionRuns()->count();
            foreach (['aoba_official_schedule'=> $this->page(),self::CODE=>$this->page('A','<a href="/unknown">テレビ 12:30～ 番組</a>')] as $code=>$html) {
                try { $service->import($code,'2027-01',$html,true); self::fail('unexpected success'); }
                catch (\InvalidArgumentException|\UnexpectedValueException $e) { self::assertNotEmpty($e->getMessage()); }
            }
            self::assertSame($n,$s->collectionRuns()->count());
        });
    }

    public function test_lock_conflict_does_not_change_records(): void
    {
        $this->isolated(function($service,$s) {
            $lock='sktv:collection:'.self::CODE;
            DB::selectOne('SELECT GET_LOCK(?,0) AS locked',[$lock]);
            $n=$s->collectionRuns()->count();
            try { $service->import(self::CODE,'2027-01',$this->page(),true); self::fail('unexpected success'); }
            catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e) { self::assertSame(409,$e->getStatusCode()); }
            finally { DB::selectOne('SELECT RELEASE_LOCK(?) AS released',[$lock]); }
            self::assertSame($n,$s->collectionRuns()->count());
        });
    }

    public function test_mid_batch_failure_rolls_back_and_releases_lock(): void
    {
        $this->isolated(function($service,$s) {
            $n=$s->collectionRuns()->count();
            $records=$s->sourceRecords()->count();
            $original=\App\Models\AppearanceCandidate::getEventDispatcher();
            \App\Models\AppearanceCandidate::setEventDispatcher(clone $original);
            $calls=0;
            try {
                \App\Models\AppearanceCandidate::creating(function() use (&$calls) {
                    if (++$calls===2) { throw new \RuntimeException('abort_test'); }
                });
                $service->import(self::CODE,'2027-01',$this->page('A','<a href="/s/official/media/detail/912345679">テレビ 21:00～ 番組</a>'),true);
                self::fail('unexpected success');
            } catch (\RuntimeException $e) { self::assertSame('abort_test',$e->getMessage()); }
            finally { \App\Models\AppearanceCandidate::setEventDispatcher($original); }
            self::assertSame($n,$s->collectionRuns()->count());
            self::assertSame($records,$s->sourceRecords()->count());
            self::assertSame(1,$service->import(self::CODE,'2027-01',$this->page(),true)['versions_written']);
        });
    }

    public function test_local_pre_2027_and_wrong_database_are_blocked(): void
    {
        $this->isolated(function($service,$s) {
            $before=$s->collectionRuns()->count();
            $app=app();
            $old=$app['env'];
            try {
                $app['env']='local';
                $page=str_replace(['2027年1月','1金'],['2026年12月','1火'],$this->page());
                self::assertFalse($service->import(self::CODE,'2026-12',$page)['saved']);
                foreach (['2026-12'=>[$page,'PRE_2027_PREVIEW_ONLY'],'2027-01'=>[$this->page(),'DB_GUARD']] as $month=>[$html,$message]) {
                    try { $service->import(self::CODE,$month,$html,true); self::fail('unexpected write'); }
                    catch (\LogicException $e) { self::assertSame($message,$e->getMessage()); }
                }
            } finally { $app['env']=$old; }
            self::assertSame($before,$s->collectionRuns()->count());
        });
    }
}
