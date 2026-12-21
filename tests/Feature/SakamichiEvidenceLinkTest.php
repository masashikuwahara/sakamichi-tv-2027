<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Models\{Appearance, EvidenceItem, AppearanceEvidenceLink,ReviewAction};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiEvidenceLinkTest extends TestCase
{
    private const URL = 'http://localhost/appearances';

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

    private function payload(string $action,int $revision=1): array
    {
        return compact('action','revision')+['reason'=>'公式の記録で照合','confirm'=>'1'];
    }

    public function test_detach_and_restore_preserve_identity_and_all_reads(): void
    {
        $this->isolated(function($f) {
            $id=$f['a1']; $url=self::URL.'/'.$id;
            $old=$f['ev']; $new=$this->evidence('appearance');
            $link=Appearance::find($id)->evidenceLinks->sole();
            $this->post($url,$this->payload('attach')+['proof'=>$new])->assertRedirect($url);
            $this->post($url,$this->payload('detach',2)+['proof'=>$old])->assertRedirect($url);
            $this->get($url)->assertOk()->assertSee('解除済み　1 件')->assertSee('出演根拠　1 件');
            $this->get(self::URL.'?program='.$f['program'])->assertOk()->assertViewHas('rows',fn($r)=>$r->firstWhere('id',$id)->evidence_links_count===1);
            self::assertFalse(EvidenceItem::find($old)->appearanceLinks()->where('appearance_id',$id)->exists());
            self::assertTrue(Appearance::find($f['a4'])->evidenceLinks()->where('evidence_item_id',$old)->exists());
            $view=app(\App\Services\Media\EpisodePreviewService::class)->review($f['e1']);
            self::assertSame([$new],$view['source']['rows']['a'.$id]['proofs']);
            $this->post($url,$this->payload('detach',2)+['proof'=>$old])->assertStatus(409);
            $this->post($url,$this->payload('attach',3)+['proof'=>$old])->assertStatus(422);
            $this->post($url,$this->payload('detach',3)+['proof'=>$new])->assertStatus(422);
            $this->post($url,$this->payload('reconnect',3)+['proof'=>$old])->assertRedirect($url);
            self::assertSame($link->id,Appearance::find($id)->evidenceLinks()->where('evidence_item_id',$old)->sole()->id);
            self::assertSame(2,AppearanceEvidenceLink::where('appearance_id',$id)->count());
            self::assertSame(['detach','reconnect'],ReviewAction::where('target_type','appearance_evidence_links')->where('target_id',$link->id)->orderBy('id')->pluck('action')->all());
        });
    }

    public function test_last_official_proof_and_revoked_history(): void
    {
        $this->isolated(function($f) {
            $url=self::URL.'/'.$f['a1'];
            $proof=['proof'=>$f['ev']];
            F::insert('appearance_evidence_links',['appearance_id'=>$f['a1'],'evidence_item_id'=>$this->evidence('appearance'),'evidence_role'=>'contradicting']);
            $this->post($url,$this->payload('detach')+$proof)->assertStatus(422)->assertSee('最後の公式出演根拠');
            $this->post($url,$this->payload('revoke'))->assertRedirect($url);
            $this->post($url,$this->payload('detach',2)+$proof)->assertRedirect($url);
            $this->get($url)->assertOk()->assertSee('EVIDENCE_INSUFFICIENT');
            $this->post($url,$this->payload('reactivate',3)+$proof)->assertStatus(422);
            $this->post($url,$this->payload('reconnect',3)+$proof)->assertRedirect($url);
            $this->get($url)->assertSee('APPEARANCE_REVOKED')->assertDontSee('EVIDENCE_INSUFFICIENT');
            $this->post($url,$this->payload('reactivate',4)+$proof)->assertRedirect($url);
        });
    }

    public function test_candidate_does_not_implicitly_reconnect(): void
    {
        $this->isolated(function($f) {
            $url=self::URL.'/'.$f['a1'];
            $cid=F::insert('appearance_candidates',['candidate_key'=>bin2hex(random_bytes(32)),'review_status'=>'awaiting_evidence']);
            F::insert('candidate_evidence_links',['candidate_id'=>$cid,'evidence_item_id'=>$f['ev']]);
            $preview='http://localhost/candidates/'.$cid.'/approval-preview';
            $d=['episode_id'=>$f['e1'],'member_id'=>$f['member'],'expected_revision'=>1,'quality'=>'confirmed','type'=>'guest','basis'=>'studio','evidence_ids'=>[$f['ev']]];
            $this->post($url,$this->payload('attach')+['proof'=>$this->evidence('appearance')])->assertRedirect();
            $ticket=$this->post($preview,$d)->assertOk()->viewData('ticket');
            $this->post($url,$this->payload('detach',2)+['proof'=>$f['ev']])->assertRedirect();
            $this->post($preview,$d)->assertStatus(409)->assertSee('解除済み');
            $this->post('http://localhost/candidates/'.$cid.'/approve',['ticket'=>$ticket,'reason'=>'照合','quality_checked'=>1,'checked'=>1,'existing'=>1])->assertStatus(409);
            self::assertSame(1,Appearance::find($f['a1'])->evidenceLinks()->count());
            $this->post($url,$this->payload('reconnect',3)+['proof'=>$f['ev']])->assertRedirect();
            $this->post($preview,$d)->assertOk();
        });
    }

    public function test_failure_of_parent_audit_rolls_back_detachment(): void
    {
        $this->isolated(function($f) {
            $id=$f['a1'];
            $p=$this->evidence('appearance');
            $link=F::insert('appearance_evidence_links',['appearance_id'=>$id,'evidence_item_id'=>$p]);
            $events=ReviewAction::getEventDispatcher();
            ReviewAction::setEventDispatcher(clone $events);
            try {
                ReviewAction::creating(fn($a)=>$a->target_type!=='appearances');
                app(\App\Services\Media\AppearanceMutationService::class)->change($id,'detach','照合',1,['proof'=>$p]);
                self::fail('保存中止が必要です');
            } catch (\RuntimeException $e) {
                self::assertSame('実績・履歴の保存中止',$e->getMessage());
            } finally { ReviewAction::setEventDispatcher($events); }
            self::assertSame(1,Appearance::find($id)->lock_version);
            self::assertSame(2,Appearance::find($id)->evidenceLinks()->count());
            self::assertFalse(ReviewAction::where('target_type','appearance_evidence_links')->where('target_id',$link)->exists());
        });
    }
}
