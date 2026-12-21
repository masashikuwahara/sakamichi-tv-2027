<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Models\{AppearanceCandidate as Candidate,ReviewAction};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiCandidateReviewTest extends TestCase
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
        try { $test(F::create()); }
        finally { DB::rollBack(); }
        self::assertSame(0, DB::transactionLevel());
    }

    private function payload(): array
    {
        return ['raw_member_text'=>'テスト候補','raw_program_text'=>'番組','raw_schedule_text'=>'12月31日25時',
            'source_class'=>'group_official','url'=>'https://example.invalid/'.bin2hex(random_bytes(8)),
            'excerpt_or_note'=>'出典確認','reason'=>'手動で照合'];
    }

    private function createCandidate(array $data=[]): int
    {
        return F::insert('appearance_candidates',$data+['candidate_key'=>bin2hex(random_bytes(32))]);
    }

    private function counts(): array
    {
        return array_map(fn($t)=>DB::table($t)->count(),['appearance_candidates','evidence_items','candidate_evidence_links','review_actions','appearances']);
    }

    public function test_manual_atomic_and_idempotent(): void
    {
        $this->isolated(function() {
            $data=$this->payload();
            $before=$this->counts();
            $this->get(self::URL.'/manual')->assertOk()->assertSee('候補を登録');
            $this->post(self::URL.'/manual',$data)->assertRedirect();
            $c=Candidate::where('reason',$data['reason'])->latest('id')->firstOrFail();
            self::assertSame('new',$c->review_status->value);
            self::assertNull($c->member_id);
            self::assertNull($c->episode_id);
            self::assertSame(1,$c->review_revision);
            self::assertSame($data['url'],$c->evidenceLinks->first()->evidenceItem->url);
            $this->post(self::URL.'/manual',['reason'=>'別の理由','raw_member_text'=>'　テスト候補 ']+$data)->assertStatus(409);
            self::assertSame([1,1,1,3,0],array_map(fn($n,$b)=>$n-$b,$this->counts(),$before));
            $this->get(self::URL.'/'.$c->id)->assertOk()->assertSee('候補を審査');
        });
    }

    public function test_bad_input_and_remote_requests_do_not_write(): void
    {
        $this->isolated(function() {
            $before=$this->counts();
            foreach ([['url'=>'javascript:alert(1)'],['url'=>'https://user:pass@example.org'],['reason'=>'　'],
                ['source_class'=>'invalid'],['excerpt_or_note'=>[]],['member_id'=>1],
                ['raw_member_text'=>' ','raw_program_text'=>null,'raw_schedule_text'=>null]] as $bad) {
                $this->post(self::URL.'/manual',$bad+$this->payload())->assertStatus(422);
            }
            $this->post(self::URL.'/manual?x=1',$this->payload())->assertStatus(422);
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.55'])->post(self::URL.'/manual',$this->payload())->assertForbidden();
            self::assertSame($before,$this->counts());
        });
    }

    public function test_hold_reject_reopen_and_revision(): void
    {
        $this->isolated(function() {
            $id=$this->createCandidate();
            $url=self::URL.'/'.$id;
            $data=['expected_revision'=>1,'reason'=>'未確定'];
            $this->post($url.'/hold',$data)->assertRedirect();
            $this->post($url.'/hold',$data)->assertStatus(409)->assertSee('STALE_REVIEW');
            $this->get($url.'/review')->assertOk()->assertSee('除外を確定');
            $d=['expected_revision'=>2,'confirmed'=>'1','reason'=>'再放送のみ'];
            $this->post($url.'/reject',$d)->assertStatus(422);
            $this->post($url.'/reject',['reason_code'=>'bad']+$d)->assertStatus(422);
            $this->post($url.'/reject',['reason_code'=>'rerun_only']+$d)->assertRedirect();
            $c=Candidate::findOrFail($id);
            self::assertSame('rejected',$c->review_status->value);
            self::assertSame(3,$c->review_revision);
            $d=['expected_revision'=>3,'reason'=>'新たな出典'];
            $this->post($url.'/hold',$d)->assertStatus(422);
            $this->post($url.'/hold',$d+['source_class'=>'program_official','url'=>'https://example.invalid/new','excerpt_or_note'=>'新情報'])->assertRedirect();
            self::assertSame('awaiting_evidence',$c->refresh()->review_status->value);
            self::assertSame(4,$c->review_revision);
            self::assertSame(1,$c->evidenceLinks()->count());
            self::assertSame(3,ReviewAction::where('target_type','appearance_candidates')->where('target_id',$id)->count());
        });
    }

    public function test_duplicate_compares_both_revisions_and_preserves_rows(): void
    {
        $this->isolated(function($f) {
            $id=$this->createCandidate(['review_status'=>'awaiting_evidence','member_id'=>$f['member']]);
            $other=$this->createCandidate(['member_id'=>$f['member']]);
            $wrong=$this->createCandidate(['member_id'=>$f['member2']]);
            $url=self::URL.'/'.$id;
            $this->get($url.'/review?target='.$other)->assertOk()->assertSee('との重複を確定');
            $d=['expected_revision'=>1,'target'=>$other,'target_revision'=>1,'reason'=>'同一の出典','confirmed'=>'1'];
            foreach ([['target'=>$id,422],['target'=>$wrong,409],['target_revision'=>2,409],['confirmed'=>0,422]] as $v) {
                $code=array_pop($v);
                $this->post($url.'/mark-duplicate',$v+$d)->assertStatus($code);
            }
            $this->post($url.'/mark-duplicate',$d)->assertRedirect();
            self::assertSame('duplicate',Candidate::find($id)->review_status->value);
            self::assertSame(1,Candidate::find($other)->review_revision);
            $audit=ReviewAction::where('target_type','appearance_candidates')->where('target_id',$id)->firstOrFail();
            self::assertSame($other,$audit->new_values['duplicate_of_candidate_id']);
            $this->post($url.'/mark-duplicate',$d)->assertStatus(409);
        });
    }

    public function test_accepted_recheck_preserves_appearance(): void
    {
        $this->isolated(function($f) {
            $id=$this->createCandidate(['review_status'=>'accepted_confirmed','member_id'=>$f['member'],'episode_id'=>$f['e1'],'appearance_id'=>$f['a1']]);
            $url=self::URL.'/'.$id.'/hold';
            $before=DB::table('appearances')->find($f['a1']);
            $data=['expected_revision'=>1,'reason'=>'要再確認'];
            $this->post($url,$data)->assertStatus(409);
            Candidate::whereKey($id)->update(['requires_recheck_at'=>now()]);
            $this->post($url,$data)->assertRedirect();
            self::assertSame($f['a1'],Candidate::find($id)->appearance_id);
            self::assertEquals($before,DB::table('appearances')->find($f['a1']));
        });
    }

    public function test_audit_failure_rolls_back_candidate_and_proof(): void
    {
        $this->isolated(function() {
            $before=$this->counts();
            $events=ReviewAction::getEventDispatcher();
            ReviewAction::setEventDispatcher(clone $events);
            try {
                ReviewAction::creating(function($a) {
                    if ($a->target_type==='candidate_evidence_links') { throw new \RuntimeException('audit failure'); }
                });
                try {
                    app(\App\Services\Media\CandidateReviewService::class)->storeManual($this->payload());
                    self::fail('missing failure');
                } catch (\RuntimeException $e) { self::assertSame('audit failure',$e->getMessage()); }
                self::assertSame($before,$this->counts());
            } finally { ReviewAction::setEventDispatcher($events); }
        });
    }
}
