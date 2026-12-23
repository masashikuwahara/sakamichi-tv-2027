<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Services\Media\AggregationRunService as Runs;
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiTenYearTest extends TestCase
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
        try { $this->travelTo(now()->setDate(2037,2,1)); $test(); }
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
        (new \Database\Seeders\SakamichiMasterSeeder())->run();
        $group=DB::table('groups')->where('code','hinata')->sole()->id;
        $program=F::insert('programs',['canonical_name'=>'架空10年テスト番組','default_genre'=>'variety',
            'crown_review_status'=>'reviewed','crown_review_evidence_id'=>$this->evidence('crown')]);
        $channel=F::insert('channels',['name'=>'架空10年テスト局','code'=>'bench_'.bin2hex(random_bytes(4)),'broadcast_type'=>'terrestrial']);
        $members=[];
        foreach (['甲','乙','丙'] as $name) {
            $member=F::insert('members',['canonical_name'=>'架空10年'.$name]);
            $members[$member]=F::insert('member_memberships',['member_id'=>$member,'group_id'=>$group,
                'started_at'=>'2026-12-01 00:00:00','verification_status'=>'verified','evidence_item_id'=>$this->evidence('appearance')]);
        }
        $first=$this->evidence('first_air');
        $air=$this->evidence('broadcast');
        $proof=$this->evidence('appearance');
        for ($year=2027;$year<=2036;$year++) {
            for ($i=0;$i<40;$i++) {
                $start=(new \DateTimeImmutable("$year-01-01 10:00:00"))->modify('+'.($i*9).' days');
                $key="bench-$program-$year-$i";
                $episode=F::insert('episodes',['program_id'=>$program,'logical_episode_key'=>hash('sha256',$key),
                    'first_tv_aired_at'=>$start,'first_tv_verification'=>'confirmed','first_tv_evidence_item_id'=>$first]);
                $broadcast=F::insert('broadcasts',['episode_id'=>$episode,'channel_id'=>$channel,'broadcast_key'=>hash('sha256',$key),
                    'actual_start_at'=>$start,'actual_end_at'=>$start->modify('+30 minutes'),'air_status'=>'aired','broadcast_kind'=>'original']);
                F::insert('broadcast_evidence_links',['broadcast_id'=>$broadcast,'evidence_item_id'=>$air]);
                foreach ($members as $m=>$membership) {
                    $id=F::insert('appearances',['episode_id'=>$episode,'member_id'=>$m,'member_membership_id'=>$membership,
                        'appearance_type'=>'guest','verification_status'=>'confirmed','content_basis'=>'studio',
                        'approved_at'=>$start->modify('+1 hour')]);
                    F::insert('appearance_evidence_links',['appearance_id'=>$id,'evidence_item_id'=>$proof]);
                }
            }
        }
        return [$program,array_keys($members),$group];
    }

    private int $queries=0;

    private function measure(string $label,callable $fn): mixed
    {
        DB::connection()->resetTotalQueryDuration();
        $this->queries=0;
        $t=hrtime(true);
        $r=$fn();
        fprintf(STDERR,"SKTV %s wall=%.3fs db=%.3fs queries=%d peak=%.1fMiB\n",$label,(hrtime(true)-$t)/1e9,
            DB::connection()->totalQueryDuration()/1000,$this->queries,memory_get_peak_usage(true)/1048576);
        return $r;
    }

    public function test_ten_year_filter_totals_and_group_episode_counts(): void
    {
        $this->isolated(function() {
            [$program,$members,$group]=$this->setupData();
            DB::listen(function(){ ++$this->queries; });
            foreach ([['2036-01-01',120],['2027-01-01',1200]] as [$from,$expected]) {
                $url="/appearances?from=$from&to=2037-01-01&program=$program";
                $rows=$this->measure("search-$expected",fn()=>$this->get($url)->assertOk()->viewData('rows'));
                self::assertSame($expected,$rows->total());
                self::assertSame(25,$rows->count());
            }
            $run=$this->measure('aggregate-1200',fn()=>(new Runs())->execute(
                ['from'=>'2027-01-01','to'=>'2037-01-01'],'2027-v1',Runs::SCOPES));
            $r=\App\Models\AggregationRun::findOrFail($run['run_id']);
            self::assertSame('succeeded',$r->status->value);
            fprintf(STDERR,"SKTV manifest=%d bytes max_allowed_packet=%d bytes\n",
                strlen($r->getRawOriginal('input_manifest_json')),(int)DB::selectOne('SELECT @@session.max_allowed_packet AS cap')->cap);
            $totals=$r->results()->where('scope','member_total')->whereIn('member_id',$members)->get();
            self::assertCount(3,$totals);
            self::assertSame([400,400,400],$totals->pluck('total')->map(fn($n)=>(int)$n)->all());
            self::assertNotNull($totals->first()->rank);
            self::assertCount(1,$totals->pluck('rank')->unique());
            $g=$r->results()->where('scope','group_total')->where('group_id',$group)->sole();
            self::assertSame(1200,(int)$g->total);
            self::assertSame(400,(int)$g->distinct_episodes);
            $this->measure('ranking',fn()=>$this->get('/rankings/'.$r->id)->assertOk()->assertSee('架空10年甲'));
        });
    }
    private function fixtures(): array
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


    public function test_batch_decisions_match_single_review_without_stale_cache(): void
    {
        $this->isolated(function() {
            $f=$this->fixtures();
            $service=new \App\Services\Media\AppearanceEligibilityService();
            $period=\App\Support\BroadcastDateTime::yearBounds(2027);
            $ids=[$f['a1'],$f['a2'],$f['a3'],$f['a4']];
            foreach ([false,true] as $changed) {
                if ($changed) {
                    DB::table('appearances')->where('id',$f['a4'])->update(['lifecycle_status'=>'revoked']);
                    DB::table('member_memberships')->where('id',$f['after'])->update(['started_at'=>'2027-01-16 01:00:00.000001']);
                    DB::table('episodes')->where('id',$f['e1'])->update(['crown_override'=>'exclude','crown_override_evidence_item_id'=>$this->evidence('crown')]);
                }
                $rows=\App\Models\Appearance::whereIn('id',$ids)->get();
                $result=$service->evaluateBatch($rows,$period,'2027-v1');
                foreach ($ids as $id) {
                    self::assertSame($service->evaluate($id,$period,'2027-v1'),$result[$id]);
                }
                if (!$changed) {
                    $idsOnAir=$result[$f['a1']]['broadcast_ids'];
                    self::assertCount(2,$idsOnAir);
                    self::assertLessThan($idsOnAir[1],$idsOnAir[0]);
                }
                if ($changed) {
                    self::assertContains('MEMBERSHIP_MISSING',$result[$f['a2']]['reason_codes']);
                    self::assertContains('TARGET_CROWN',$result[$f['a1']]['reason_codes']);
                    self::assertContains('APPEARANCE_REVOKED',$result[$f['a4']]['reason_codes']);
                }
            }
        });
    }
}
