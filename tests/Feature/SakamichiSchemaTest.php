<?php
namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiSchemaTest extends TestCase
{
    private bool $transactionStarted = false;
    protected function setUp(): void
    {
        parent::setUp();
        // Run against a dedicated migrated database, never the production/local data DB.
        if (!app()->environment('testing') || !str_ends_with(DB::connection()->getDatabaseName(), '_test') || !in_array(DB::connection()->getDriverName(), ['mysql','mariadb'], true)) {
            $this->markTestSkipped('Requires APP_ENV=testing and dedicated MySQL/MariaDB database ending in _test.');
        }
        DB::beginTransaction();
        $this->transactionStarted = true;
    }
    protected function tearDown(): void
    {
        if ($this->transactionStarted) DB::rollBack();
        parent::tearDown();
    }
    private function reject(callable $fn): void
    {
        try { $fn(); } catch (QueryException $e) {
            // Integrity failure (MySQL/MariaDB duplicate, FK, CHECK). Syntax/unknown-column errors do not pass.
            $this->assertContains((int) ($e->errorInfo[1] ?? 0), [1062,1451,1452,3819,4025]);
            return;
        }
        $this->fail('Expected a database constraint violation.');
    }
    public function test_membership_fk_and_duplicate_and_crown_checks(): void
    {
        $x=F::create();
        $base=['episode_id'=>$x['e1'],'member_id'=>$x['member'],'member_membership_id'=>$x['before'],'appearance_type'=>'guest','verification_status'=>'confirmed','content_basis'=>'studio','approved_at'=>'2027-02-01 00:00:00'];
        $this->reject(fn()=>F::insert('appearances',$base));
        $this->reject(fn()=>F::insert('appearances',array_replace($base,['episode_id'=>$x['e2'],'member_id'=>$x['member2']])));
        $this->reject(fn()=>F::insert('program_crowns',['program_id'=>$x['program'],'group_id'=>$x['g']['aoba'],'member_id'=>$x['member'],'starts_at'=>'2027-01-01 00:00:00','verification_status'=>'verified','evidence_item_id'=>$x['ev']]));
        $this->reject(fn()=>F::insert('program_crowns',['program_id'=>$x['program'],'starts_at'=>'2027-01-01 00:00:00']));
        $this->reject(fn()=>F::insert('member_memberships',['member_id'=>$x['member'],'group_id'=>$x['g']['aoba'],'started_at'=>'2027-02-01 00:00:00','ended_at'=>'2027-01-01 00:00:00']));
        $this->reject(fn()=>F::insert('group_performances',['episode_id'=>$x['e1'],'group_id'=>$x['g']['aoba'],'verification_status'=>'confirmed','evidence_item_id'=>$x['ev']]));
        $this->reject(fn()=>F::insert('episodes',['program_id'=>$x['program'],'logical_episode_key'=>hash('sha256','no-proof'),'first_tv_verification'=>'confirmed']));
        $this->reject(fn()=>DB::table('episodes')->where('id',$x['e1'])->update(['crown_override'=>'include']));
    }
    public function test_fixture_period_membership_and_music_counts(): void
    {
        $x=F::create();
        // Reference query for the known reviewed, non-crown fixture only; NOT the full eligibility service.
        $rows=DB::table('appearances as a')->join('episodes as e','e.id','=','a.episode_id')
            ->join('member_memberships as m','m.id','=','a.member_membership_id')
            ->where('a.lifecycle_status','active')->whereIn('a.verification_status',['confirmed','provisional'])
            ->whereNull('e.merged_into_episode_id')->whereIn('e.first_tv_verification',['confirmed','provisional'])
            ->where('e.first_tv_aired_at','>=','2026-12-31 15:00:00')->where('e.first_tv_aired_at','<','2027-12-31 15:00:00')
            ->where('m.verification_status','verified')->whereColumn('m.started_at','<=','e.first_tv_aired_at')
            ->where(fn($q)=>$q->whereNull('m.ended_at')->orWhereColumn('m.ended_at','>','e.first_tv_aired_at'))
            ->whereIn('a.id',[$x['a1'],$x['a2'],$x['a3'],$x['a4']])->get(['a.id','a.member_id','m.group_id','a.appearance_type','a.verification_status','e.genre_override']);
        $this->assertCount(3,$rows);
        $this->assertCount(2,$rows->where('member_id',$x['member']));
        $this->assertCount(1,$rows->where('group_id',$x['g']['aoba']));
        $this->assertCount(1,$rows->where('group_id',$x['g']['nogi']));
        $this->assertCount(1,$rows->where('genre_override','drama'));
        $this->assertCount(1,$rows->where('verification_status','provisional'));
        $this->assertSame(3,DB::table('group_performance_songs')->where('group_performance_id',$x['performance'])->count());
        $this->assertSame(1,DB::table('group_performances')->where('id',$x['performance'])->count());
    }
    public function test_revocation_preserves_unique_identity_and_master_seed_is_repeatable(): void
    {
        $x=F::create();
        DB::table('appearances')->where('id',$x['a1'])->update(['lifecycle_status'=>'revoked']);
        DB::table('appearances')->where('id',$x['a1'])->update(['lifecycle_status'=>'active']);
        $this->assertSame(1,DB::table('appearances')->where('episode_id',$x['e1'])->where('member_id',$x['member'])->count());
        (new \Database\Seeders\SakamichiMasterSeeder())->run();
        $this->assertSame(4,DB::table('groups')->whereIn('code',['nogi','sakura','hinata','aoba'])->count());
        $this->assertSame(1,DB::table('rule_versions')->where('code','2027-v1')->count());
    }
}
