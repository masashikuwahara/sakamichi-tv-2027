<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\{SourceDefinition};
use App\Services\Media\{OfflineCollectionService,RecoveryPreview};
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

final class SakamichiRecoveryPreviewTest extends TestCase
{
    private const DAY='2027-01-01';

    private function isolated(callable $test): void
    {
        $this->withoutVite();
        config(["session.driver"=>"array","cache.default"=>"array"]);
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
            $this->travelTo(new \DateTimeImmutable("2027-01-06 15:00:00 UTC"));
            $s=SourceDefinition::create(['code'=>'fixture_'.bin2hex(random_bytes(6)),'source_type'=>'other']);
            $test(new OfflineCollectionService(),$s);
            self::assertFalse($s->refresh()->enabled);
            Http::assertNothingSent();
        } finally { $this->travelBack(); DB::rollBack(); }
        self::assertSame(0,DB::transactionLevel());
    }

    private const URL='http://localhost/collectors/preview';
    private const CLI='sktv:recovery-preview';

    private function input($s): array
    {
        return ['source'=>$s->code,'from'=>self::DAY,'to'=>'2027-01-10','limit'=>'4','states'=>['not_checked','failed']];
    }

    public function test_web_and_console_agree_and_do_not_write(): void
    {
        $this->isolated(function($service,$s) {
            $s->update(['settings_json'=>['max_days_per_run'=>2]]);
            foreach (['complete','failed','unavailable','partial'] as $k=>$state) {
                $service->replay($s->code,'2027-01-0'.($k+1),$state);
            }
            $d=$this->input($s);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $web=$this->get(self::URL.'?'.http_build_query($d))->assertOk()->assertSee('対象 2 日')
                ->assertSee('次の期間を確認')->assertSee('2027-01-03')->assertDontSee('method="post"',false)->viewData('plan');
            self::assertSame(['2027-01-02'=>'failed','2027-01-05'=>'not_checked'],$web['days']);
            self::assertSame('2027-01-06',$web['resume_from']);
            self::assertSame(['2027-01-03'],$web['unavailable']);
            $this->withoutMockingConsoleOutput();
            $status=Artisan::call(self::CLI,['source'=>$s->code,'from'=>self::DAY,'to'=>$d['to'],
                '--state'=>$d['states'],'--limit'=>'4','--json'=>true]);
            self::assertSame(0,$status);
            self::assertSame($web,json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR));
            $writes=array_filter(DB::getQueryLog(),fn($q)=>preg_match('/^\s*(insert|update|delete|replace|alter|drop|truncate)\b/i',$q['query']));
            DB::disableQueryLog();
            self::assertSame([],$writes);
        });
    }

    public function test_sc08_link_and_no_execution_route(): void
    {
        $this->isolated(function($service,$s) {
            $this->get('http://localhost/collectors?source='.$s->id.'&month=2027-01')->assertOk()
                ->assertSee('補完対象日を確認')->assertSee('to=2027-01-31');
            $this->get(self::URL.'?source='.$s->code)->assertOk()->assertSee('対象状態')->assertViewHas('plan',null);
            $this->post(self::URL)->assertStatus(405);
            $this->post('http://localhost/collectors/run')->assertNotFound();
            $this->get('http://example.invalid/collectors/preview')->assertForbidden();
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.1'])->get(self::URL)->assertForbidden();
        });
    }

    public function test_invalid_or_unbounded_requests_are_rejected(): void
    {
        $this->isolated(function($service,$s) {
            foreach (['limit'=>'32','source'=>'<script>','to'=>'2026-12-31','from'=>'2027-02-29',
                'states'=>['unavailable'],'preview_run'=>'1'] as $key=>$value) {
                $this->get(self::URL.'?'.http_build_query([$key=>$value]+$this->input($s)))->assertStatus(422);
            }
            $this->get(self::URL.'?preview=1')->assertStatus(422);
            $this->artisan(self::CLI,['source'=>$s->code,'from'=>self::DAY,'to'=>self::DAY])->assertExitCode(2);
            self::assertSame(0,$s->collectionRuns()->count());
        });
    }

    public function test_future_exclusion_and_explicit_rescan(): void
    {
        $this->isolated(function($service,$s) {
            $service->replay($s->code,self::DAY,'complete');
            $d=$this->input($s);
            $preview=new RecoveryPreview();
            self::assertSame([],$preview->inspect(['from'=>'2027-01-08']+$d)['days']);
            self::assertSame([self::DAY=>'complete_no_items'],$preview->inspect(['states'=>['complete_no_items']]+$d)['days']);
            $this->artisan(self::CLI,['source'=>$s->code,'from'=>'2027-01-07','to'=>'2027-01-10',
                '--state'=>['not_checked'],'--limit'=>'2'])->expectsOutput('2027-01-07  未調査')->assertExitCode(0);
        });
    }
}
