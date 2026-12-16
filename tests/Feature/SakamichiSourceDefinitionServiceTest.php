<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SourceType;
use App\Models\CollectionRun;
use App\Models\CoverageDay;
use App\Models\ReviewAction;
use App\Models\SourceDefinition;
use App\Models\SourceRecord;
use App\Services\Media\SourceDefinitionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

final class SakamichiSourceDefinitionServiceTest extends TestCase
{
    private function runInTestDb(callable $fn): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', config('database.default'));
        self::assertSame('sakamichi_tv_2027_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC', config('app.timezone'));
        self::assertSame('UTC', date_default_timezone_get());
        self::assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        self::assertSame(1, (int) DB::selectOne('SELECT @@session.foreign_key_checks AS enabled')->enabled);
        self::assertSame(0, DB::transactionLevel());
        $prior = config('media_sources.profiles');
        config(['media_sources.profiles'=>[]]);
        DB::beginTransaction();
        try { $fn(new SourceDefinitionService()); }
        finally { DB::rollBack(); config(['media_sources.profiles'=>$prior]); }
        self::assertSame(0, DB::transactionLevel());
    }

    private function input(array $overrides = []): array
    {
        return array_replace(['code'=>'test_'.bin2hex(random_bytes(8)), 'source_type'=>'group_official', 'reason'=>'検証登録'], $overrides);
    }

    private function edit(SourceDefinitionService $s, SourceDefinition $source, array $overrides = []): array
    {
        return array_replace(['expected_updated_at'=>$s->version($source),'reason'=>'検証訂正'], $overrides);
    }

    private function profile(string $code): void
    {
        config(['media_sources.profiles'=>[$code=>['source_type'=>'group_official','hosts'=>['schedule.example.org'],
            'collectors'=>['App\\Collectors\\ExampleCollector']]]]);
    }

    private function reject(callable $fn, string $field): void
    {
        try { $fn(); self::fail('Expected validation: '.$field); }
        catch (ValidationException $e) { self::assertArrayHasKey($field, $e->errors()); }
    }

    private function audit(SourceDefinition $source): ReviewAction
    {
        return ReviewAction::query()->where('target_type','source_definitions')->where('target_id',$source->id)->latest('id')->firstOrFail();
    }

    public function test_all_types_create_disabled_and_audited_without_collection(): void
    {
        $this->runInTestDb(function (SourceDefinitionService $s): void {
            $count = SourceDefinition::count(); $audits = ReviewAction::count();
            $history = [CollectionRun::count(),SourceRecord::count(),CoverageDay::count()];
            foreach (SourceType::cases() as $type) {
                $input = $this->input(['source_type'=>$type->value]);
                $source = $s->createSource($input);
                self::assertSame($type, $source->source_type);
                self::assertSame($input['code'], $source->code);
                self::assertFalse($source->enabled);
                self::assertNull($source->base_url); self::assertNull($source->collector_class);
                self::assertNull($source->settings_json); self::assertNull($source->notes);
                $a = $this->audit($source);
                self::assertSame('create',$a->action); self::assertSame('local_admin',$a->actor);
                self::assertNull($a->old_values); self::assertSame($input['code'],$a->new_values['code']);
            }
            self::assertSame($count+8,SourceDefinition::count()); self::assertSame($audits+8,ReviewAction::count());
            self::assertSame($history,[CollectionRun::count(),SourceRecord::count(),CoverageDay::count()]);
        });
    }

    public function test_approved_profile_is_code_and_type_specific_and_never_enables(): void
    {
        $this->runInTestDb(function (SourceDefinitionService $s): void {
            $input = $this->input(['base_url'=>'https://schedule.example.org/schedule',
                'collector_class'=>'App\\Collectors\\ExampleCollector','settings_json'=>['timeout_seconds'=>15,'max_days_per_run'=>7]]);
            $this->reject(fn()=>$s->createSource($input),'base_url');
            $this->profile($input['code']);
            $source = $s->createSource($input);
            self::assertSame($input['base_url'],$source->base_url);
            self::assertSame($input['collector_class'],$source->collector_class);
            self::assertSame(['max_days_per_run'=>7,'timeout_seconds'=>15],$source->settings_json);
            self::assertFalse($source->enabled);
            $audits = ReviewAction::count();
            $this->reject(fn()=>$s->updateSource($source->id,$this->edit($s,$source,['enabled'=>true])),'enabled');
            $this->reject(fn()=>$s->updateSource($source->id,$this->edit($s,$source,['source_type'=>'manual'])),'base_url');
            $this->reject(fn()=>$s->createSource(array_replace($input,['code'=>'test_'.bin2hex(random_bytes(8))])),'base_url');
            self::assertSame($audits,ReviewAction::count());
            self::assertSame($source->getRawOriginal(),$source->fresh()->getRawOriginal());
            // No class exists or is instantiated by the service; the config entry is inert.
            $this->reject(fn()=>$s->updateSource($source->id,$this->edit($s,$source,['collector_class'=>'App\\Collectors\\Other'])),'collector_class');
            $noop = $s->updateSource($source->id,$this->edit($s,$source,['settings_json'=>['timeout_seconds'=>15,'max_days_per_run'=>7]]));
            self::assertSame($s->version($source),$s->version($noop));
            self::assertSame($audits,ReviewAction::count());
            $changed = $s->updateSource($source->id,$this->edit($s,$source,['base_url'=>'https://schedule.example.org/new','settings_json'=>['timeout_seconds'=>20]]));
            self::assertSame('https://schedule.example.org/new',$changed->base_url);
            self::assertSame(['timeout_seconds'=>20],$changed->settings_json);
            self::assertSame($audits+1,ReviewAction::count());
            self::assertSame($input['base_url'],$this->audit($changed)->old_values['base_url']);
        });
    }

    public function test_duplicate_and_invalid_inputs_are_rejected_without_writes(): void
    {
        $this->runInTestDb(function (SourceDefinitionService $s): void {
            $input = $this->input(); $source = $s->createSource($input);
            $count = SourceDefinition::count(); $audits = ReviewAction::count();
            $this->reject(fn()=>$s->createSource($input),'code');
            foreach ([['code','A B'],['code',str_repeat('a',65)],['source_type','invalid'],
                ['enabled',true],['enabled','yes'],['base_url','https://localhost'],['collector_class','App\\Unknown'],
                ['settings_json',['token'=>'secret']],['settings_json',['timeout_seconds'=>0]],
                ['settings_json','{}'],['notes',str_repeat('備',10001)],['reason','　'],
                ['id',1],['updated_at','2027-01-01'],['actor','other'],['expected_updated_at','fake']] as [$field,$value]) {
                $this->reject(fn()=>$s->createSource($this->input([$field=>$value])),$field);
            }
            $this->reject(fn()=>$s->updateSource($source->id,$this->edit($s,$source,['code'=>'new_code'])),'code');
            $this->reject(fn()=>$s->updateSource($source->id,$this->edit($s,$source,['expected_updated_at'=>'bad'])),'expected_updated_at');
            self::assertSame($count,SourceDefinition::count()); self::assertSame($audits,ReviewAction::count());
            self::assertSame($source->getRawOriginal(),$source->fresh()->getRawOriginal());
        });
    }

    public function test_update_version_noop_and_legacy_configuration_preservation(): void
    {
        $this->runInTestDb(function (SourceDefinitionService $s): void {
            // Simulates a pre-existing definition, not an actual source configuration.
            $source = SourceDefinition::create(['code'=>$this->input()['code'],'source_type'=>'group_official',
                'base_url'=>'https://legacy.example.org/?token=legacy','collector_class'=>'App\\OldCollector',
                'settings_json'=>['legacy_token'=>'legacy'],'enabled'=>true]);
            DB::table('source_definitions')->where('id',$source->id)->update(['updated_at'=>'2099-01-01 00:00:00.123456']);
            $source->refresh(); $audits = ReviewAction::count();
            $this->reject(fn()=>$s->updateSource($source->id,$this->edit($s,$source,['notes'=>'訂正'])),'enabled');
            $edit = $this->edit($s,$source,['notes'=>'　訂正　','enabled'=>false]);
            $updated = $s->updateSource($source->id,$edit);
            self::assertSame('2099-01-01 00:00:00.123457',$s->version($updated));
            self::assertSame('訂正',$updated->notes); self::assertFalse($updated->enabled);
            foreach (['base_url','collector_class','settings_json'] as $field) { self::assertSame($source->{$field},$updated->{$field}); }
            $a = $this->audit($updated);
            self::assertSame('update',$a->action);
            self::assertSame(hash('sha256',$source->base_url),$a->old_values['base_url']['redacted_sha256']);
            self::assertArrayHasKey('redacted_sha256',$a->new_values['settings_json']);
            $noop = $s->updateSource($updated->id,$this->edit($s,$updated,['notes'=>'訂正']));
            self::assertSame($s->version($updated),$s->version($noop));
            try { $s->updateSource($updated->id,$edit); self::fail('Expected conflict'); }
            catch (ConflictHttpException $e) { self::assertSame(409,$e->getStatusCode()); }
            self::assertSame($audits+1,ReviewAction::count());
            $cleared = $s->updateSource($updated->id,$this->edit($s,$updated,['base_url'=>null,'collector_class'=>null,'settings_json'=>null]));
            self::assertNull($cleared->base_url); self::assertNull($cleared->collector_class); self::assertNull($cleared->settings_json);
        });
    }

    public function test_referenced_sources_protect_configuration_but_allow_notes_and_disable(): void
    {
        $this->runInTestDb(function (SourceDefinitionService $s): void {
            foreach (['run','record','coverage'] as $kind) {
                $source = $s->createSource($this->input());
                $row = match ($kind) {
                    'run'=>CollectionRun::create(['source_definition_id'=>$source->id,'period_from'=>'2027-01-01','period_to'=>'2027-01-01',
                        'started_at'=>'2027-01-01 00:00:00','status'=>'queued']),
                    'record'=>SourceRecord::create(['source_definition_id'=>$source->id,'item_key'=>hash('sha256',random_bytes(16)),
                        'first_seen_at'=>'2027-01-01 00:00:00','last_seen_at'=>'2027-01-01 00:00:00']),
                    'coverage'=>CoverageDay::create(['source_definition_id'=>$source->id,'target_date_jst'=>'2027-01-01','coverage_status'=>'not_checked']),
                };
                $before = $row->fresh()->getRawOriginal(); $audits = ReviewAction::count();
                $this->reject(fn()=>$s->updateSource($source->id,$this->edit($s,$source,['source_type'=>'manual'])),'source_type');
                $this->reject(fn()=>$s->updateSource($source->id,$this->edit($s,$source,['settings_json'=>['timeout_seconds'=>15]])),'settings_json');
                self::assertSame($audits,ReviewAction::count());
                $updated = $s->updateSource($source->id,$this->edit($s,$source,['notes'=>'利用制限メモ','enabled'=>false]));
                self::assertSame('利用制限メモ',$updated->notes);
                self::assertSame($before,$row->fresh()->getRawOriginal()); self::assertSame($audits+1,ReviewAction::count());
            }
        });
    }

    public function test_audit_failure_rolls_back_create_and_update(): void
    {
        $this->runInTestDb(function (SourceDefinitionService $s): void {
            $source = $s->createSource($this->input()); $count = SourceDefinition::count(); $audits = ReviewAction::count();
            $dispatcher = ReviewAction::getEventDispatcher();
            ReviewAction::setEventDispatcher(clone $dispatcher);
            ReviewAction::creating(function (ReviewAction $a): void {
                if ($a->target_type === 'source_definitions') { throw new RuntimeException('injected source audit failure'); }
            });
            try {
                foreach ([fn()=>$s->createSource($this->input()),fn()=>$s->updateSource($source->id,$this->edit($s,$source,['notes'=>'失敗検証']))] as $op) {
                    try { $op(); self::fail('Expected audit failure'); }
                    catch (RuntimeException $e) { self::assertSame('injected source audit failure',$e->getMessage()); }
                    self::assertSame($count,SourceDefinition::count()); self::assertSame($audits,ReviewAction::count());
                    self::assertSame($source->getRawOriginal(),$source->fresh()->getRawOriginal());
                }
            } finally { ReviewAction::setEventDispatcher($dispatcher); }
        });
    }
}
