<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\{ReviewAction,SourceDefinition};
use App\Services\Media\{OfflineCollectionService,SourceVersioningService};
use Illuminate\Support\Facades\{DB,Http};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiCoverageWebTest extends TestCase
{
    private const DAY='2027-01-01';

    private function isolated(callable $test): void
    {
        $this->withoutVite();
        config(["session.driver"=>"array","cache.default"=>"array"]);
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
            $s=SourceDefinition::create(['code'=>'fixture_'.bin2hex(random_bytes(6)),'source_type'=>'other']);
            $test(new OfflineCollectionService(),$s);
            self::assertFalse($s->refresh()->enabled);
            Http::assertNothingSent();
        } finally { DB::rollBack(); }
        self::assertSame(0,DB::transactionLevel());
    }

    private const HOME='http://localhost/collectors';
    private const RUNS='http://localhost/collection-runs';

    public function test_missing_month_is_not_zero_appearances_and_reads_do_not_write(): void
    {
        $this->isolated(function($service,$s) {
            $s->update(['notes'=>'<script>unsafe()</script>']);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get(self::HOME.'?source='.$s->id.'&month=2028-02')->assertOk()
                ->assertSee('未調査')->assertSee('実際の出演が0件')->assertSee('成功履歴なし')
                ->assertSee('&lt;script&gt;',false)->assertDontSee('<script>unsafe()',false)
                ->assertViewHas('totals',fn($t)=>$t===['not_checked'=>29]);
            $this->get(self::RUNS.'?source='.$s->id)->assertOk()->assertSee('該当する実行履歴はありません');
            $writes=array_filter(DB::getQueryLog(),fn($q)=>preg_match('/^\s*(insert|update|delete|replace|alter|drop|truncate)\b/i',$q['query']));
            DB::disableQueryLog();
            self::assertSame([],$writes);
        });
    }

    public function test_retry_keeps_old_result_and_version_history(): void
    {
        $this->isolated(function($service,$s) {
            $fail=$service->replay($s->code,self::DAY,'failed');
            $item=['id'=>'article','text'=>'PRIVATE_RAW','url'=>'https://example.invalid/fixture','slots'=>[]];
            $ok=$service->replay($s->code,self::DAY,'complete',[$item]);
            foreach (['partial','unavailable','complete','failed'] as $i=>$state) {
                $service->replay($s->code,'2027-01-0'.($i+2),$state);
            }
            $this->get(self::HOME.'?source='.$s->id.'&month=2027-01')->assertOk()
                ->assertSee(self::RUNS.'/'.$ok['run_id'])->assertDontSee(self::RUNS.'/'.$fail['run_id'].'" ',false)
                ->assertViewHas('totals',fn($t)=>$t['complete']===1 && $t['partial']===1 && $t['failed']===1 &&
                    $t['complete_no_items']===1 && $t['unavailable']===1 && $t['not_checked']===26);
            $this->get(self::RUNS.'/'.$fail['run_id'])->assertOk()->assertSee('失敗')->assertSee('オフライン試験 / failed');
            $this->get(self::RUNS.'/'.$ok['run_id'])->assertOk()->assertSee('第1版')->assertDontSee('PRIVATE_RAW');
            $this->get(self::RUNS.'?source='.$s->id.'&status=partial')->assertOk()->assertSee('一部失敗')
                ->assertViewHas('rows',fn($r)=>$r->total()===1);
        });
    }

    public function test_jst_start_bounds_and_error_escaping(): void
    {
        $this->isolated(function($service,$s) {
            foreach (['2026-12-31 14:59:59','2026-12-31 15:00:00','2027-01-01 15:00:00'] as $ts) {
                $r=$s->collectionRuns()->create(['started_at'=>$ts,'period_from'=>self::DAY,'period_to'=>self::DAY,
                    'status'=>'failed','error_message'=>'<img onerror=alert(1)>','counts_json'=>['private'=>'HIDDEN']]);
            }
            $this->get(self::RUNS.'?source='.$s->id.'&from=2027-01-01&until=2027-01-02')->assertOk()
                ->assertViewHas('rows',fn($r)=>$r->total()===1)->assertSee('2027/01/01 00:00:00');
            $this->get(self::RUNS.'/'.$r->id)->assertOk()->assertSee('&lt;img',false)->assertDontSee('<img onerror',false)->assertDontSee('HIDDEN');
        });
    }

    public function test_read_routes_only_local_and_valid_filters(): void
    {
        $this->isolated(function($service,$s) {
            foreach (['?month=2027-13','?month[]=2027-01','?source=-1','?run=1'] as $q) {
                $this->get(self::HOME.$q)->assertStatus(422);
            }
            foreach (['?from=2027-02-29','?from=2027-01-02&until=2027-01-02','?status=fake','?page=0'] as $q) {
                $this->get(self::RUNS.$q)->assertStatus(422);
            }
            $this->get(self::RUNS.'/0')->assertNotFound();
            $this->post(self::HOME.'/run')->assertNotFound();
            $this->post(self::HOME)->assertStatus(405);
            $this->post(self::RUNS)->assertStatus(405);
            $this->get('http://example.invalid/collectors')->assertForbidden();
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.1'])->get(self::RUNS)->assertForbidden();
        });
    }
}
