<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\{AirStatus, AppearanceType, AppearanceVerificationStatus, BroadcastKind, CandidateReviewStatus, CrownOverride};
use App\Models\{Appearance, AppearanceCandidate, Broadcast, Channel, Episode, EvidenceItem, Group, GroupPerformance, Member, MemberMembership, MemberProgramRole, Program, ProgramCrown, SourceDefinition};
use App\Support\BroadcastDateTime as Time;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SakamichiQueryScopeTest extends TestCase
{
    private function inTestTransaction(callable $test): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', config('database.default'));
        self::assertSame('sakamichi_tv_2027_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC', config('app.timezone'));
        self::assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        DB::beginTransaction();
        try { $test(); } finally { DB::rollBack(); }
    }

    private function key(): string { return bin2hex(random_bytes(32)); }
    private function code(): string { return 'scope_'.bin2hex(random_bytes(8)); }
    private function instant(string $value): DateTimeImmutable { return new DateTimeImmutable($value.' UTC'); }

    private function evidence(): EvidenceItem
    {
        return EvidenceItem::create(['url'=>'https://example.invalid/'.$this->key(), 'evidence_kind'=>'other', 'source_class'=>'other', 'observed_at'=>$this->instant('2026-12-31 15:00:00')]);
    }

    private function ids(Builder $query, array $expected): void
    {
        $key = $query->getModel()->getQualifiedKeyName();
        $expected = array_map('intval', $expected);
        sort($expected);
        self::assertSame($expected, $query->orderBy($key)->pluck($key)->map(static fn ($id) => (int) $id)->all());
    }

    public function test_first_tv_period_quality_and_lifecycle_scopes(): void
    {
        $this->inTestTransaction(function (): void {
            $e = $this->evidence();
            $p = Program::create(['canonical_name'=>'scope program']);
            $g = Group::create(['code'=>$this->code(),'name'=>'scope group']);
            $m = Member::create(['canonical_name'=>'scope member']);
            $membership = MemberMembership::create(['member_id'=>$m->id,'group_id'=>$g->id,'started_at'=>$this->instant('2026-12-01 00:00:00'),'verification_status'=>'verified','evidence_item_id'=>$e->id]);
            $bounds = Time::yearBounds(2027);
            $from = $bounds['from']; $to = $bounds['to'];
            $make = function (string $at, string $quality = 'confirmed', array $extra = []) use ($p,$e): Episode {
                return Episode::create(array_replace(['program_id'=>$p->id,'logical_episode_key'=>$this->key(),'first_tv_aired_at'=>$this->instant($at),'first_tv_verification'=>$quality,'first_tv_evidence_item_id'=>$quality==='unknown'?null:$e->id],$extra));
            };
            $before=$make('2026-12-31 14:59:59.999999');
            $start=$make('2026-12-31 15:00:00.000000');
            $last=$make('2027-12-31 14:59:59.999999','provisional');
            $end=$make('2027-12-31 15:00:00.000000');
            $unknown=$make('2027-01-01 00:00:00','unknown');
            $merged=$make('2027-01-01 00:00:00','confirmed',['merged_into_episode_id'=>$start->id]);
            $excluded=$make('2027-01-01 00:00:00','confirmed',['crown_override'=>'exclude','crown_override_evidence_item_id'=>$e->id]);
            $makeNoDate=Episode::create(['program_id'=>$p->id,'logical_episode_key'=>$this->key()]);
            $ep=fn()=>Episode::query()->where('program_id',$p->id);
            $this->ids($ep()->firstTvBetween($from,$to),[$start->id,$last->id,$unknown->id,$merged->id,$excluded->id]);
            $this->ids($ep()->firstTvVerified(),[$before->id,$start->id,$last->id,$end->id,$merged->id,$excluded->id]);
            $this->ids($ep()->firstTvBetween($from,$to)->firstTvVerified()->unmerged(),[$start->id,$last->id,$excluded->id]);
            $this->ids($ep()->withCrownOverride(CrownOverride::Exclude),[$excluded->id]);
            // Every episode can have historical rows, including merged and explicitly excluded ones.
            $a=[]; $gp=[];
            foreach ([$before,$start,$last,$end,$unknown,$merged,$excluded,$makeNoDate] as $i=>$episode) {
                $quality=$i===2?'provisional':'confirmed'; $state=$i===2?'revoked':'active';
                $a[$i]=Appearance::create(['episode_id'=>$episode->id,'member_id'=>$m->id,'member_membership_id'=>$membership->id,'appearance_type'=>$i===2?'regular':'guest','verification_status'=>$quality,'lifecycle_status'=>$state,'content_basis'=>'studio','approved_at'=>$from]);
                $gp[$i]=GroupPerformance::create(['episode_id'=>$episode->id,'group_id'=>$g->id,'verification_status'=>$quality,'lifecycle_status'=>$state,'evidence_item_id'=>$e->id]);
            }
            $aq=fn()=>Appearance::query()->where('member_id',$m->id);
            $gq=fn()=>GroupPerformance::query()->forGroup($g->id);
            $this->ids($aq()->forFirstTvPeriod($from,$to),[$a[1]->id,$a[2]->id,$a[6]->id]);
            $this->ids($aq()->forFirstTvPeriod($from,$to)->active()->withQuality(AppearanceVerificationStatus::Confirmed)->ofType(AppearanceType::Guest)->forMembershipGroup($g->id),[$a[1]->id,$a[6]->id]);
            $this->ids($aq()->revoked()->ofType(AppearanceType::Regular)->withQuality(AppearanceVerificationStatus::Provisional),[$a[2]->id]);
            $this->ids($aq()->forMembershipGroup(0),[]);
            $this->ids($gq()->forFirstTvPeriod($from,$to)->active()->withQuality(AppearanceVerificationStatus::Confirmed),[$gp[1]->id,$gp[6]->id]);
            $this->ids($gq()->revoked()->withQuality(AppearanceVerificationStatus::Provisional),[$gp[2]->id]);
            self::assertSame(8,$aq()->count()); // No global lifecycle/period filter.
        });
    }

    public function test_effective_periods_and_verified_memberships_at_transfer_boundary(): void
    {
        $this->inTestTransaction(function (): void {
            $e=$this->evidence(); $m=Member::create(['canonical_name'=>'scope member']);
            $g1=Group::create(['code'=>$this->code(),'name'=>'old']); $g2=Group::create(['code'=>$this->code(),'name'=>'new']);
            $start=$this->instant('2027-01-01 00:00:00'); $transfer=$this->instant('2027-07-01 00:00:00.123456');
            $prior=$this->instant('2027-07-01 00:00:00.123455');
            $old=MemberMembership::create(['member_id'=>$m->id,'group_id'=>$g1->id,'started_at'=>$start,'ended_at'=>$transfer,'verification_status'=>'verified','evidence_item_id'=>$e->id]);
            $new=MemberMembership::create(['member_id'=>$m->id,'group_id'=>$g2->id,'started_at'=>$transfer,'verification_status'=>'verified','evidence_item_id'=>$e->id]);
            $pending=MemberMembership::create(['member_id'=>$m->id,'group_id'=>$g1->id,'started_at'=>$transfer]);
            // A pending overlapping row is intentional: scopes do not resolve data conflicts.
            $q=fn()=>MemberMembership::query()->where('member_id',$m->id);
            $this->ids($q()->effectiveAt($prior)->verified(),[$old->id]);
            $this->ids($q()->effectiveAt($transfer),[$new->id,$pending->id]);
            $this->ids($q()->effectiveAt($transfer)->verified()->forGroup($g2->id),[$new->id]);
            $this->ids($q()->effectiveAt($transfer)->verified()->forGroup($g1->id),[]);
            $this->ids($q()->effectiveAt($this->instant('2026-12-31 23:59:59.999999')),[]);
            $p=Program::create(['canonical_name'=>'scope reviewed','crown_review_status'=>'reviewed','crown_review_evidence_id'=>$e->id]);
            $other=Program::create(['canonical_name'=>'scope pending']);
            $this->ids(Program::query()->whereKey([$p->id,$other->id])->crownReviewed(),[$p->id]);
            $c1=ProgramCrown::create(['program_id'=>$p->id,'group_id'=>$g1->id,'starts_at'=>$start,'ends_at'=>$transfer,'verification_status'=>'verified','evidence_item_id'=>$e->id]);
            $c2=ProgramCrown::create(['program_id'=>$p->id,'member_id'=>$m->id,'starts_at'=>$transfer,'verification_status'=>'verified','evidence_item_id'=>$e->id]);
            $c3=ProgramCrown::create(['program_id'=>$p->id,'group_id'=>$g2->id,'starts_at'=>$transfer]);
            $cq=fn()=>ProgramCrown::query()->where('program_id',$p->id);
            $this->ids($cq()->effectiveAt($prior)->verified(),[$c1->id]);
            $this->ids($cq()->effectiveAt($transfer)->verified(),[$c2->id]);
            $this->ids($cq()->effectiveAt($transfer),[$c2->id,$c3->id]);
            $r=MemberProgramRole::create(['member_id'=>$m->id,'program_id'=>$p->id,'role_kind'=>'regular','starts_at'=>$start,'ends_at'=>$transfer,'evidence_item_id'=>$e->id]);
            $this->ids(MemberProgramRole::query()->whereKey($r->id)->effectiveAt($prior),[$r->id]);
            $this->ids(MemberProgramRole::query()->whereKey($r->id)->effectiveAt($transfer),[]);
        });
    }

    public function test_broadcast_candidate_and_source_filters(): void
    {
        $this->inTestTransaction(function (): void {
            $p=Program::create(['canonical_name'=>'scope program']);
            $ep=Episode::create(['program_id'=>$p->id,'logical_episode_key'=>$this->key()]);
            $ch=Channel::create(['code'=>$this->code(),'name'=>'scope channel','broadcast_type'=>'terrestrial']);
            $from=$this->instant('2027-01-01 00:00:00.123456'); $to=$this->instant('2027-01-01 00:00:00.123458');
            $make=fn(array $extra)=>Broadcast::create(array_replace(['episode_id'=>$ep->id,'channel_id'=>$ch->id,'broadcast_key'=>$this->key()],$extra));
            $a=$make(['air_status'=>'aired','broadcast_kind'=>'original','actual_start_at'=>$from]);
            $b=$make(['air_status'=>'aired','broadcast_kind'=>'rerun','rerun_of_broadcast_id'=>$a->id,'actual_start_at'=>$this->instant('2027-01-01 00:00:00.123457')]);
            $c=$make(['air_status'=>'scheduled','broadcast_kind'=>'original','scheduled_start_at'=>$from]);
            $d=$make(['air_status'=>'aired','broadcast_kind'=>'delayed','actual_start_at'=>$to]);
            $q=fn()=>Broadcast::query()->where('episode_id',$ep->id);
            $this->ids($q()->aired(),[$a->id,$b->id,$d->id]);
            $this->ids($q()->aired()->actualBetween($from,$to),[$a->id,$b->id]);
            $this->ids($q()->ofKind(BroadcastKind::Rerun),[$b->id]);
            $x=AppearanceCandidate::create(['candidate_key'=>$this->key(),'episode_id'=>$ep->id]);
            $y=AppearanceCandidate::create(['candidate_key'=>$this->key(),'episode_id'=>$ep->id,'review_status'=>'awaiting_evidence','requires_recheck_at'=>$from,'recheck_reason'=>'scope test']);
            $z=AppearanceCandidate::create(['candidate_key'=>$this->key(),'episode_id'=>$ep->id,'review_status'=>'rejected','requires_recheck_at'=>$from,'recheck_reason'=>'scope test']);
            $cq=fn()=>AppearanceCandidate::query()->where('episode_id',$ep->id);
            $this->ids($cq()->withReviewStatus(CandidateReviewStatus::New),[$x->id]);
            $this->ids($cq()->requiringRecheck(),[$y->id,$z->id]);
            $this->ids($cq()->requiringRecheck()->withReviewStatus(CandidateReviewStatus::AwaitingEvidence),[$y->id]);
            $s1=SourceDefinition::create(['code'=>$this->code(),'source_type'=>'manual','enabled'=>1]);
            $s2=SourceDefinition::create(['code'=>$this->code(),'source_type'=>'manual','enabled'=>0]);
            $this->ids(SourceDefinition::query()->whereKey([$s1->id,$s2->id])->enabled(),[$s1->id]);
        });
    }

    public function test_period_bindings_preserve_microseconds_and_reject_invalid_intervals(): void
    {
        $this->inTestTransaction(function (): void {
            $from=new DateTimeImmutable('2027-01-01 09:00:00.123456 +09:00');
            $to=new DateTimeImmutable('2027-01-01 09:00:00.123457 +09:00');
            $query=Episode::query()->firstTvBetween($from,$to);
            self::assertSame(['2027-01-01 00:00:00.123456','2027-01-01 00:00:00.123457'],$query->getBindings());
            foreach ([[$from,$from],[$to,$from]] as [$a,$b]) {
                try { Episode::query()->firstTvBetween($a,$b); self::fail('Invalid interval accepted'); }
                catch (InvalidArgumentException $expected) { self::assertSame('Expected a non-empty half-open UTC period.',$expected->getMessage()); }
            }
        });
    }
}
