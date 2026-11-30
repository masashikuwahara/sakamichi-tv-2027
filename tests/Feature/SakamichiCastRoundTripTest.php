<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CollectionRunStatus;
use App\Enums\CoverageStatus;
use App\Enums\SourceType;
use App\Models\CollectionRun;
use App\Models\CoverageDay;
use App\Models\Group;
use App\Models\SourceDefinition;
use App\Support\BroadcastDateTime as Time;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SakamichiCastRoundTripTest extends TestCase
{
    private function inTestTransaction(callable $test): void
    {
        // Fail before writing, even if phpunit.xml or .env.testing was changed.
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', config('database.default'));
        self::assertSame('sakamichi_tv_2027_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC', config('app.timezone'));
        self::assertSame('UTC', date_default_timezone_get());
        self::assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        DB::beginTransaction();
        try { $test(); } finally { DB::rollBack(); }
    }

    public function test_utc_and_microseconds_survive_eloquent_database_round_trip(): void
    {
        $this->inTestTransaction(function (): void {
            $instant = Time::fromJstBroadcast('2026-12-31','25:30:00.123456');
            $group = Group::create(['code'=>'cast_'.bin2hex(random_bytes(8)), 'name'=>'検証専用', 'active_from'=>$instant]);
            $raw = DB::table('groups')->where('id',$group->id)->first();
            self::assertSame('2026-12-31 16:30:00.123456', $raw->active_from);
            $read = Group::findOrFail($group->id);
            self::assertInstanceOf(CarbonImmutable::class, $read->active_from);
            self::assertSame('2026-12-31 16:30:00.123456', Time::formatUtc($read->active_from));
            self::assertSame('2027-01-01 01:30:00.123456', Time::toJst($read->active_from)->format('Y-m-d H:i:s.u'));
            self::assertNull($read->active_to);
            self::assertInstanceOf(CarbonImmutable::class, $read->created_at);
            self::assertInstanceOf(CarbonImmutable::class, $read->updated_at);
        });
    }

    public function test_enum_json_boolean_and_jst_calendar_dates_survive_round_trip(): void
    {
        $this->inTestTransaction(function (): void {
            $payload = ['page'=>1,'nested'=>['番組','深夜'], 'enabled'=>true,'null'=>null];
            $source = SourceDefinition::create(['code'=>'cast_'.bin2hex(random_bytes(8)), 'source_type'=>SourceType::Manual,'settings_json'=>$payload]);
            $run = CollectionRun::create(['source_definition_id'=>$source->id,'period_from'=>'2027-01-01','period_to'=>'2027-01-02','started_at'=>Time::fromJstBroadcast('2027-01-01','00:00'),'status'=>CollectionRunStatus::Running]);
            $coverage = CoverageDay::create(['source_definition_id'=>$source->id,'collection_run_id'=>$run->id,'target_date_jst'=>'2027-01-01','coverage_status'=>CoverageStatus::NotChecked]);
            $raw = DB::table('source_definitions')->where('id',$source->id)->first();
            self::assertSame('manual',$raw->source_type);
            $rawPayload = json_decode($raw->settings_json,true,512,JSON_THROW_ON_ERROR);
            ksort($payload); ksort($rawPayload);
            self::assertSame($payload,$rawPayload);
            $read = SourceDefinition::findOrFail($source->id);
            self::assertSame(SourceType::Manual,$read->source_type);
            $readPayload = $read->settings_json;
            ksort($readPayload);
            self::assertSame($payload,$readPayload);
            self::assertFalse($read->enabled);
            $readRun = CollectionRun::findOrFail($run->id);
            self::assertSame(CollectionRunStatus::Running,$readRun->status);
            self::assertSame('2027-01-01',$readRun->period_from);
            self::assertSame('2027-01-02',$readRun->period_to);
            self::assertSame('2027-01-01',$readRun->toArray()['period_from']);
            self::assertNull($readRun->finished_at);
            self::assertNull($readRun->counts_json);
            self::assertSame('2026-12-31 15:00:00.000000',Time::formatUtc($readRun->started_at));
            $readCoverage = CoverageDay::findOrFail($coverage->id);
            self::assertSame('2027-01-01',$readCoverage->target_date_jst);
            self::assertSame(CoverageStatus::NotChecked,$readCoverage->coverage_status);
            self::assertSame('2027-01-01',DB::table('coverage_days')->where('id',$coverage->id)->value('target_date_jst'));
        });
    }
}
