<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Services\Media\{AggregationRunService as Runs,AggregationManifest};
use App\Models\{AggregationRun,AggregationResult};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiRankingWebTest extends TestCase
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

    private const FORM=['from'=>'2027-01-01','until'=>'2027-02-01','rule'=>'2027-v1','scopes'=>Runs::SCOPES];

    public function test_preview_save_and_rule_history(): void
    {
        $this->isolated(function($f) {
            $n=AggregationRun::count();
            $this->get('/aggregations')->assertOk()->assertSee('試算する');
            $this->get('/rules')->assertOk()->assertSee('2027-v1')->assertSee('固定済み');
            $this->post('/aggregations',self::FORM+['action'=>'preview'])->assertOk()->assertSee('対象 3 人回')->assertSee('歌唱 1 回');
            self::assertSame($n,AggregationRun::count());
            $response=$this->post('/aggregations',self::FORM+['action'=>'save']);
            $run=AggregationRun::orderByDesc('id')->firstOrFail();
            $response->assertStatus(303)->assertRedirect('/aggregations/'.$run->id);
            $this->get('/aggregations/'.$run->id)->assertOk()->assertSee($run->dataset_fingerprint);
            $this->get('/aggregations')->assertOk()->assertSee('#'.$run->id.' 詳細');
            self::assertSame($n+1,AggregationRun::count());
        });
    }

    public function test_success_snapshot_survives_rename_and_revocation(): void
    {
        $this->isolated(function($f) {
            $run=$this->saveRun();
            $url='/rankings/'.$run->id;
            $this->get($url)->assertOk()->assertSee('テスト出演者A')->assertDontSee('入力が変わりました');
            DB::table('members')->where('id',$f['member'])->update(['canonical_name'=>'改名後']);
            DB::table('appearances')->where('id',$f['a2'])->update(['lifecycle_status'=>'revoked']);
            $this->get($url)->assertOk()->assertSee('入力が変わりました')->assertSee('テスト出演者A')->assertDontSee('改名後')
                ->assertViewHas('rows',fn($rows)=>$rows->first()->total===2);
            $new=$this->saveRun();
            $this->get('/rankings?from=2027-01-01&until=2027-02-01')->assertOk()->assertSee('改名後')
                ->assertViewHas('run',fn($r)=>$r->id===$new->id);
            $this->get($url)->assertOk()->assertSee('テスト出演者A');
            $this->get('/rankings?from=2032-01-01&until=2032-02-01')->assertOk()->assertSee('指定期間の保存結果がありません');
        });
    }

    public function test_scopes_group_filter_and_missing_scope(): void
    {
        $this->isolated(function($f) {
            $run=$this->saveRun();
            $url='/rankings/'.$run->id.'?scope=';
            $this->get($url.'member_by_group&group='.$f['g']['sakura'])->assertOk()
                ->assertViewHas('rows',fn($rows)=>$rows->total()===1 && $rows->first()->member_id===$f['member2']);
            $this->get($url.'group_total')->assertOk()->assertViewHas('rows',fn($rows)=>$rows->total()===3);
            $this->get($url.'group_music')->assertOk()->assertSee('歌唱回数')->assertDontSee('テスト出演者A');
            $music=$this->saveRun(['group_music']);
            $this->get('/rankings/'.$music->id.'?scope=member_total')->assertNotFound();
            $this->get('/rankings/'.$music->id)->assertOk()->assertSee('青葉坂46');
        });
    }

    public function test_unfinished_and_failed_never_publish(): void
    {
        $this->isolated(function($f) {
            $saved=$this->saveRun();
            foreach (['running','failed','queued'] as $status) {
                $id=DB::table('aggregation_runs')->insertGetId(['status'=>$status]+
                    array_diff_key($saved->getRawOriginal(),array_flip(['id','generated_at','input_manifest_json','summary_json','dataset_fingerprint'])));
                $this->get('/rankings/'.$id)->assertNotFound();
                $this->get('/aggregations/'.$id)->assertOk()->assertDontSee('保存したランキング');
            }
            $this->get('/rankings')->assertOk()->assertViewHas('run',fn($r)=>$r->id===$saved->id);
        });
    }

    public function test_invalid_input_lock_and_local_access(): void
    {
        $this->isolated(function($f) {
            $n=AggregationRun::count();
            $data=self::FORM+['action'=>'save'];
            foreach (['until'=>'2027-01-01','rule'=>'invalid','scopes'=>['bad'],'action'=>'other'] as $k=>$v) {
                $this->postJson('/aggregations',[$k=>$v]+$data)->assertStatus(422);
            }
            $key='sktv:aggregation:'.substr(hash('sha256',DB::connection()->getDatabaseName()),0,32);
            DB::selectOne('SELECT GET_LOCK(?,0) AS acquired',[$key]);
            try { $this->post('/aggregations',$data)->assertStatus(409); }
            finally { DB::selectOne('SELECT RELEASE_LOCK(?) AS released',[$key]); }
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.10'])->post('/aggregations',$data)->assertForbidden();
            $this->get('/rankings')->assertForbidden();
            self::assertSame($n,AggregationRun::count());
        });
    }
}
