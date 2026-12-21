<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Services\Media\AppearanceAggregator;
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiAppearanceAggregatorTest extends TestCase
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
        return $f;
    }

    private function january(): array
    {
        return (new AppearanceAggregator())->preview('2027-01-01','2027-02-01');
    }

    public function test_transfer_simulcast_rerun_drama_and_singing(): void
    {
        $this->isolated(function($f) {
            $r=$this->january();
            self::assertSame(3,$r['counts']['countable']);
            self::assertSame([2,1],array_column($r['member_total'],'total'));
            $top=$r['member_total'][0];
            self::assertSame($f['member'],$top['member_id']);
            self::assertSame(2,$top['distinct_episodes']);
            foreach (['regular','guest','confirmed','provisional','drama','distinct_programs'] as $key) {
                self::assertSame(1,$top[$key],$key);
            }
            self::assertSame(1,$r['member_total'][1]['pending_type']);
            self::assertSame([1,1,1],array_column($r['group_total'],'rank'));
            foreach (['nogi'=>'regular','aoba'=>'guest','sakura'=>'pending_type'] as $g=>$type) {
                self::assertSame(1,$r['member_by_group'][$f['g'][$g]][0][$type]);
            }
        });
    }

    private function add(int $member,int $membership,int $episode,int $proof): void
    {
        $id=F::insert('appearances',['episode_id'=>$episode,'member_id'=>$member,'member_membership_id'=>$membership,
            'appearance_type'=>'guest','verification_status'=>'confirmed','content_basis'=>'drama_scene','approved_at'=>'2027-02-01 00:00:00']);
        F::insert('appearance_evidence_links',['appearance_id'=>$id,'evidence_item_id'=>$proof]);
    }

    public function test_competition_rank_and_distinct_episodes_per_group(): void
    {
        $this->isolated(function($f) {
            $e=F::insert('episodes',['program_id'=>$f['program'],'logical_episode_key'=>bin2hex(random_bytes(32)),
                'first_tv_aired_at'=>'2027-01-20 01:00:00','first_tv_verification'=>'confirmed','first_tv_evidence_item_id'=>$this->evidence('first_air')]);
            $b=F::insert('broadcasts',['episode_id'=>$e,'channel_id'=>$f['ch'],'broadcast_key'=>bin2hex(random_bytes(32)),
                'actual_start_at'=>'2027-01-20 01:00:00','actual_end_at'=>'2027-01-20 02:00:00','air_status'=>'aired','broadcast_kind'=>'original']);
            F::insert('broadcast_evidence_links',['broadcast_id'=>$b,'evidence_item_id'=>$this->evidence('broadcast')]);
            $this->add($f['member'],$f['after'],$e,$f['ev']);
            $this->add($f['member2'],$f['other'],$f['e2'],$f['ev']);
            foreach ([2,1] as $n) {
                $m=F::insert('members',['canonical_name'=>'追加'.$n]);
                $mm=F::insert('member_memberships',['member_id'=>$m,'group_id'=>$f['g']['sakura'],'started_at'=>'2026-12-01 00:00:00',
                    'verification_status'=>'verified','evidence_item_id'=>$f['ev']]);
                $this->add($m,$mm,$f['e1'],$f['ev']);
                if ($n===2) { $this->add($m,$mm,$f['e2'],$f['ev']); }
            }
            $r=$this->january();
            self::assertSame([3,2,2,1],array_column($r['member_total'],'total'));
            self::assertSame([1,2,2,4],array_column($r['member_total'],'rank'));
            self::assertSame([1,1,3],array_column($r['member_by_group'][$f['g']['sakura']],'rank'));
            self::assertSame(5,$r['group_total'][0]['total']);
            self::assertSame(2,$r['group_total'][0]['distinct_episodes']);
            self::assertSame($r['member_total'],$this->january()['member_total']);
        });
    }

    public function test_jst_exclusive_end_and_decisions(): void
    {
        $this->isolated(function($f) {
            $agg=new AppearanceAggregator();
            self::assertSame(2,$agg->preview('2027-01-01','2027-01-16')['counts']['countable']);
            self::assertSame(1,$agg->preview('2027-01-16','2027-01-17')['counts']['countable']);
            self::assertSame([],$agg->preview('2027-02-01','2027-03-01')['member_total']);
            DB::table('appearances')->where('id',$f['a1'])->update(['lifecycle_status'=>'revoked']);
            DB::table('appearances')->where('id',$f['a2'])->update(['content_basis'=>'studio']);
            $r=$this->january();
            self::assertSame(['countable'=>1,'excluded'=>1,'needs_review'=>1],$r['counts']);
            self::assertSame(1,$r['reasons']['APPEARANCE_REVOKED']);
            self::assertSame(1,$r['reasons']['DRAMA_UNVERIFIED']);
        });
    }

    public function test_artisan_preview_is_read_only_and_rejects_bad_periods(): void
    {
        $this->isolated(function($f) {
            $args=['from'=>'2027-01-01','until'=>'2028-01-01'];
            $cmd='sktv:appearance-preview';
            $queries=[];
            DB::listen(static function($q) use (&$queries) { $queries[]=$q->sql; });
            $this->artisan($cmd,$args)->expectsOutput('個人総合')->assertExitCode(0);
            $this->artisan($cmd,$args+['--json'=>true])->assertExitCode(0);
            foreach (['2026-12-31','2027-02-29','2028-01-01','2028-01-02'] as $bad) {
                $this->artisan($cmd,['from'=>$bad]+$args)->assertExitCode(2);
            }
            self::assertNotEmpty($queries);
            self::assertSame([],array_filter($queries,fn($sql)=>!preg_match('/^select\b/i',trim($sql))));
            DB::table('rule_versions')->where('code','2027-v1')->update(['definition_hash'=>str_repeat('0',64)]);
            $this->artisan($cmd,$args)->assertExitCode(2);
        });
    }

    public function test_crown_excludes_other_groups_guests_too(): void
    {
        $this->isolated(function($f) {
            F::insert('program_crowns',['program_id'=>$f['program'],'group_id'=>$f['g']['aoba'],
                'starts_at'=>'2026-12-31 15:00:00','ends_at'=>'2027-01-01 15:00:00',
                'verification_status'=>'verified','evidence_item_id'=>$this->evidence('crown')]);
            $r=$this->january();
            self::assertSame(2,$r['reasons']['TARGET_CROWN']);
            self::assertSame(1,$r['counts']['countable']);
            self::assertSame($f['g']['nogi'],$r['group_total'][0]['group_id']);
        });
    }

    public function test_eight_confirmed_two_provisional_and_three_awaiting(): void
    {
        $this->isolated(function($f) {
            $before=$this->january()['pending_candidates_all'];
            for ($i=0;$i<3;$i++) {
                F::insert('appearance_candidates',['candidate_key'=>bin2hex(random_bytes(32)),'review_status'=>'awaiting_evidence']);
            }
            for ($i=0;$i<8;$i++) {
                $time=sprintf('2027-01-%02d ',20+$i);
                $e=F::insert('episodes',['program_id'=>$f['program'],'logical_episode_key'=>bin2hex(random_bytes(32)),
                    'first_tv_aired_at'=>$time.'01:00:00','first_tv_verification'=>'confirmed','first_tv_evidence_item_id'=>$this->evidence('first_air')]);
                $b=F::insert('broadcasts',['episode_id'=>$e,'channel_id'=>$f['ch'],'broadcast_key'=>bin2hex(random_bytes(32)),
                    'actual_start_at'=>$time.'01:00:00','actual_end_at'=>$time.'02:00:00','air_status'=>'aired','broadcast_kind'=>'original']);
                F::insert('broadcast_evidence_links',['broadcast_id'=>$b,'evidence_item_id'=>$this->evidence('broadcast')]);
                $this->add($f['member'],$f['after'],$e,$f['ev']);
                if ($i===7) {
                    DB::table('appearances')->where('episode_id',$e)->update(['verification_status'=>'provisional']);
                }
            }
            $r=$this->january();
            $row=$r['member_total'][0];
            self::assertSame([10,8,2],[$row['total'],$row['confirmed'],$row['provisional']]);
            self::assertSame($before+3,$r['pending_candidates_all']);
        });
    }
}
