<?php

declare(strict_types=1);
namespace Tests\Unit;

use App\Services\Media\Rules\CrownExclusionPolicy as Policy;
use PHPUnit\Framework\TestCase;

final class SakamichiCrownExclusionPolicyTest extends TestCase
{
    private function crown(array $changes=[]): array
    {
        return array_replace(['id'=>7,'group_id'=>2,'member_id'=>null,'starts_at'=>'2026-12-31 15:00:00.000000','ends_at'=>'2027-06-30 15:00:00.123456','verification_status'=>'verified','evidence_item_id'=>11,'official'=>true],$changes);
    }
    public function test_half_open_crown_period_and_pending_review(): void
    {
        $a=$this->crown(); $start=$a['starts_at']; $end=$a['ends_at'];
        self::assertNull(Policy::decide('pending',false,[],$start)['is_crown']);
        self::assertFalse(Policy::decide('reviewed',true,[],$start,'inherit',false,null,12)['is_crown']);
        self::assertNull(Policy::decide('reviewed',false,[],$start)['is_crown']);
        self::assertFalse(Policy::decide('reviewed',true,[$a],'2026-12-31 14:59:59.999999')['is_crown']);
        self::assertTrue(Policy::decide('pending',false,[$a],$start)['is_crown']);
        self::assertTrue(Policy::decide('reviewed',true,[$a],'2027-06-30 15:00:00.123455')['is_crown']);
        self::assertFalse(Policy::decide('reviewed',true,[$a],$end)['is_crown']);
        self::assertNull(Policy::decide('reviewed',true,[$this->crown(['verification_status'=>'pending'])],$start)['is_crown']);
        self::assertNull(Policy::decide('reviewed',true,[$this->crown(['official'=>false])],$start)['is_crown']);
        $r=Policy::decide('reviewed',true,[$a,$this->crown(['id'=>8,'group_id'=>null,'member_id'=>51])],$start);
        self::assertTrue($r['is_crown']); self::assertSame([7,8],array_column($r['owners'],'crown_id')); self::assertSame([11],$r['evidence_ids']);
    }
    public function test_episode_override_requires_evidence_and_include_requires_review(): void
    {
        $a=$this->crown(); $at=$a['starts_at'];
        self::assertNull(Policy::decide('reviewed',true,[$a],$at,'include')['is_crown']);
        self::assertNull(Policy::decide('pending',false,[$a],$at,'include',true,13)['is_crown']);
        $r=Policy::decide('reviewed',true,[$a],$at,'include',true,13,12);
        self::assertFalse($r['is_crown']); self::assertSame([13,12],$r['evidence_ids']);
        self::assertNull(Policy::decide('reviewed',true,[],$at,'exclude')['is_crown']);
        self::assertTrue(Policy::decide('pending',false,[],$at,'exclude',true,13)['is_crown']);
    }
}
