<?php

declare(strict_types=1);
namespace Tests\Feature;

use App\Models\{Program, ProgramCrown, MemberProgramRole, EvidenceItem, Member, Group, Episode, Appearance, ReviewAction, MemberMembership};
use App\Services\Media\ProgramCrownRoleService;
use App\Services\Media\Rules\CrownExclusionPolicy;
use App\Support\MembershipPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use RuntimeException;
use Tests\TestCase;

final class SakamichiProgramCrownRoleServiceTest extends TestCase
{
    private function runDb(callable $f): void
    {
        self::assertTrue(app()->environment('testing')); self::assertSame('mysql',config('database.default'));
        self::assertSame('sakamichi_tv_2027_test',DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC',config('app.timezone')); self::assertSame('+00:00',DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        DB::beginTransaction(); try { $this->seed(\Database\Seeders\SakamichiMasterSeeder::class); $f(new ProgramCrownRoleService()); } finally { DB::rollBack(); }
    }
    private function program(): Program { return Program::create(['canonical_name'=>'冠検証'.bin2hex(random_bytes(5)),'default_genre'=>'variety']); }
    private function member(): Member { return Member::create(['canonical_name'=>'冠人物'.bin2hex(random_bytes(5))]); }
    private function group(): Group { return Group::where('code','aoba')->firstOrFail(); }
    private function evidence(ProgramCrownRoleService $s,string $kind='crown',string $class='program_official'): EvidenceItem
    { return $s->createEvidence($kind,['url'=>'https://example.invalid/'.bin2hex(random_bytes(5)),'source_class'=>$class,'excerpt_or_note'=>'テスト用根拠','published_at'=>'2026-12-31T23:59:59.123456','reason'=>'検証']); }
    private function crown(int $version,?int $group,?int $member,?int $evidence,array $over=[]): array
    { return array_replace(['expected_lock_version'=>$version,'group_id'=>$group,'member_id'=>$member,'starts_at'=>'2027-01-01T00:00','ends_at'=>null,'verification_status'=>'verified','evidence_item_id'=>$evidence,'reason'=>'冠検証'],$over); }
    private function role(int $version,int $member,int $evidence,array $over=[]): array
    { return array_replace(['expected_lock_version'=>$version,'member_id'=>$member,'role_kind'=>'regular','starts_at'=>'2027-01-01T00:00','ends_at'=>null,'evidence_item_id'=>$evidence,'reason'=>'役割検証'],$over); }
    private function review(int $version,?int $evidence,string $status='reviewed'): array
    { return ['expected_lock_version'=>$version,'crown_review_status'=>$status,'crown_review_evidence_id'=>$evidence,'reason'=>'期間全体の冠属性を確認']; }
    private function reject(callable $f,string $field): void
    { try { $f(); self::fail('Expected validation: '.$field); } catch(ValidationException $e) { self::assertArrayHasKey($field,$e->errors()); } }
    private function conflict(callable $f): void
    { try { $f(); self::fail('Expected conflict'); } catch(ConflictHttpException $e) { self::assertSame(409,$e->getStatusCode()); } }
    private function rawEvidence(string $kind): EvidenceItem
    { return EvidenceItem::create(['url'=>'https://example.invalid/'.bin2hex(random_bytes(5)),'evidence_kind'=>$kind,'source_class'=>'program_official','observed_at'=>'2027-01-01 00:00:00.000000','excerpt_or_note'=>'検証']); }
    private function episode(Program $p,?string $jst,array $over=[]): Episode
    { return Episode::create(array_replace(['program_id'=>$p->id,'logical_episode_key'=>hash('sha256',random_bytes(20)), 'first_tv_aired_at'=>$jst===null?null:MembershipPeriod::utc($jst),'first_tv_verification'=>$jst===null?'unknown':'confirmed','first_tv_evidence_item_id'=>$jst===null?null:$this->rawEvidence('first_air')->id],$over))->fresh(); }
    private function appearance(Episode $e,Member $m,string $lifecycle='active'): Appearance
    {
        $membership=MemberMembership::create(['member_id'=>$m->id,'group_id'=>$this->group()->id,'started_at'=>MembershipPeriod::utc('2026-01-01T00:00'),'verification_status'=>'verified','evidence_item_id'=>$this->rawEvidence('membership')->id]);
        return Appearance::create(['episode_id'=>$e->id,'member_id'=>$m->id,'member_membership_id'=>$membership->id,'appearance_type'=>'guest','verification_status'=>'confirmed','lifecycle_status'=>$lifecycle,'content_basis'=>'studio','approved_at'=>'2027-01-01 00:00:00.000000'])->fresh();
    }
    public function test_evidence_and_crown_preview_audit_noop_and_stale_versions(): void
    { $this->runDb(function(ProgramCrownRoleService $s): void {
        $p=$this->program(); $g=$this->group(); $e=$this->evidence($s); $n=ReviewAction::count();
        self::assertSame('crown',$e->evidence_kind->value); self::assertSame('2026-12-31 14:59:59.123456',$e->published_at->format('Y-m-d H:i:s.u'));
        $d=$this->crown(1,$g->id,null,$e->id); $r=$s->preview($p->id,'crown_create',null,$d);
        self::assertTrue($r['can_save']); self::assertSame([],$r['before']); self::assertSame(0,$p->crowns()->count()); self::assertSame($n,ReviewAction::count());
        $c=$s->createCrown($p->id,$d); self::assertSame(1,$c->lock_version); self::assertSame(2,$p->fresh()->lock_version); self::assertSame($n+2,ReviewAction::count());
        $edit=array_replace($d,['expected_lock_version'=>2,'expected_row_lock_version'=>1]);
        $s->updateCrown($p->id,$c->id,$edit); self::assertSame($n+2,ReviewAction::count()); self::assertSame(2,$p->fresh()->lock_version);
        $updated=$s->updateCrown($p->id,$c->id,array_replace($edit,['ends_at'=>'2027-07-01T00:00:00.123456']));
        self::assertSame(2,$updated->lock_version); self::assertSame(3,$p->fresh()->lock_version); self::assertSame($n+4,ReviewAction::count());
        self::assertSame('2027-06-30 15:00:00.123456',$updated->ends_at->format('Y-m-d H:i:s.u'));
        $this->conflict(fn()=>$s->updateCrown($p->id,$c->id,$edit)); $this->conflict(fn()=>$s->updateCrown($p->id,$c->id,array_replace($edit,['expected_lock_version'=>3])));
        $audit=ReviewAction::where('target_type','program_crowns')->where('target_id',$c->id)->latest('id')->firstOrFail(); self::assertNull($audit->old_values['ends_at']); self::assertSame('2027-06-30 15:00:00.123456',$audit->new_values['ends_at']);
    }); }
    public function test_owner_xor_overlap_official_evidence_and_wrong_owner_rejected(): void
    { $this->runDb(function(ProgramCrownRoleService $s): void {
        $p=$this->program(); $q=$this->program(); $m=$this->member(); $g=$this->group(); $e=$this->evidence($s); $bad=$this->evidence($s,'crown','other'); $role=$this->evidence($s,'role'); $n=ReviewAction::count();
        $d=$this->crown(1,$g->id,null,$e->id);
        $this->reject(fn()=>$s->createCrown($p->id,array_replace($d,['member_id'=>$m->id])),'group_id');
        $this->reject(fn()=>$s->createCrown($p->id,array_replace($d,['group_id'=>null])),'group_id');
        foreach ([null,$bad->id,$role->id] as $ev) { $this->reject(fn()=>$s->createCrown($p->id,array_replace($d,['evidence_item_id'=>$ev])),'evidence_item_id'); }
        $this->reject(fn()=>$s->createCrown($p->id,array_replace($d,['starts_at'=>'2027-02-30T00:00'])),'starts_at');
        $this->reject(fn()=>$s->createCrown($p->id,array_replace($d,['ends_at'=>'2027-01-01T00:00'])),'ends_at');
        $this->reject(fn()=>$s->createCrown($p->id,$d+['program_id'=>$q->id]),'program_id'); self::assertSame($n,ReviewAction::count());
        $c=$s->createCrown($p->id,array_replace($d,['ends_at'=>'2027-07-01T00:00']));
        $this->reject(fn()=>$s->createCrown($p->id,array_replace($d,['expected_lock_version'=>2,'starts_at'=>'2027-06-30T23:59:59.999999'])),'starts_at');
        $s->createCrown($p->id,array_replace($d,['expected_lock_version'=>2,'starts_at'=>'2027-07-01T00:00']));
        $s->createCrown($p->id,$this->crown(3,null,$m->id,$e->id)); // distinct co-owner
        $this->reject(fn()=>$s->updateCrown($p->id,$c->id,$this->crown(4,null,$m->id,$e->id,['expected_row_lock_version'=>1])),'group_id');
        try { $s->updateCrown($q->id,$c->id,$d+['expected_row_lock_version'=>1]); self::fail('Expected owner error'); } catch(ModelNotFoundException $ex) { self::assertSame(ProgramCrown::class,$ex->getModel()); }
    }); }
    public function test_review_state_pending_and_period_policy_at_first_air(): void
    { $this->runDb(function(ProgramCrownRoleService $s): void {
        $p=$this->program(); $m=$this->member(); $e=$this->evidence($s); $policy=new CrownExclusionPolicy();
        $a=$this->episode($p,'2027-06-30T23:59:59.999999'); $b=$this->episode($p,'2027-07-01T00:00');
        self::assertNull($policy->evaluate($p->id,$a->id,$a->first_tv_aired_at)['is_crown']);
        $this->reject(fn()=>$s->reviewCrown($p->id,$this->review(1,null)),'crown_review_evidence_id');
        $s->reviewCrown($p->id,$this->review(1,$e->id)); self::assertFalse($policy->evaluate($p->id,$a->id,$a->first_tv_aired_at)['is_crown']);
        $c=$s->createCrown($p->id,$this->crown(2,null,$m->id,null,['verification_status'=>'pending','ends_at'=>'2027-07-01T00:00']));
        self::assertSame('pending',$p->fresh()->crown_review_status->value); self::assertNull($p->fresh()->crown_review_evidence_id);
        $this->reject(fn()=>$s->reviewCrown($p->id,$this->review(3,$e->id)),'crown_review_status');
        $s->updateCrown($p->id,$c->id,$this->crown(3,null,$m->id,$e->id,['expected_row_lock_version'=>1,'ends_at'=>'2027-07-01T00:00']));
        $s->reviewCrown($p->id,$this->review(4,$e->id));
        $r=$policy->evaluate($p->id,$a->id,$a->first_tv_aired_at); self::assertTrue($r['is_crown']); self::assertSame($m->id,$r['owners'][0]['member_id']);
        self::assertFalse($policy->evaluate($p->id,$b->id,$b->first_tv_aired_at)['is_crown']);
        self::assertNull($policy->evaluate($p->id,$b->id,'2027-07-01T00:01')['is_crown']);
        $s->reviewCrown($p->id,$this->review(5,$e->id)); self::assertSame(5,$p->fresh()->lock_version);
    }); }
    public function test_override_and_wrong_program_are_resolved_read_only(): void
    { $this->runDb(function(ProgramCrownRoleService $s): void {
        $p=$this->program(); $q=$this->program(); $e=$this->evidence($s); $policy=new CrownExclusionPolicy();
        $s->createCrown($p->id,$this->crown(1,$this->group()->id,null,$e->id)); $s->reviewCrown($p->id,$this->review(2,$e->id));
        $a=$this->episode($p,'2027-03-01T00:00',['crown_override'=>'include','crown_override_evidence_item_id'=>$e->id]);
        $b=$this->episode($q,'2027-03-01T00:00',['crown_override'=>'exclude','crown_override_evidence_item_id'=>$e->id]);
        $bad=$this->episode($p,'2027-03-01T00:00',['crown_override'=>'include','crown_override_evidence_item_id'=>$this->rawEvidence('role')->id]);
        $n=ReviewAction::count(); self::assertFalse($policy->evaluate($p->id,$a->id,$a->first_tv_aired_at)['is_crown']); self::assertTrue($policy->evaluate($q->id,$b->id,$b->first_tv_aired_at)['is_crown']);
        self::assertNull($policy->evaluate($p->id,$bad->id,$bad->first_tv_aired_at)['is_crown']);
        try { $policy->evaluate($q->id,$a->id,$a->first_tv_aired_at); self::fail('Expected wrong program'); } catch(ModelNotFoundException $ex) { self::assertSame(Episode::class,$ex->getModel()); }
        self::assertSame($n,ReviewAction::count());
    }); }
    public function test_active_appearance_impact_blocks_crown_change_but_revoked_does_not(): void
    { $this->runDb(function(ProgramCrownRoleService $s): void {
        $p=$this->program(); $e=$this->evidence($s); $s->reviewCrown($p->id,$this->review(1,$e->id));
        $ep=$this->episode($p,'2027-03-01T00:00'); $a=$this->appearance($ep,$this->member()); $b=$this->appearance($ep,$this->member(),'revoked');
        $before=$a->getRawOriginal(); $n=ReviewAction::count(); $d=$this->crown(2,$this->group()->id,null,$e->id);
        $r=$s->preview($p->id,'crown_create',null,$d); self::assertFalse($r['can_save']); self::assertSame([$a->id],$r['affected_appearance_ids']);
        $this->reject(fn()=>$s->createCrown($p->id,$d),'impact'); self::assertSame($before,$a->fresh()->getRawOriginal()); self::assertSame(0,$p->crowns()->count()); self::assertSame($n,ReviewAction::count());
        $a->lifecycle_status='revoked'; $a->saveOrFail(); $s->createCrown($p->id,$d); self::assertSame('revoked',$b->fresh()->lifecycle_status->value);
        $q=$this->program(); $unknown=$this->episode($q,null); $u=$this->appearance($unknown,$this->member());
        self::assertSame([$u->id],$s->preview($q->id,'review',null,$this->review(1,$e->id))['affected_appearance_ids']);
    }); }
    public function test_role_preview_no_automatic_appearances_and_duplicate_protection(): void
    { $this->runDb(function(ProgramCrownRoleService $s): void {
        $p=$this->program(); $m=$this->member(); $other=$this->member(); $e=$this->evidence($s,'role'); $c=$this->evidence($s); $ep=$this->episode($p,'2027-03-01T00:00'); $a=$this->appearance($ep,$m);
        $snapshot=$a->getRawOriginal(); $n=Appearance::count(); $audit=ReviewAction::count(); $d=$this->role(1,$m->id,$e->id);
        $this->reject(fn()=>$s->createRole($p->id,array_replace($d,['evidence_item_id'=>$c->id])),'evidence_item_id');
        $r=$s->preview($p->id,'role_create',null,$d); self::assertTrue($r['can_save']); self::assertSame([$a->id],$r['affected_appearance_ids']); self::assertSame(0,$p->memberRoles()->count());
        $row=$s->createRole($p->id,$d); self::assertSame(2,$p->fresh()->lock_version); self::assertSame($audit+2,ReviewAction::count());
        $this->reject(fn()=>$s->createRole($p->id,array_replace($d,['expected_lock_version'=>2])),'starts_at');
        $edit=array_replace($d,['expected_lock_version'=>2,'expected_row_lock_version'=>1]); $s->updateRole($p->id,$row->id,$edit); self::assertSame($audit+2,ReviewAction::count());
        $this->reject(fn()=>$s->updateRole($p->id,$row->id,array_replace($edit,['member_id'=>$other->id])),'member_id');
        $s->updateRole($p->id,$row->id,array_replace($edit,['ends_at'=>'2027-04-01T00:00']));
        self::assertSame($n,Appearance::count()); self::assertSame($snapshot,$a->fresh()->getRawOriginal()); self::assertSame(3,$p->fresh()->lock_version);
    }); }
    public function test_audit_failure_rolls_back_child_parent_and_partial_audit(): void
    { $this->runDb(function(ProgramCrownRoleService $s): void {
        $p=$this->program(); $e=$this->evidence($s); $role=$this->evidence($s,'role'); $m=$this->member(); $n=ReviewAction::count();
        $dispatcher=ReviewAction::getEventDispatcher(); ReviewAction::setEventDispatcher(clone $dispatcher);
        ReviewAction::creating(function(ReviewAction $a): void { if($a->target_type==='programs') { throw new RuntimeException('injected audit failure'); } });
        try { foreach ([fn()=>$s->createCrown($p->id,$this->crown(1,$this->group()->id,null,$e->id)),fn()=>$s->createRole($p->id,$this->role(1,$m->id,$role->id)),fn()=>$s->reviewCrown($p->id,$this->review(1,$e->id))] as $f) {
            try { $f(); self::fail('Expected audit failure'); } catch(RuntimeException $ex) { self::assertSame('injected audit failure',$ex->getMessage()); }
        } } finally { ReviewAction::setEventDispatcher($dispatcher); }
        self::assertSame($n,ReviewAction::count()); self::assertSame(0,$p->crowns()->count()); self::assertSame(0,$p->memberRoles()->count()); self::assertSame(1,$p->fresh()->lock_version); self::assertSame('pending',$p->fresh()->crown_review_status->value);
    }); }
}
