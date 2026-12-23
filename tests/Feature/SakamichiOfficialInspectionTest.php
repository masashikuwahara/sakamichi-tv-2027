<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Media\ScheduleInspection;
use Tests\TestCase;
use Illuminate\Support\Facades\{Artisan,Http,DB};

final class SakamichiOfficialInspectionTest extends TestCase
{
    private const PAGE='<html><body><h1>2026年 12月</h1><script>テレビ 10:00</script><div hidden>テレビ 22:00</div><article><span>テレビ</span><p>25:00～ 架空テスト秘密</p><a href="/s/n46/media/detail/15?secret=123">MORE</a></article></body></html>';

    public function test_inspection_emits_only_structure_and_ignores_scripts(): void
    {
        $s=new ScheduleInspection();
        $r=$s->inspect('nogi','2026-12',self::PAGE);
        self::assertSame(['tv'=>1,'times'=>1,'links'=>1,'more'=>1],$r['signals']);
        self::assertTrue($r['month_signal']);
        self::assertSame('UNIMPLEMENTED',$r['preview']);
        self::assertArrayHasKey('body>article>span',$r['tv_paths']);
        self::assertStringNotContainsString('secret',json_encode($r));
        self::assertStringNotContainsString('架空',json_encode($r,JSON_UNESCAPED_UNICODE));
        self::assertContains('MONTH_UNVERIFIED',$s->inspect('sakura','2026-11',self::PAGE)['warnings']);
    }

    public function test_batch_skips_absent_files_and_reports_failures_without_network_or_queries(): void
    {
        $dir=sys_get_temp_dir().'/sktv'.bin2hex(random_bytes(9));
        mkdir($dir);
        Http::fake();
        $queries=[];
        DB::listen(function($query) use (&$queries) { $queries[]=$query->sql; });
        $args=['directory'=>$dir,'month'=>'2026-12','--json'=>true];
        try {
            self::assertSame(2,Artisan::call('sktv:schedule-check',$args));
            file_put_contents($dir.'/sakura.html',self::PAGE);
            self::assertSame(0,Artisan::call('sktv:schedule-check',$args));
            self::assertSame(['sakura'],array_keys(json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR)));
            file_put_contents($dir.'/nogi.html','<html>partial');
            self::assertSame(1,Artisan::call('sktv:schedule-check',$args));
            $r=json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
            self::assertSame('HTML_READ_OR_PARSE_FAILED',$r['nogi']['error']);
            self::assertSame(1,$r['sakura']['signals']['tv']);
            self::assertSame([],$queries);
            Http::assertNothingSent();
        } finally {
            foreach (glob($dir.'/*.html') as $file) { unlink($file); }
            rmdir($dir);
        }
    }

    public function test_bad_inputs_and_empty_pages_never_pass_as_zero(): void
    {
        $r=(new ScheduleInspection())->inspect('hinata','2026-12','<html><body>2026年12月</body></html>');
        self::assertContains('TV_OR_TIME_UNVERIFIED',$r['warnings']);
        self::assertSame('UNVERIFIED',$r['preview']);
        foreach (['https://example.invalid','php://input','\\\\server\\share'] as $dir) {
            self::assertSame(2,Artisan::call('sktv:schedule-check',['month'=>'2026-12','directory'=>$dir]));
        }
        $this->expectException(\InvalidArgumentException::class);
        (new ScheduleInspection())->inspect('other','2026-12',self::PAGE);
    }
}
