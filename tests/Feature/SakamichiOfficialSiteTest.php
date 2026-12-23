<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Media\{SakuraSchedule,ScheduleInspection};
use Illuminate\Support\Facades\{Artisan,Http};
use Tests\TestCase;

final class SakamichiOfficialSiteTest extends TestCase
{
    private function page(string $rows): string
    {
        return '<html><body><div class="com-calendindinav"><p class="year">2026</p><p class="month">12</p></div>'
            .'<div id="schedule_area"><ul><li><p class="type">テレビ</p><a class="js-schedule-detail-modal" href="#count_42_03">MORE</a></li></ul></div>'
            .$rows.'</body></html>';
    }

    private function row(string $day='03',string $actors='',string $time='25:56'): string
    {
        return '<div class="module-modal js-schedule-detail count_42_'.$day.'"><p class="date">2026.12.'.$day.'&nbsp;&nbsp;'.$time.'～</p>'
            .'<p class="type">テレビ</p><h2 class="title">架空局「テスト」</h2><ul class="members">'.$actors.'</ul></div>';
    }

    public function test_monthly_list_duplicates_repeat_dates_and_rollover(): void
    {
        $r=(new SakuraSchedule())->parse($this->page($this->row().$this->row().$this->row('31')
            .str_replace('テレビ','配信',$this->row('05'))),'2026-12');
        self::assertCount(2,$r['items']);
        self::assertSame([],$r['warnings']);
        self::assertNotSame($r['items'][0]['id'],$r['items'][1]['id']);
        self::assertSame('2026-12-31 16:56:00.000000',$r['items'][1]['scheduled_utc']);
        self::assertSame('2026-12-31 25:56',$r['items'][1]['slots']['listing']['raw_schedule_text']);
    }

    public function test_member_slots_do_not_assume_group_membership(): void
    {
        $a='<li><a href="/s/s46/artist/19?ima=0000">架空 一</a></li>';
        $b='<li><a href="/s/s46/artist/24">架空 二</a></li>';
        $g='<li><a href="/s/s46/artist/kanji?ima=0000">櫻坂46</a></li>';
        $rows=$this->row('03',$a.$b.$a,'5:20').$this->row('10',$g).$this->row('17');
        $r=(new SakuraSchedule())->parse($this->page($rows),'2026-12')['items'];
        self::assertSame(['artist_19','artist_24'],array_keys($r[0]['slots']));
        self::assertSame('架空 一',$r[0]['slots']['artist_19']['raw_member_text']);
        self::assertSame('2026-12-03 05:20',$r[0]['slots']['artist_24']['raw_schedule_text']);
        self::assertTrue($r[1]['group_credited']);
        self::assertFalse($r[2]['group_credited']);
        foreach ([$r[1],$r[2]] as $row) { self::assertArrayNotHasKey('raw_member_text',$row['slots']['listing']); }
    }

    public function test_bad_or_inconsistent_details_never_produce_clean_results(): void
    {
        $s=new SakuraSchedule();
        foreach (['',$this->row('03','','48:00'),$this->row().$this->row('03','','9:00'),
            str_replace('2026.12.03','2026.12.11',$this->row())] as $rows) {
            try { $s->parse($this->page($rows),'2026-12'); self::fail('unexpected'); }
            catch (\UnexpectedValueException $e) { self::assertNotEmpty($e->getMessage()); }
        }
        self::assertSame(['DETAIL_MISSING'=>1],$s->parse($this->page($this->row('10')),'2026-12')['warnings']);
        $this->expectException(\UnexpectedValueException::class);
        $s->parse($this->page($this->row()),'2027-01');
    }

    public function test_unpopulated_nogi_list_excludes_filter_label(): void
    {
        $html='<html><body><label>テレビ</label><div class="na--nv__y__n"><div data-src="/y/2026.png"></div></div>'
            .'<div class="na--nv__m__n"><div data-src="/m/12.png"></div></div><div class="js-apischedule-list">前月 翌月</div></body></html>';
        $r=(new ScheduleInspection())->inspect('nogi','2026-12',$html);
        self::assertTrue($r['month_signal']);
        self::assertSame(0,$r['signals']['tv']);
        self::assertSame('RENDER_REQUIRED',$r['preview']);
        self::assertContains('NOGI_LIST_NOT_POPULATED',$r['warnings']);
    }

    public function test_sakura_cli_accepts_only_saved_html(): void
    {
        Http::fake();
        $path=sys_get_temp_dir().'/sktv-'.bin2hex(random_bytes(8)).'.html';
        $html=$this->page($this->row());
        file_put_contents($path,$html);
        try {
            $args=['source'=>SakuraSchedule::SOURCE,'month'=>'2026-12'];
            self::assertSame(0,Artisan::call('sktv:official-preview',$args+['--html'=>$path,'--json'=>true]));
            $result=json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
            self::assertFalse($result['saved']);
            self::assertSame(1,(new ScheduleInspection())->inspect('sakura','2026-12',$html)['preview']);
            self::assertSame(2,Artisan::call('sktv:official-preview',$args+['--live'=>true,'--terms-reviewed'=>true]));
            Http::assertNothingSent();
        } finally { unlink($path); }
    }
}
