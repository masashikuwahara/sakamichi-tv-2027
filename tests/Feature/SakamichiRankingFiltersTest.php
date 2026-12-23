<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Services\Media\{AggregationRunService as Runs,AggregationManifest};
use App\Models\{AggregationRun,AggregationResult};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiRankingFiltersTest extends TestCase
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

    public function test_group_keeps_global_rank_and_transfer_totals(): void
    {
        $this->isolated(function($f) {
            $this->post('/aggregations',self::FORM+['action'=>'save','group_id'=>$f['g']['sakura']])->assertStatus(303);
            $run=AggregationRun::latest('id')->firstOrFail();
            self::assertSame(2,$run->results()->where('scope','member_total')->count());
            $url='/rankings/'.$run->id;
            $this->get($url)->assertOk()->assertDontSee('入力が変わりました')
                ->assertViewHas('rows',fn($p)=>$p->total()===1 && $p->first()->member_id===$f['member2'] && $p->first()->rank===2);
            $this->get($url.'?group=')->assertOk()->assertViewHas('rows',fn($p)=>$p->total()===2);
            $this->get($url.'?group='.$f['g']['nogi'])->assertOk()->assertViewHas('rows',fn($p)=>$p->total()===1 && $p->first()->total===2);
            $this->get($url.'?scope=group_music')->assertOk()->assertViewHas('rows',fn($p)=>$p->total()===0);
            $this->get($url.'?scope=member_by_group')->assertOk()->assertViewHas('rows',fn($p)=>$p->total()===1 && $p->first()->rank===1);
        });
    }

    public function test_confirmed_only_preview_and_save_include_music_quality(): void
    {
        $this->isolated(function($f) {
            DB::table('group_performances')->where('id',$f['performance'])->update(['verification_status'=>'provisional']);
            $old=$this->saveRun();
            $form=self::FORM+['quality'=>'confirmed','group_id'=>$f['g']['nogi']];
            $this->post('/aggregations',$form+['action'=>'preview'])->assertOk()->assertSee('対象 2 人回')->assertSee('歌唱 0 回');
            $this->post('/aggregations',$form+['action'=>'save'])->assertStatus(303);
            $run=AggregationRun::latest('id')->firstOrFail();
            self::assertSame(['confirmed'],$run->filters_json['quality']);
            self::assertSame(2,$run->summary_json['counts']['countable']);
            self::assertSame(1,$run->summary_json['music_counts']['filtered']);
            self::assertSame([1,1],$run->results()->where('scope','member_total')->pluck('rank')->all());
            self::assertSame(0,(int)$run->results()->sum('provisional'));
            self::assertSame(3,$old->fresh()->summary_json['counts']['countable']);
            $this->get('/rankings/'.$run->id)->assertOk()->assertSee('確認済みのみ')->assertDontSee('入力が変わりました')
                ->assertViewHas('rows',fn($p)=>$p->total()===0);
        });
    }

    public function test_generation_is_from_snapshot_even_after_master_edit(): void
    {
        $this->isolated(function($f) {
            foreach (['before'=>['aoba','架空一期'],'after'=>['nogi','架空六期']] as $key=>[$code,$label]) {
                $id=F::insert('generations',['group_id'=>$f['g'][$code],'generation_code'=>'fixture','label'=>$label]);
                DB::table('member_memberships')->where('id',$f[$key])->update(['generation_id'=>$id]);
            }
            $run=$this->saveRun();
            DB::table('generations')->where('id',$id)->update(['label'=>'更新後の期']);
            $url='/rankings/'.$run->id;
            $this->get($url)->assertOk()->assertSee('青葉坂46 架空一期')->assertSee('乃木坂46 架空六期')
                ->assertSee('期未登録')->assertDontSee('更新後の期')->assertSee('入力が変わりました');
            $this->get($url.'?scope=member_by_group&group='.$f['g']['nogi'])->assertOk()->assertSee('架空六期')->assertDontSee('架空一期');
        });
    }

    public function test_invalid_filters_never_create_history(): void
    {
        $this->isolated(function($f) {
            $n=AggregationRun::count();
            foreach ([['quality'=>'provisional'],['quality'=>['confirmed']],['group_id'=>-1],['group_id'=>999999999]] as $bad) {
                $this->postJson('/aggregations',$bad+self::FORM+['action'=>'save'])->assertStatus(422);
            }
            self::assertSame($n,AggregationRun::count());
        });
    }
}
