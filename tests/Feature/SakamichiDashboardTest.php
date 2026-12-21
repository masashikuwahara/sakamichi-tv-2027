<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Services\Media\{AggregationRunService as Runs,OfflineCollectionService};
use App\Models\{AggregationRun,SourceDefinition};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiDashboardTest extends TestCase
{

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
        DB::table("group_performances")->where("id",$f["performance"])->update(["evidence_item_id"=>$this->evidence("performance")]);
        return $f;
    }

    private function saveRun(array $scopes=Runs::SCOPES): AggregationRun
    {
        $r=(new Runs())->execute(['from'=>'2027-01-01','to'=>'2027-02-01'],'2027-v1',$scopes);
        return AggregationRun::findOrFail($r['run_id']);
    }

    public function test_unaggregated_is_distinct_from_empty_success_and_future_days(): void
    {
        $this->isolated(function($f) {
            $this->travelTo(new \DateTimeImmutable('2026-12-31 14:59:59 UTC'));
            $this->get('/?from=2027-01-01&until=2027-02-01')->assertOk()
                ->assertSee('未集計')->assertSee('対象期間はまだ始まっていません')->assertViewHas('days',0)
                ->assertViewHas('total',fn($n)=>$n===null);
            $this->travelTo(new \DateTimeImmutable('2026-12-31 15:00:00 UTC'));
            $this->saveRun();
            $this->get('/')->assertOk()->assertViewHas('days',1)->assertViewHas('total',fn($n)=>$n===0)
                ->assertSee('該当データなし');
        });
    }

    public function test_latest_success_only_and_never_double_counts_scopes_or_music(): void
    {
        $this->isolated(function($f) {
            $run=$this->saveRun();
            DB::table('aggregation_runs')->insert(['status'=>'failed']+array_diff_key($run->getRawOriginal(),
                array_flip(['id','summary_json','input_manifest_json','dataset_fingerprint','generated_at'])));
            DB::table('appearances')->where('id',$f['a1'])->update(['lifecycle_status'=>'revoked']);
            $this->get('/')->assertOk()->assertViewHas('total',3)->assertViewHas('run',fn($row)=>$row->id===$run->id)
                ->assertViewHas('byGroup',fn($g)=>array_column($g,'total')===[1,1,null,1])
                ->assertSee(substr($run->dataset_fingerprint,0,12))->assertSee('確認済み　2')->assertSee('簡易採用　1');
            $this->saveRun(['group_music']);
            $this->get('/')->assertOk()->assertSee('出演人回は未集計')->assertViewHas('total',fn($n)=>$n===null);
            $this->saveRun(['member_by_group']);
            $this->get('/')->assertOk()->assertViewHas('total',2);
            $this->saveRun(['member_total']);
            $this->get('/')->assertOk()->assertViewHas('total',2)->assertViewHas('grouped',false);
        });
    }

    public function test_candidate_counts_and_source_day_statuses(): void
    {
        $this->isolated(function($f) {
            $source=SourceDefinition::create(['code'=>'fixture_'.bin2hex(random_bytes(6)),'source_type'=>'other']);
            $service=new OfflineCollectionService();
            foreach (['complete','unavailable','failed','partial'] as $n=>$outcome) {
                $service->replay($source->code,'2027-01-0'.($n+1),$outcome);
            }
            $before=DB::table('appearance_candidates')->whereIn('review_status',['new','awaiting_evidence'])->count();
            $flagged=DB::table('appearance_candidates')->whereNotNull('requires_recheck_at')->count();
            foreach (['new','awaiting_evidence','rejected'] as $state) {
                F::insert('appearance_candidates',['candidate_key'=>bin2hex(random_bytes(32)),'review_status'=>$state,
                    'requires_recheck_at'=>$state==='new'?now('UTC'):null]);
            }
            $this->get('/?from=2027-01-01&until=2027-01-06')->assertOk()
                ->assertViewHas('candidates',fn($rows)=>$rows->sum()===$before+2)
                ->assertViewHas('recheck',$flagged+1)->assertSee('review_status=awaiting_evidence')
                ->assertSee('recheck=yes')->assertSee('status=failed')
                ->assertViewHas('sources',function($rows) use ($source) {
                    $c=$rows->firstWhere('id',$source->id)['counts'];
                    foreach (['complete_no_items','unavailable','failed','partial','not_checked'] as $key) {
                        self::assertSame(1,(int)$c[$key]);
                    }
                    return true;
                });
        });
    }

    public function test_local_read_only_and_strict_dates(): void
    {
        $this->isolated(function($f) {
            $this->saveRun();
            foreach (['from=2027-01-01','until=2028-01-01','from=2027-01-01&until=2027-01-01','from=2027-02-29&until=2028-01-01','save=1'] as $query) {
                $this->get('/?'.$query)->assertStatus(422);
            }
            $this->post('/')->assertStatus(405);
            $sql=[];
            DB::listen(static function($q) use (&$sql) { $sql[]=$q->sql; });
            $this->get('/')->assertOk()->assertSee('aria-current="page"',false);
            self::assertNotEmpty($sql);
            self::assertSame([],array_filter($sql,fn($s)=>!preg_match('/^select\b/i',trim($s))));
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.10'])->get('/')->assertForbidden();
        });
    }
}
