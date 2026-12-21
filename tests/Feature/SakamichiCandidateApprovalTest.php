<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Models\{AppearanceCandidate as Candidate,ReviewAction};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiCandidateApprovalTest extends TestCase
{
    private const URL = 'http://localhost/candidates';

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

    private function candidate(array $f): array
    {
        $id=F::insert('appearance_candidates',['candidate_key'=>bin2hex(random_bytes(32)),'review_status'=>'awaiting_evidence']);
        $proof=$this->evidence('appearance');
        F::insert('candidate_evidence_links',['candidate_id'=>$id,'evidence_item_id'=>$proof]);
        return [self::URL.'/'.$id,['expected_revision'=>1,'episode_id'=>$f['e2'],'member_id'=>$f['member2'],
            'type'=>'pending_type','quality'=>'confirmed','basis'=>'drama_scene','evidence_ids'=>[$proof]],$id];
    }

    private function ticket(string $url,array $data): array
    {
        $r=$this->post($url.'/approval-preview',$data)->assertOk();
        self::assertNotNull($r->viewData('ticket'),json_encode($r->viewData('result')));
        return ['ticket'=>$r->viewData('ticket'),'checked'=>'1','quality_checked'=>'1','reason'=>'公式記録で照合'];
    }

    private function evaluate(int $id): array
    {
        return app(\App\Services\Media\AppearanceEligibilityService::class)->evaluate($id,\App\Support\BroadcastDateTime::yearBounds(2027),'2027-v1');
    }

    public function test_approval_and_two_candidates_one_appearance(): void
    {
        $this->isolated(function($f) {
            [$url,$d,$id]=$this->candidate($f);
            $this->get($url.'/approval')->assertOk()->assertSee('採用前の判定を確認');
            $input=$this->ticket($url,$d);
            $this->post($url.'/approve',$input)->assertRedirect($url);
            $a=Candidate::find($id);
            self::assertSame('accepted_confirmed',$a->review_status->value);
            self::assertSame(2,$a->review_revision);
            self::assertSame($f['other'],$a->appearance->member_membership_id);
            self::assertSame('pending_type',$a->appearance->appearance_type->value);
            self::assertSame('countable',$this->evaluate($a->appearance_id)['decision']);
            $this->get($url)->assertOk()->assertSee('2027年 集計適格性');
            $this->post($url.'/approve',$input)->assertStatus(409);
            [$url,$d,$id]=$this->candidate($f);
            $input=$this->ticket($url,$d);
            $this->post($url.'/approve',$input)->assertStatus(422);
            $this->post($url.'/approve',$input+['existing'=>'1'])->assertRedirect();
            self::assertSame($a->appearance_id,Candidate::find($id)->appearance_id);
            self::assertSame(2,$a->appearance->evidenceLinks()->count());
            self::assertSame(1,DB::table('appearances')->where(['member_id'=>$f['member2'],'episode_id'=>$f['e2']])->count());
        });
    }

    public function test_reactivate_provisional_and_transfer(): void
    {
        $this->isolated(function($f) {
            [$url,$d,$id]=$this->candidate($f);
            $d['member_id']=$f['member'];
            $d['quality']='provisional';
            $d['type']='regular';
            DB::table('appearances')->where('id',$f['a2'])->update(['lifecycle_status'=>'revoked']);
            self::assertSame('excluded',$this->evaluate($f['a2'])['decision']);
            $input=$this->ticket($url,$d);
            $this->post($url.'/approve',$input+['existing'=>'1'])->assertRedirect();
            $c=Candidate::find($id);
            self::assertSame('accepted_provisional',$c->review_status->value);
            self::assertSame($f['a2'],$c->appearance_id);
            self::assertSame($f['g']['nogi'],$this->evaluate($f['a2'])['group_id']);
            $old=$this->evaluate($f['a1']);
            self::assertSame('2027/01/01 00:30:00',$old['first_tv_aired_at_jst']);
            self::assertSame(2,count($old['broadcast_ids']));
            self::assertSame($f['g']['aoba'],$old['group_id']);
        });
    }

    public function test_unsupported_proof_schedule_only_and_unknown_first(): void
    {
        $this->isolated(function($f) {
            [$url,$d,$id]=$this->candidate($f);
            $this->post($url.'/approval-preview',['evidence_ids'=>[$f['ev']]]+$d)->assertStatus(422);
            DB::table('evidence_items')->where('id',$d['evidence_ids'][0])->update(['source_class'=>'other']);
            $this->post($url.'/approval-preview',$d)->assertOk()->assertSee('EVIDENCE_INSUFFICIENT')->assertDontSee('採用を確定');
            DB::table('broadcasts')->where('episode_id',$f['e2'])->update(['air_status'=>'scheduled','actual_start_at'=>null,'actual_end_at'=>null]);
            $this->post($url.'/approval-preview',$d)->assertOk()->assertSee('AIR_NOT_CONFIRMED');
            DB::table('episodes')->where('id',$f['e2'])->update(['first_tv_verification'=>'unknown','first_tv_aired_at'=>null,'first_tv_evidence_item_id'=>null]);
            $this->post($url.'/approval-preview',$d)->assertOk()->assertSee('FIRST_AIR_UNKNOWN');
            self::assertNull(Candidate::find($id)->appearance_id);
        });
    }

    public function test_crown_excluded_history_must_be_explicit(): void
    {
        $this->isolated(function($f) {
            [$url,$d,$id]=$this->candidate($f);
            DB::table('programs')->where('id',$f['program'])->update(['crown_review_status'=>'pending']);
            $this->post($url.'/approval-preview',$d)->assertOk()->assertSee('CROWN_REVIEW_PENDING')->assertDontSee('採用を確定');
            DB::table('episodes')->where('id',$f['e2'])->update(['crown_override'=>'exclude','crown_override_evidence_item_id'=>$this->evidence('crown')]);
            $input=$this->ticket($url,$d);
            $this->post($url.'/approve',$input)->assertStatus(422);
            $this->post($url.'/approve',$input+['excluded'=>'1'])->assertRedirect();
            $result=$this->evaluate(Candidate::find($id)->appearance_id);
            self::assertSame('excluded',$result['decision']);
            self::assertContains('TARGET_CROWN',$result['reason_codes']);
        });
    }

    public function test_no_credit_for_rerun_archive_and_unverified_music_or_drama(): void
    {
        $this->isolated(function($f) {
            $old=$this->evaluate($f['a3']);
            self::assertSame('excluded',$old['decision']);
            self::assertContains('RERUN_OF_OLD_EPISODE',$old['reason_codes']);
            [$url,$d]=$this->candidate($f);
            $this->post($url.'/approval-preview',['basis'=>'studio']+$d)->assertSee('DRAMA_UNVERIFIED');
            $this->post($url.'/approval-preview',['basis'=>'still_photo']+$d)->assertSee('ARCHIVAL_ONLY');
            DB::table('episodes')->where('id',$f['e2'])->update(['genre_override'=>'music']);
            $this->post($url.'/approval-preview',$d)->assertSee('MUSIC_UNVERIFIED');
            $this->post($url.'/approval-preview',['basis'=>'independent_music_segment']+$d)->assertSee('採用を確定');
        });
    }

    public function test_stale_confirmation_and_membership_boundary(): void
    {
        $this->isolated(function($f) {
            [$url,$d,$id]=$this->candidate($f);
            $input=$this->ticket($url,$d);
            $this->post($url.'/approve',['ticket'=>'invalid']+$input)->assertStatus(409);
            $this->post($url.'/approve',['checked'=>0]+$input)->assertStatus(422);
            DB::table('member_memberships')->where('id',$f['other'])->update(['ended_at'=>'2027-01-16 01:00:00']);
            $this->post($url.'/approve',$input)->assertStatus(409);
            $this->post($url.'/approval-preview',$d)->assertSee('MEMBERSHIP_MISSING')->assertDontSee('採用を確定');
            self::assertNull(Candidate::find($id)->appearance_id);
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.1'])->post($url.'/approve',$input)->assertForbidden();
        });
    }

    public function test_final_audit_failure_reverts_all_inserts(): void
    {
        $this->isolated(function($f) {
            [$url,$d,$id]=$this->candidate($f);
            $input=$this->ticket($url,$d);
            $counts=fn()=>array_map(fn($t)=>DB::table($t)->count(),['appearances','appearance_evidence_links','review_actions']);
            $before=$counts();
            $events=ReviewAction::getEventDispatcher();
            ReviewAction::setEventDispatcher(clone $events);
            try {
                ReviewAction::creating(function($a) {
                    if ($a->action==='approve') { throw new \RuntimeException('audit failure'); }
                });
                try {
                    app(\App\Services\Media\CandidateReviewService::class)->approve($id,$input);
                    self::fail('missing failure');
                } catch (\RuntimeException $e) { self::assertSame('audit failure',$e->getMessage()); }
                self::assertSame($before,$counts());
                self::assertSame(1,Candidate::find($id)->review_revision);
            } finally { ReviewAction::setEventDispatcher($events); }
        });
    }
}
