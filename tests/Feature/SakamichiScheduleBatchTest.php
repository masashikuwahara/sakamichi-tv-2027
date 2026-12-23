<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\{ReviewAction,SourceDefinition};
use App\Services\Media\{ScheduleImportService,HinataSchedule};
use Illuminate\Support\Facades\{DB,Http};
use Database\Seeders\SakamichiMasterSeeder;
use Tests\TestCase;

final class SakamichiScheduleBatchTest extends TestCase
{
    private const CODE=HinataSchedule::SOURCE;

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
            (new SakamichiMasterSeeder())->run();
            $s=SourceDefinition::where("code",self::CODE)->sole();
            $test(new ScheduleImportService(),$s);
            self::assertFalse($s->refresh()->enabled);
            Http::assertNothingSent();
        } finally { DB::rollBack(); }
        self::assertSame(0,DB::transactionLevel());
    }

    private function page(string $name='A',string $extra=''): string
    {
        return '<html><body>2027年1月<div>1金</div><a href="/s/official/media/detail/912345678?ima=01">'
            .'テレビ 24:30～ 架空局「'.$name.'」</a>'.$extra.'</body></html>';
    }


    private function withFiles(callable $test): void
    {
        $dir=sys_get_temp_dir().'/sktv-'.bin2hex(random_bytes(8));
        mkdir($dir);
        $time='00:30';
        $title='架空番組';
        $names='架空一';
        $html='<div class="js-apischedule-list"><div class="sc--day"><p class="sc--day__d">01</p><p class="sc--day__w">Fri</p>'
            .'<div class="m--scone"><a class="m--scone__a" href="/s/n46/media/detail/8912345?wd00=2027&amp;wd01=01&amp;wd02=01&amp;pri1=202701">'
            .'<div class="m--scone__cat tv"><p class="m--scone__cat__name">テレビ</p><p class="m--scone__st">'.$time.'〜</p></div>'
            .'<p class="m--scone__start">'.$time.'〜</p><p class="m--scone__ttl">架空局「'.$title.'」'.$names.'</p></a></div></div></div>';

        try {
            file_put_contents($dir.'/nogi_rendered.txt',$html);
            file_put_contents($dir.'/hinata.html',$this->page());
            file_put_contents($dir.'/sakura.html','<html><body><div class="com-calendindinav"><p class="year">2027</p><p class="month">1</p></div>'
                .'<div id="schedule_area"><ul><li><p class="type">テレビ</p><a class="js-schedule-detail-modal" href="#count_42_03">MORE</a></li></ul></div>'
                .'<div class="module-modal js-schedule-detail count_42_03"><p class="date">2027.01.03&nbsp;&nbsp;25:56～</p>'
                .'<p class="type">テレビ</p><h2 class="title">架空局「テスト」</h2><ul class="members"></ul></div></body></html>');
            $this->isolated(fn()=> $test(['month'=>'2027-01','directory'=>$dir]));
        } finally {
            foreach (glob($dir.'/*') as $path) { unlink($path); }
            rmdir($dir);
        }
    }

    private function counts(): array
    {
        return array_map(fn($t)=>DB::table($t)->count(),['collection_runs','source_records','source_record_versions',
            'appearance_candidates','evidence_items','candidate_evidence_links','appearances','coverage_days','review_actions']);
    }

    private function executeBatch(array $args): array
    {
        $status=\Illuminate\Support\Facades\Artisan::call('sktv:schedule-batch',$args+['--json'=>true]);
        $output=\Illuminate\Support\Facades\Artisan::output();
        self::assertSame(0,$status,$output);
        return json_decode($output,true,flags:JSON_THROW_ON_ERROR);
    }

    public function test_preview_save_and_repeat(): void
    {
        $this->withFiles(function($args) {
            $before=$this->counts();
            self::assertSame([1,1,1],array_column($this->executeBatch($args),'items'));
            self::assertSame($before,$this->counts());
            $args['--save']=true;
            self::assertSame([1,1,1],array_column($this->executeBatch($args),'versions_written'));
            self::assertSame([0,0,0],array_column($this->executeBatch($args),'candidates_upserted'));
            $after=$this->counts();
            self::assertSame([6,3,3,3,3,3,0,0],array_slice(array_map(fn($a,$b)=>$a-$b,$after,$before),0,8));
        });
    }

    public function test_incomplete_files_and_remote_paths_are_rejected(): void
    {
        $this->withFiles(function($args) {
            $before=$this->counts();
            $args['--save']=true;
            $this->artisan('sktv:schedule-batch',['directory'=>'https://example.invalid/']+$args)->assertExitCode(2);
            $file=$args['directory'].'/hinata.html';
            file_put_contents($file,'<html>invalid</html>');
            $this->artisan('sktv:schedule-batch',$args)->expectsOutputToContain('hinata.html')->assertExitCode(1);
            unlink($file);
            $this->artisan('sktv:schedule-batch',$args)->expectsOutputToContain('LOCAL_FILE_REQUIRED')->assertExitCode(1);
            self::assertSame($before,$this->counts());
        });
    }

    public function test_third_source_failure_rolls_back_and_releases_locks(): void
    {
        $this->withFiles(function($args) {
            $before=$this->counts();
            $args['--save']=true;
            $model=\App\Models\AppearanceCandidate::class;
            $original=$model::getEventDispatcher();
            $model::setEventDispatcher(clone $original);
            $calls=0;
            try {
                $model::creating(function() use (&$calls) {
                    if (++$calls===3) { throw new \RuntimeException('THIRD_FAILED'); }
                });
                $this->artisan('sktv:schedule-batch',$args)->expectsOutputToContain('THIRD_FAILED')->assertExitCode(1);
            } finally { $model::setEventDispatcher($original); }
            self::assertSame(3,$calls);
            self::assertSame($before,$this->counts());
            self::assertSame([1,1,1],array_column($this->executeBatch($args),'versions_written'));
        });
    }
}
