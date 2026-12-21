<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Models\{AppearanceCandidate as Candidate,ReviewAction};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiAppearanceManagementTest extends TestCase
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

    public function test_list_detail_and_effective_filters(): void
    {
        $this->isolated(function($f) {
            $base=self::URL.'?program='.$f['program'];
            $this->get($base)->assertOk()->assertViewHas('rows',fn($r)=>$r->total()===4);
            $this->get($base.'&from=2027-01-01&to=2027-01-02&group='.$f['g']['aoba'].'&decision=countable')
                ->assertOk()->assertViewHas('rows',fn($r)=>$r->total()===1 && $r->first()->id===$f['a1']);
            $this->get($base.'&drama=yes&quality=provisional&type=regular')->assertOk()
                ->assertViewHas('rows',fn($r)=>$r->total()===1 && $r->first()->id===$f['a2']);
            $this->get($base.'&missing=yes')->assertOk()->assertViewHas('rows',fn($r)=>$r->total()===0);
            $this->get(self::URL.'/'.$f['a1'])->assertOk()->assertSee('出演を取り消す');
            $this->get(self::URL.'?from=2027-02-30')->assertStatus(422);
            $this->get(self::URL.'?status=bad')->assertStatus(422);
        });
    }

    public function test_revoke_and_reactivate_same_identity(): void
    {
        $this->isolated(function($f) {
            $id=$f['a1']; $url=self::URL.'/'.$id;
            $this->post($url,$this->payload('revoke'))->assertRedirect($url);
            $this->get($url)->assertSee('APPEARANCE_REVOKED')->assertSee('同じIDで再採用');
            $this->post($url,$this->payload('revoke'))->assertStatus(409);
            $this->post($url,$this->payload('reactivate',2))->assertStatus(422);
            $this->post($url,$this->payload('reactivate',2)+['proof'=>$f['ev']])->assertRedirect($url);
            $this->get($url)->assertDontSee('APPEARANCE_REVOKED')->assertSee('集計対象');
            self::assertSame(1,DB::table('appearances')->where('episode_id',$f['e1'])->where('member_id',$f['member'])->count());
            self::assertSame(3,DB::table('appearances')->find($id)->lock_version);
            self::assertSame(['revoke','reactivate'],ReviewAction::where('target_type','appearances')->where('target_id',$id)->orderBy('id')->pluck('action')->all());
        });
    }

    public function test_correction_requires_linked_official_proof_and_reason(): void
    {
        $this->isolated(function($f) {
            $id=$f['a2']; $url=self::URL.'/'.$id;
            $d=$this->payload('correct')+['quality'=>'confirmed','type'=>'guest','proof'=>$f['ev']];
            foreach (['reason'=>'　','confirm'=>'0','proof'=>$this->evidence('appearance'),'quality'=>'unknown','type'=>'invalid','member_id'=>7] as $k=>$v) {
                $this->post($url,[$k=>$v]+$d)->assertStatus(422);
            }
            $this->post($url,$d)->assertRedirect($url);
            $this->get($url)->assertOk()->assertSee('簡易採用 → 確認済み')->assertSee('レギュラー → ゲスト');
            self::assertSame(2,DB::table('appearances')->find($id)->lock_version);
        });
    }

    public function test_attach_once_and_reject_wrong_kind(): void
    {
        $this->isolated(function($f) {
            $url=self::URL.'/'.$f['a1']; $id=$this->evidence('appearance');
            $this->get($url.'?lookup='.$id)->assertOk()->assertSee('追加候補');
            $this->post($url,$this->payload('attach')+['proof'=>$this->evidence('broadcast')])->assertStatus(422);
            $this->post($url,$this->payload('attach')+['proof'=>$id])->assertRedirect($url);
            $this->post($url,$this->payload('attach',2)+['proof'=>$id])->assertStatus(422);
            self::assertSame(2,DB::table('appearance_evidence_links')->where('appearance_id',$f['a1'])->count());
        });
    }

    public function test_failed_audit_rolls_back_link_and_version(): void
    {
        $this->isolated(function($f) {
            $events=ReviewAction::getEventDispatcher();
            ReviewAction::setEventDispatcher(clone $events);
            $id=$this->evidence('appearance');
            try {
                ReviewAction::creating(fn($a)=>$a->target_type!=='appearances');
                app(\App\Services\Media\AppearanceMutationService::class)->change($f['a1'],'attach','照合',1,['proof'=>$id]);
                self::fail('保存中止が必要です');
            } catch (\RuntimeException $e) {
                self::assertSame('実績・履歴の保存中止',$e->getMessage());
            } finally { ReviewAction::setEventDispatcher($events); }
            self::assertSame(1,DB::table('appearances')->find($f['a1'])->lock_version);
            self::assertFalse(DB::table('appearance_evidence_links')->where('evidence_item_id',$id)->exists());
        });
    }
}
