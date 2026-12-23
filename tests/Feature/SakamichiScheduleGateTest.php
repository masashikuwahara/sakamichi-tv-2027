<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Media\{HinataSchedule,SakuraSchedule,NogiSchedule,SchedulePreviewClient};
use Tests\TestCase;

final class SakamichiScheduleGateTest extends TestCase
{
    private const S='https://sakurazaka46.com/s/s46/media/list';
    private const H='https://www.hinatazaka46.com/s/official/media/list';

    private function simulate(callable $run): void
    {
        self::assertTrue(app()->environment('testing'));
        $client=new class extends SchedulePreviewClient {
            public array $calls=[];
            public string $rules="User-agent: *\nAllow: /";
            public string $html='';
            protected function request(string $url,string $type): string
            {
                $this->calls[]=$url;
                return $type==='text/plain'?$this->rules:$this->html;
            }
        };
        $folder=sys_get_temp_dir().'/gate-'.bin2hex(random_bytes(8));
        mkdir($folder.'/app',0700,true);
        $old=storage_path();
        app()->useStoragePath($folder);
        app()->instance(SchedulePreviewClient::class,$client);
        app()['env']='local';
        try { $run($client); }
        finally {
            app()['env']='testing';
            app()->useStoragePath($old);
            foreach (glob($folder.'/app/*.lock') as $file) { unlink($file); }
            rmdir($folder.'/app');
            rmdir($folder);
        }
    }

    private function profile(string $url): array
    {
        return ['source_type'=>'group_official','hosts'=>[parse_url($url,PHP_URL_HOST)],
            'preview_url'=>$url,'preview_until'=>time()+300,'preview_interval'=>43200];
    }

    private function attempt(string $code,string $month='2026-12'): array
    {
        return ['source'=>$code,'month'=>$month,'--live'=>true,'--terms-reviewed'=>true];
    }

    public function test_no_network_for_missing_expired_or_inconsistent_approval(): void
    {
        $this->simulate(function($client) {
            foreach ([NogiSchedule::SOURCE,'aoba_official_schedule'] as $code) {
                $this->artisan('sktv:official-preview',$this->attempt($code))->assertExitCode(2);
            }
            foreach ([SakuraSchedule::SOURCE,HinataSchedule::SOURCE] as $code) {
                $this->artisan('sktv:official-preview',$this->attempt($code))->expectsOutputToContain('PREVIEW_NOT_APPROVED')->assertExitCode(1);
            }
            foreach ([['preview_until'=>time()-1],['preview_interval'=>60],['hosts'=>['example.invalid']],['preview_url'=>self::H]] as $bad) {
                config(['media_sources.profiles.'.SakuraSchedule::SOURCE=>$bad+$this->profile(self::S)]);
                $this->artisan('sktv:official-preview',$this->attempt(SakuraSchedule::SOURCE))->assertExitCode(1);
            }
            self::assertSame([],$client->calls);
        });
    }

    public function test_robots_denial_stops_and_rate_limit_applies_to_failure(): void
    {
        $this->simulate(function($client) {
            config(['media_sources.profiles.'.HinataSchedule::SOURCE=>$this->profile(self::H)]);
            $client->rules="User-agent: SKTVSchedulePreview\nDisallow: /";
            foreach (['ROBOTS_RESTRICTED','WAIT_FOR_INTERVAL'] as $error) {
                $this->artisan('sktv:official-preview',$this->attempt(HinataSchedule::SOURCE))->expectsOutputToContain($error)->assertExitCode(1);
            }
            self::assertSame(['https://www.hinatazaka46.com/robots.txt'],$client->calls);
        });
    }

    public function test_two_independent_hosts_parse_fixed_monthly_urls(): void
    {
        $this->simulate(function($client) {
            config(['media_sources.profiles'=>[SakuraSchedule::SOURCE=>$this->profile(self::S),HinataSchedule::SOURCE=>$this->profile(self::H)]]);
            $client->html='<html><body><div class="com-calendindinav"><p class="year">2026</p><p class="month">12</p></div>'
                .'<div id="schedule_area"><ul><li><p class="type">テレビ</p><a class="js-schedule-detail-modal" href="#count_42_03">MORE</a></li></ul></div>'
                .'<div class="module-modal js-schedule-detail count_42_03"><p class="date">2026.12.03&nbsp;&nbsp;25:56～</p>'
                .'<p class="type">テレビ</p><h2 class="title">架空局「テスト」</h2><ul class="members"></ul></div></body></html>';
            $this->artisan('sktv:official-preview',$this->attempt(SakuraSchedule::SOURCE))->expectsOutputToContain('テレビ掲載 1 件')->assertExitCode(0);
            $client->html='<!doctype html><html><body><div>2027年</div><div>1月</div><div><b>1</b><span>金</span></div>'
                .'<a href="/s/official/media/detail/123?ima=1234"><span>テレビ</span><time>24:15～</time><b>架空テレビ「番組A」</b></a></body></html>';
            $this->artisan('sktv:official-preview',$this->attempt(HinataSchedule::SOURCE,'2027-01'))->expectsOutputToContain('テレビ掲載 1 件')->assertExitCode(0);
            self::assertSame(['https://sakurazaka46.com/robots.txt',self::S.'?ima=0000&dy=202612',
                'https://www.hinatazaka46.com/robots.txt',HinataSchedule::url('2027-01')],$client->calls);
        });
    }
}
