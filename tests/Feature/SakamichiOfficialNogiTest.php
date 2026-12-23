<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Media\{NogiSchedule,ScheduleInspection};
use Illuminate\Support\Facades\{Artisan,Http};
use Tests\TestCase;

final class SakamichiOfficialNogiTest extends TestCase
{
    private function card(string $day='01',string $time='24:00〜24:30',string $title='架空局「番組」架空一、架空二　※ナレーション：架空三'): string
    {
        $week=(new \DateTimeImmutable('2026-12-'.$day))->format('D');
        return '<div class="sc--day"><p class="sc--day__d">'.$day.'</p><p class="sc--day__w">'.$week.'</p>'
            .'<div class="m--scone"><a class="m--scone__a" href="https://www.nogizaka46.com/s/n46/media/detail/42?ima=1234&amp;pri1=202612&amp;wd00=2026&amp;wd01=12&amp;wd02='.$day.'">'
            .'<div class="m--scone__cat tv"><p class="m--scone__cat__name">テレビ</p><p class="m--scone__st">'.$time.'</p></div>'
            .'<p class="m--scone__start">'.$time.'</p><p class="m--scone__ttl">'.$title.'</p></a></div></div>';
    }

    private function wrap(string $cards): string
    {
        return '<div class="sc--lists js-apischedule-list">'.$cards.'</div>';
    }

    public function test_same_detail_distinct_days_and_visual_duplicates(): void
    {
        $html=$this->wrap($this->card().str_replace('ima=1234','ima=1111',$this->card()).$this->card('08'));
        $r=(new NogiSchedule())->parse($html,'2026-12');
        self::assertCount(2,$r['items']);
        [$a,$b]=$r['items'];
        self::assertNotSame($a['id'],$b['id']);
        self::assertSame($a['url'],$b['url']);
        self::assertSame('2026-12-01 15:00:00.000000',$a['scheduled_utc']);
        self::assertSame('架空一、架空二',$a['slots']['listing']['raw_member_text']);
        self::assertStringContainsString('※ナレーション：架空三',$a['credit_text']);
        self::assertSame(2,(new ScheduleInspection())->inspect('nogi','2026-12',$html)['preview']);
    }

    public function test_generation_and_new_year_are_not_personal_credits(): void
    {
        $html=$this->wrap($this->card('28','25:29〜25:59','架空「特番」6期生').$this->card('31','23:00〜05:00','架空『年越し』'));
        $r=(new NogiSchedule())->parse('<html><body>'.$html.'</body></html>','2026-12');
        foreach ($r['items'] as $item) { self::assertArrayNotHasKey('raw_member_text',$item['slots']['listing']); }
        self::assertSame('6期生',$r['items'][0]['credit_text']);
        self::assertSame('23:00〜05:00',$r['items'][1]['time_text']);
        self::assertSame('2026-12-31 14:00:00.000000',$r['items'][1]['scheduled_utc']);
    }

    public function test_reject_conflicts_foreign_urls_dates_and_truncation(): void
    {
        $h=$this->wrap($this->card());
        foreach ([substr($h,0,-6),str_replace('wd02=01','wd02=02',$h),str_replace('wd00=2026','wd00=2027',$h),
            str_replace('Tue','Mon',$h),str_replace('www.nogizaka46.com','example.invalid',$h),
            str_replace('24:00','48:00',$h),str_replace('テレビ','ラジオ',$h),
            $this->wrap($this->card().$this->card('01','25:00〜25:30'))] as $bad) {
            try { (new NogiSchedule())->parse($bad,'2026-12'); self::fail('Bad listing accepted'); }
            catch (\UnexpectedValueException $e) { self::assertNotEmpty($e->getMessage()); }
        }
    }

    public function test_local_text_takes_priority_without_live_access(): void
    {
        Http::fake();
        $dir=sys_get_temp_dir().'/sktv'.bin2hex(random_bytes(8));
        mkdir($dir);
        $txt=$dir.'/nogi_rendered.txt';
        file_put_contents($txt,"\xEF\xBB\xBF".$this->wrap($this->card()));
        file_put_contents($dir.'/nogi.html','<html><body></body></html>');
        $args=['source'=>NogiSchedule::SOURCE,'month'=>'2026-12'];
        try {
            self::assertSame(0,Artisan::call('sktv:schedule-check',['month'=>'2026-12','directory'=>$dir,'--json'=>true]));
            self::assertSame(1,json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR)['nogi']['preview']);
            self::assertSame(0,Artisan::call('sktv:official-preview',$args+['--html'=>$txt,'--json'=>true]));
            self::assertFalse(json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR)['saved']);
            self::assertSame(2,Artisan::call('sktv:official-preview',$args+['--live'=>true,'--terms-reviewed'=>true]));
            Http::assertNothingSent();
        } finally { unlink($txt); unlink($dir.'/nogi.html'); rmdir($dir); }
    }
}
