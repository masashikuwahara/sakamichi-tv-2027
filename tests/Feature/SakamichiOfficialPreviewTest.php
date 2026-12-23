<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\{ReviewAction,SourceDefinition};
use App\Services\Media\{OfflineCollectionService,SourceVersioningService};
use Illuminate\Support\Facades\{DB,Http};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;
use App\Services\Media\{HinataSchedule,SchedulePreviewClient};

final class SakamichiOfficialPreviewTest extends TestCase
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

    private function page(string $body): string
    {
        return '<!doctype html><html><body><div>2027年</div><div>1月</div><div><b>1</b><span>金</span></div>'
            .$body.'</body></html>';
    }

    private function tv(string $time='24:15',string $name='架空テレビ「番組A」',string $query='1234'): string
    {
        return '<a href="/s/official/media/detail/123?ima='.$query.'"><span>テレビ</span><time>'.$time.(str_contains($time,'～')?'':'～').'</time><b>'.$name.'</b></a>';
    }

    public function test_midnight_repeat_and_recurring_programme(): void
    {
        $body=$this->tv().$this->tv(query:'9988').'<a href="/other">ラジオ 8:00～ 番組B</a>'
            .'<div>8金</div>'.$this->tv('9:30～14:00');
        $r=(new HinataSchedule())->parse($this->page($body),'2027-01');
        self::assertCount(2,$r['items']);
        self::assertSame([],$r['warnings']);
        [$a,$b]=$r['items'];
        self::assertSame('2027-01-01 15:15:00.000000',$a['scheduled_utc']);
        self::assertSame('2027-01-08 00:30:00.000000',$b['scheduled_utc']);
        self::assertSame('2027-01-01 24:15',$a['slots']['listing']['raw_schedule_text']);
        self::assertNotSame($a['id'],$b['id']);
        self::assertSame($a['url'],$b['url']);
        self::assertSame('架空テレビ「番組A」',$b['slots']['listing']['raw_program_text']);
    }

    public function test_sunday_is_a_weekday_marker_and_not_a_date_suffix(): void
    {
        $r=(new HinataSchedule())->parse($this->page('<div>3日</div>'.$this->tv().'<div>10日</div>'.$this->tv()),'2027-01');
        self::assertSame(['2027-01-03','2027-01-10'],array_column($r['items'],'listing_day'));
        self::assertSame([],$r['warnings']);
    }

    public function test_structure_loss_or_conflict_never_returns_empty_success(): void
    {
        foreach (['',$this->page('ログイン'),$this->page($this->tv('48:10')),
            $this->page($this->tv().$this->tv('25:12')),str_replace('金','月',$this->page($this->tv())),
            str_replace('2027年','2026年',$this->page($this->tv())),substr($this->page($this->tv()),0,-7),
            str_replace('href="/','href="https://example.invalid/',$this->page($this->tv()))] as $html) {
            try { (new HinataSchedule())->parse($html,'2027-01'); self::fail('Unexpected parse'); }
            catch (\UnexpectedValueException $e) { self::assertNotEmpty($e->getMessage()); }
        }
        $r=(new HinataSchedule())->parse($this->page($this->tv().'<a href="/unknown">テレビ 9:00～ 不明</a>'),'2027-01');
        self::assertSame(['UNRESOLVED_TV'=>1],$r['warnings']);
    }

    public function test_transport_failures_and_robots_stop(): void
    {
        $c=new SchedulePreviewClient();
        $c->checkRobots("User-agent: ExampleBot\nDisallow: /\nUser-agent: *\nAllow: /");
        foreach (['', '<html>',"User-agent: *\nDisallow: /s/", "User-agent: SKTVSchedulePreview\nCrawl-delay: 10"] as $body) {
            try { $c->checkRobots($body); self::fail('Unsafe robots'); }
            catch (\RuntimeException $e) { self::assertStringStartsWith('ROBOTS_',$e->getMessage()); }
        }
        foreach ([0,302,403,429,500] as $status) {
            try { $c->validate(false,$status,'text/html','a','text/html'); self::fail('Unsafe response'); }
            catch (\RuntimeException $e) { self::assertSame('HTTP_'.$status,$e->getMessage()); }
        }
        self::assertSame('abc',$c->validate(true,200,'text/html; charset=utf-8','abc','text/html'));
        $this->expectException(\RuntimeException::class);
        $c->validate(true,200,'application/json','{}','text/html');
    }

    public function test_command_local_file_and_no_implicit_live(): void
    {
        Http::preventStrayRequests();
        $path=sys_get_temp_dir().'/sktv-'.bin2hex(random_bytes(8)).'.html';
        file_put_contents($path,$this->page($this->tv()));
        $args=['source'=>HinataSchedule::SOURCE,'month'=>'2027-01'];
        try {
            $this->artisan('sktv:official-preview',$args+['--html'=>$path])->expectsOutputToContain('テレビ掲載 1 件')->assertExitCode(0);
            foreach ([[],['--live'=>true],['--live'=>true,'--terms-reviewed'=>true],['--html'=>$path,'--live'=>true],
                ['source'=>'aoba_official_schedule','--html'=>$path]] as $options) {
                $this->artisan('sktv:official-preview',$options+$args)->assertExitCode(2);
            }
            $this->artisan('sktv:official-preview',$args+['--html'=>'https://example.invalid/a.html'])->assertExitCode(1);
        } finally { unlink($path); }
    }

    public function test_extracted_slots_through_existing_fixture_replay(): void
    {
        $this->isolated(function($service,$source) {
            foreach (['24:15','24:15','25:10','24:15'] as $i=>$time) {
                $entry=(new HinataSchedule())->parse($this->page($this->tv($time)),'2027-01')['items'][0];
                // Preserve the existing offline guard. Only synthetic URLs are accepted by replay.
                $item=['url'=>'https://example.invalid/test']+array_intersect_key($entry,array_flip(['id','text','slots']));
                $r=$service->replay($source->code,self::DAY,'partial',[$item]);
                self::assertSame([1,0,1,1][$i],$r['versions_written']);
            }
            $record=$source->sourceRecords()->sole();
            self::assertSame(3,$record->versions()->count());
            $candidate=$record->appearanceCandidates()->sole();
            self::assertNull($candidate->appearance_id);
            self::assertNull($candidate->member_id);
            self::assertNotNull($candidate->requires_recheck_at);
            self::assertSame('2027-01-01 24:15',$candidate->raw_schedule_text);
        });
    }
}
