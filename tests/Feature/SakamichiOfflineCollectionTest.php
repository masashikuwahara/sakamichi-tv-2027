<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\{ReviewAction,SourceDefinition};
use App\Services\Media\{OfflineCollectionService,SourceVersioningService};
use Illuminate\Support\Facades\{DB,Http};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiOfflineCollectionTest extends TestCase
{
    private const DAY='2027-01-01';

    private function isolated(callable $test): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql',DB::connection()->getDriverName());
        self::assertSame('sakamichi_tv_2027_test',DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('+00:00',DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        self::assertSame(1,(int)DB::selectOne('SELECT @@foreign_key_checks AS enabled')->enabled);
        self::assertSame(0,DB::transactionLevel());
        Http::preventStrayRequests();
        Http::fake();
        DB::beginTransaction();
        try {
            $s=SourceDefinition::create(['code'=>'fixture_'.bin2hex(random_bytes(6)),'source_type'=>'other']);
            $test(new OfflineCollectionService(),$s);
            self::assertFalse($s->refresh()->enabled);
            Http::assertNothingSent();
        } finally { DB::rollBack(); }
        self::assertSame(0,DB::transactionLevel());
    }

    private function item(string $text='A'): array
    {
        return ['id'=>'article1','url'=>'https://example.invalid/show','text'=>$text,
            'slots'=>['guest1'=>['raw_member_text'=>'架空出演者','raw_program_text'=>'架空番組','raw_schedule_text'=>$text]]];
    }

    public function test_repeat_and_a_b_a_preserve_identity(): void
    {
        $this->isolated(function($service,$s) {
            $a=$this->item();
            $first=$service->replay($s->code,self::DAY,'complete',[$a,$a]);
            self::assertSame(1,$first['items']);
            $r=$s->sourceRecords()->sole();
            $c=$r->appearanceCandidates()->sole();
            self::assertSame('new',$c->review_status->value);
            self::assertNull($c->member_id);
            self::assertNull($c->appearance_id);
            $repeat=$service->replay($s->code,self::DAY,'complete',[$a]);
            self::assertSame(0,$repeat['versions_written']);
            self::assertSame(0,$repeat['candidates_upserted']);
            self::assertSame(1,$c->refresh()->review_revision);
            $service->replay($s->code,self::DAY,'complete',[$this->item('B')]);
            $service->replay($s->code,self::DAY,'complete',[$a]);
            $versions=$r->versions()->orderBy('version_no')->get();
            self::assertSame([1,2,3],$versions->pluck('version_no')->all());
            self::assertSame($versions[0]->content_hash,$versions[2]->content_hash);
            self::assertNotSame($versions[0]->content_hash,$versions[1]->content_hash);
            self::assertSame($c->id,$r->appearanceCandidates()->sole()->id);
            self::assertSame(3,$c->refresh()->review_revision);
            self::assertSame(3,$c->evidenceLinks()->count());
            self::assertSame('other',$c->evidenceLinks()->first()->evidenceItem->source_class->value);
            self::assertNotNull($c->requires_recheck_at);
            self::assertSame(4,$s->collectionRuns()->count());
        });
    }

    public function test_change_and_disappearance_leave_accepted_appearance_untouched(): void
    {
        $this->isolated(function($service,$s) {
            $f=F::create();
            $before=DB::table('appearances')->orderBy('id')->get()->toJson();
            $service->replay($s->code,self::DAY,'complete',[$this->item()]);
            $r=$s->sourceRecords()->sole();
            $c=$r->appearanceCandidates()->sole();
            $c->update(['appearance_id'=>$f['a1'],'member_id'=>$f['member'],'episode_id'=>$f['e1'],'review_status'=>'accepted_confirmed']);
            $b=$this->item('25:30');
            $b['url']='https://example.invalid/new';
            $service->replay($s->code,self::DAY,'complete',[$b]);
            self::assertSame($r->id,$s->sourceRecords()->sole()->id);
            self::assertSame($b['url'],$r->refresh()->canonical_url);
            self::assertSame('25:30',$c->refresh()->raw_schedule_text);
            $service->replay($s->code,self::DAY,'failed');
            $service->replay($s->code,self::DAY,'complete');
            self::assertNull($r->refresh()->missing_since_at);
            foreach ([1,0] as $n) {
                $run=$service->replay($s->code,self::DAY,'complete',[],['article1']);
                self::assertSame($n,$run['missing']);
            }
            self::assertNotNull($r->refresh()->missing_since_at);
            self::assertSame(3,$c->refresh()->review_revision);
            $service->replay($s->code,self::DAY,'complete',[$b]);
            self::assertNull($r->refresh()->missing_since_at);
            self::assertSame(4,$c->refresh()->review_revision);
            self::assertSame('accepted_confirmed',$c->review_status->value);
            self::assertSame($f['a1'],$c->appearance_id);
            self::assertSame(2,$r->versions()->count());
            self::assertSame($before,DB::table('appearances')->orderBy('id')->get()->toJson());
        });
    }

    public function test_coverage_and_retry_keep_separate_history(): void
    {
        $this->isolated(function($service,$s) {
            self::assertSame(0,$s->coverageDays()->count());
            foreach (['failed','unavailable','partial','complete'] as $status) {
                $out=$service->replay($s->code,self::DAY,$status);
                $row=$s->coverageDays()->sole();
                self::assertSame(self::DAY,$row->target_date_jst);
                self::assertSame($out['run_id'],$row->collection_run_id);
                self::assertSame($status==='complete'?'complete_no_items':$status,$row->coverage_status->value);
            }
            $out=$service->replay($s->code,self::DAY,'complete',[$this->item()]);
            self::assertSame('complete',$s->coverageDays()->sole()->coverage_status->value);
            self::assertSame(['failed','unavailable','partial','complete_no_items','complete'],
                $s->collectionRuns()->orderBy('id')->get()->map(fn($run)=>$run->counts_json['coverage'])->all());
            self::assertSame('succeeded',$out['status']);
        });
    }

    public function test_slot_order_is_irrelevant_and_sources_are_isolated(): void
    {
        $this->isolated(function($service,$s) {
            $other=SourceDefinition::create(['code'=>$s->code.'_b','source_type'=>'other']);
            $item=$this->item();
            $item['slots']['guest2']=$item['slots']['guest1'];
            foreach ([$s,$other] as $source) {
                $service->replay($source->code,self::DAY,'complete',[$item]);
                self::assertSame(2,$source->sourceRecords()->sole()->appearanceCandidates()->count());
            }
            $item['slots']=array_reverse($item['slots'],true);
            self::assertSame(0,$service->replay($s->code,self::DAY,'complete',[$item])['versions_written']);
            unset($item['slots']['guest1']);
            $service->replay($s->code,self::DAY,'complete',[$item]);
            self::assertSame(2,$s->sourceRecords()->sole()->appearanceCandidates()->requiringRecheck()->count());
            self::assertSame(0,$other->sourceRecords()->sole()->appearanceCandidates()->requiringRecheck()->count());
        });
    }

    public function test_invalid_or_real_inputs_cannot_write(): void
    {
        $this->isolated(function($service,$s) {
            $item=$this->item();
            foreach ([
                fn()=>$service->replay($s->code,'2027-02-29','complete'),
                fn()=>$service->replay($s->code,self::DAY,'partial',[],['article1']),
                fn()=>$service->replay($s->code,self::DAY,'failed',[$item]),
                fn()=>$service->replay($s->code,self::DAY,'complete',[$item,$this->item('B')]),
                fn()=>$service->replay($s->code,self::DAY,'complete',[['url'=>'https://example.org']+$item]),
                fn()=>(new SourceVersioningService(1))->store($s->id,str_repeat('a',64),str_repeat('0',64),$item)
            ] as $bad) {
                try { $bad(); self::fail('Fixture must be rejected'); }
                catch (\InvalidArgumentException $e) { self::assertNotEmpty($e->getMessage()); }
            }
            $s->update(['source_type'=>'group_official']);
            try { $service->replay($s->code,self::DAY,'complete',[$item]); self::fail('Official source'); }
            catch (\LogicException $e) { self::assertSame('Disabled fixture source required.',$e->getMessage()); }
            self::assertSame(0,$s->collectionRuns()->count());
        });
    }

    public function test_audit_abort_rolls_back_batch(): void
    {
        $this->isolated(function($service,$s) {
            $events=ReviewAction::getEventDispatcher();
            ReviewAction::setEventDispatcher(clone $events);
            try {
                ReviewAction::creating(fn($audit)=>$audit->target_type!=='candidate_evidence_links');
                $service->replay($s->code,self::DAY,'complete',[$this->item()]);
                self::fail('Expected abort');
            } catch (\RuntimeException $e) {
                self::assertSame('Offline write aborted.',$e->getMessage());
            } finally { ReviewAction::setEventDispatcher($events); }
            self::assertSame(0,$s->sourceRecords()->count());
            self::assertSame(0,$s->collectionRuns()->count());
            self::assertSame(0,$s->coverageDays()->count());
        });
    }

    public function test_month_reports_missing_days_and_retry_without_writing_gaps(): void
    {
        $this->isolated(function($service,$s) {
            $report=new \App\Services\Media\CoverageReporter();
            $this->travelTo(new \DateTimeImmutable('2027-01-31 15:01:00 UTC'));
            try {
                $service->replay($s->code,'2027-01-31','complete');
                $service->replay($s->code,'2027-02-01','failed');
                $service->replay($s->code,'2027-02-02','unavailable');
                $service->replay($s->code,'2027-02-03','complete');
                $service->replay($s->code,'2027-02-04','partial',[$this->item()]);
                $days=$report->month($s->id,'2027-02');
                self::assertCount(28,$days);
                self::assertSame('failed',$days['2027-02-01']['status']);
                self::assertSame('2027-02-01 00:01:00',$days['2027-02-01']['checked_at_jst']);
                self::assertSame('unavailable',$days['2027-02-02']['status']);
                self::assertSame('complete_no_items',$days['2027-02-03']['status']);
                self::assertSame('partial',$days['2027-02-04']['status']);
                self::assertSame(['status'=>'not_checked','run_id'=>null,'checked_at_jst'=>null],$days['2027-02-05']);
                $retry=$service->replay($s->code,'2027-02-01','complete',[$this->item()]);
                $latest=$report->month($s->id,'2027-02');
                self::assertSame('complete',$latest['2027-02-01']['status']);
                self::assertSame($retry['run_id'],$latest['2027-02-01']['run_id']);
                self::assertCount(29,$report->month($s->id,'2028-02'));
                self::assertSame(5,$s->coverageDays()->count());
            } finally { $this->travelBack(); }
        });
    }
}
