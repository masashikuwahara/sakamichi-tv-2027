<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Models\{AppearanceCandidate as Candidate,ReviewAction};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiCandidateMatchingTest extends TestCase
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

    private function alias(int $member): void
    {
        F::insert('member_aliases',['member_id'=>$member,'alias'=>'架空の同名','normalized_alias'=>'架空の同名']);
    }

    public function test_ambiguous_member_requires_explicit_resolution_and_audit(): void
    {
        $this->isolated(function($f) {
            [$url,$data,$id]=$this->candidate($f);
            $this->alias($f['member']);
            $this->alias($f['member2']);
            DB::table('appearance_candidates')->where('id',$id)->update(['raw_member_text'=>'架空の　同名','raw_program_text'=>'架空テスト外番組']);
            $matches=$this->get($url.'/approval')->assertOk()->assertSee('複数一致')->assertSee('【番組一致】')
                ->assertDontSee('value="'.$f['member2'].'" selected',false)->viewData('matches');
            self::assertSame(['status'=>'ambiguous','candidates'=>[$f['member'],$f['member2']]],$matches['member']);
            self::assertSame('match',$matches['program']['status']);
            $payload=$this->ticket($url,$data);
            $this->post($url.'/approve',$payload)->assertStatus(422);
            self::assertNull(Candidate::find($id)->member_id);
            self::assertSame('awaiting_evidence',Candidate::find($id)->review_status->value);
            $this->post($url.'/approve',$payload+['resolved'=>'1'])->assertRedirect($url);
            self::assertSame($f['member2'],Candidate::find($id)->member_id);
            $audit=ReviewAction::where('target_type','appearance_candidates')->where('target_id',$id)->latest('id')->first();
            self::assertTrue($audit->new_values['resolution_confirmed']);
            self::assertEquals($matches,$audit->new_values['name_matches']);
        });
    }

    public function test_program_alias_collision_does_not_choose_episode(): void
    {
        $this->isolated(function($f) {
            [$url,$data,$id]=$this->candidate($f);
            $other=F::insert('programs',['canonical_name'=>'他の同名番組','default_genre'=>'variety']);
            foreach ([$f['program'],$other] as $program) {
                F::insert('program_aliases',['program_id'=>$program,'alias'=>'架空略称','normalized_alias'=>'架空略称']);
            }
            DB::table('appearance_candidates')->where('id',$id)->update(['raw_program_text'=>'架空略称']);
            $m=$this->get($url.'/approval')->assertOk()->assertSee('他の同名番組')->viewData('matches');
            self::assertSame(['status'=>'ambiguous','candidates'=>[$f['program'],$other]],$m['program']);
            self::assertNull(Candidate::find($id)->episode_id);
            $this->post($url.'/approval-preview',$data)->assertOk()->assertSee('番組の一致候補が複数')->assertSee('name="resolved"',false);
            $this->post($url.'/approve',$this->ticket($url,$data))->assertStatus(422);
        });
    }

    public function test_alias_changes_invalidate_preview_and_unmatched_selection_warns(): void
    {
        $this->isolated(function($f) {
            [$url,$data,$id]=$this->candidate($f);
            $this->alias($f['member']);
            DB::table('appearance_candidates')->where('id',$id)->update(['raw_member_text'=>'架空の同名']);
            $this->post($url.'/approval-preview',$data)->assertOk()->assertSee('本人の選択が原表記の一致候補と異なります');
            $d=$this->ticket($url,$data);
            $this->alias($f['member2']);
            $this->post($url.'/approve',$d+['resolved'=>1])->assertStatus(409);
            self::assertNull(Candidate::find($id)->appearance_id);
            $resolver=new \App\Services\Media\MemberResolver();
            self::assertSame('not_found',$resolver->resolve(str_repeat('木',101))['status']);
            self::assertSame('not_found',$resolver->resolve('架空の')['status']);
        });
    }
}
