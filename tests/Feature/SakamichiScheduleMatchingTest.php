<?php

declare(strict_types=1);

namespace Tests\Feature;
use App\Services\Media\{ScheduleImportService,ScheduleMatchService,CandidateQueryService};

use Illuminate\Support\Facades\DB;
use App\Models\{AppearanceCandidate as Candidate,ReviewAction};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiScheduleMatchingTest extends TestCase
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
        try { $this->travelTo(now()->setDate(2028,2,1)); $test(F::create()); }
        finally { $this->travelBack(); DB::rollBack(); }
        self::assertSame(0, DB::transactionLevel());
    }

    private function add(string $names,string $title='架空テスト外番組',string $time='00:30'): int
    {
        $html='<div class="js-apischedule-list"><div class="sc--day"><p class="sc--day__d">01</p><p class="sc--day__w">Fri</p>'
            .'<div class="m--scone"><a class="m--scone__a" href="/s/n46/media/detail/8912345?wd00=2027&amp;wd01=01&amp;wd02=01&amp;pri1=202701">'
            .'<div class="m--scone__cat tv"><p class="m--scone__cat__name">テレビ</p><p class="m--scone__st">'.$time.'〜</p></div>'
            .'<p class="m--scone__start">'.$time.'〜</p><p class="m--scone__ttl">架空局「'.$title.'」'.$names.'</p></a></div></div></div>';
        $run=(new ScheduleImportService())->import('nogi_official_schedule','2027-01',$html,true);
        return \App\Models\CollectionRun::findOrFail($run['run_id'])->sourceRecordVersions()->sole()
            ->evidenceItems()->sole()->candidateLinks()->sole()->candidate_id;
    }

    public function test_suggestions_for_multiple_people_and_title_do_not_write(): void
    {
        $this->isolated(function($f) {
            foreach (['架空一'=>'member','架空二'=>'member2'] as $alias=>$key) {
                F::insert('member_aliases',['member_id'=>$f[$key],'alias'=>$alias,'normalized_alias'=>$alias]);
            }
            $id=$this->add('架空一、架空二');
            $url=self::URL.'/'.$id;
            $before=Candidate::findOrFail($id)->getRawOriginal();
            $r=$this->get($url)->assertOk()->assertSee('複数名の掲載')->viewData('suggestions');
            self::assertSame([$f['member'],$f['member2']],$r['memberIds']);
            self::assertSame([$f['program']],$r['programIds']);
            self::assertSame([$f['e1']],$r['episodeIds']);
            self::assertSame('2027/01/01 00:30',$r['time']);
            self::assertSame($before,Candidate::findOrFail($id)->getRawOriginal());
            DB::table('appearance_candidates')->where('id',$id)->update(['review_status'=>'awaiting_evidence']);
            $this->get($url.'/approval')->assertOk()->assertSee('【開始日時一致】')
                ->assertDontSee('value="'.$f['member'].'" selected',false)
                ->assertViewHas('episodes',fn($e)=>$e->first()->id===$f['e1']);
            self::assertNull(Candidate::findOrFail($id)->appearance_id);
        });
    }

    public function test_collisions_across_aliases_are_kept_and_refreshed(): void
    {
        $this->isolated(function($f) {
            $id=$this->add('同名','架空略称');
            $c=(new CandidateQueryService())->detail($id);
            $service=new ScheduleMatchService();
            self::assertSame([],$service->suggest($c)['memberIds']);
            foreach ([$f['member'],$f['member2']] as $member) {
                F::insert('member_aliases',['member_id'=>$member,'alias'=>'同名','normalized_alias'=>'同名']);
            }
            $other=F::insert('programs',['canonical_name'=>'架空番組別']);
            foreach ([$f['program'],$other] as $program) {
                F::insert('program_aliases',['program_id'=>$program,'alias'=>'架空略称','normalized_alias'=>'架空略称']);
            }
            $r=$service->suggest($c);
            self::assertSame('ambiguous',$r['people'][0]['status']);
            self::assertCount(2,$r['programIds']);
            $this->get(self::URL.'/'.$id)->assertOk()->assertSee('複数一致・要確認');
        });
    }

    public function test_scheduled_midnight_then_cancelled_and_missing_name(): void
    {
        $this->isolated(function($f) {
            $id=$this->add('6期生','架空テスト外番組','25:00');
            $c=(new CandidateQueryService())->detail($id);
            $service=new ScheduleMatchService();
            $r=$service->suggest($c);
            self::assertSame([],$r['people']);
            self::assertSame('2027/01/02 01:00',$r['time']);
            self::assertSame([],$r['episodeIds']);
            $b=F::insert('broadcasts',['episode_id'=>$f['e1'],'channel_id'=>$f['ch'],'broadcast_key'=>hash('sha256','sktv-scheduled-match'),
                'scheduled_start_at'=>'2027-01-01 16:00:00','air_status'=>'scheduled','broadcast_kind'=>'delayed']);
            self::assertSame([$f['e1']],$service->suggest($c)['episodeIds']);
            DB::table('broadcasts')->where('id',$b)->update(['air_status'=>'cancelled']);
            self::assertSame([],$service->suggest($c)['episodeIds']);
        });
    }

    public function test_stale_slot_and_manual_candidate_are_kept_separate(): void
    {
        $this->isolated(function($f) {
            $id=$this->add('架空一');
            $c=(new CandidateQueryService())->detail($id);
            $c->raw_member_text='旧表記';
            self::assertSame(['current'=>false],(new ScheduleMatchService())->suggest($c));
            self::assertNull((new ScheduleMatchService())->suggest(new Candidate()));
        });
    }
}
