<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Casts\JstCalendarDate;
use App\Enums\AppearanceType;
use App\Enums\LifecycleStatus;
use App\Models\Appearance;
use App\Models\BaseModel;
use App\Models\CollectionRun;
use App\Models\CoverageDay;
use App\Models\Group;
use App\Models\SourceDefinition;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Tests\TestCase;

final class SakamichiModelDefinitionTest extends TestCase
{
    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(__DIR__.'/../Fixtures/'.$name), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_all_models_match_the_frozen_schema_metadata(): void
    {
        $schema = $this->fixture('sakamichi_model_schema_v04.json');
        $classes = $this->fixture('sakamichi_model_class_map.json');
        $enumMap = [];
        foreach ($this->fixture('sakamichi_enum_manifest.json') as $entry) {
            $enumMap[$entry['table']][$entry['column']] = 'App\\Enums\\'.$entry['enum'];
        }
        $this->assertCount(30, $schema);
        $this->assertSame(array_keys($schema), array_keys($classes));
        $this->assertCount(30, array_unique($classes));
        $this->assertSame(298, array_sum(array_map(fn ($table) => count($table['cols']), $schema)));
        foreach ($schema as $table => $definition) {
            $class = 'App\\Models\\'.$classes[$table];
            $model = new $class();
            $this->assertInstanceOf(BaseModel::class, $model);
            $this->assertSame($table, $model->getTable());
            $this->assertSame('id', $model->getKeyName());
            $this->assertSame('int', $model->getKeyType());
            $this->assertTrue($model->getIncrementing());
            $this->assertTrue($model->usesTimestamps());
            $this->assertSame('created_at', $model->getCreatedAtColumn());
            $this->assertSame('Y-m-d H:i:s.u', $model->getDateFormat());
            $columns = array_column($definition['cols'], 0);
            $this->assertSame(in_array('updated_at', $columns, true) ? 'updated_at' : null, $model->getUpdatedAtColumn());
            $fillable = array_values(array_diff($columns, ['id','created_at','updated_at','lock_version','review_revision']));
            $this->assertSame($fillable, $model->getFillable(), $table);
            $defaults = [];
            $expectedCasts = [];
            foreach ($definition['cols'] as [$col, $type, $nullable, $default]) {
                if ($default !== null) {
                    $defaults[$col] = ctype_digit((string) $default) ? (int) $default : substr($default, 1, -1);
                }
                $cast = match (true) {
                    str_starts_with($type, 'ENUM(') => $enumMap[$table][$col],
                    $type === 'DATETIME(6)' => 'immutable_datetime',
                    $type === 'DATE' => JstCalendarDate::class,
                    $type === 'JSON' => 'array',
                    $type === 'TINYINT UNSIGNED' => 'boolean',
                    in_array($type, ['BIGINT UNSIGNED','INT UNSIGNED','SMALLINT UNSIGNED'], true) => $col === 'id' ? 'int' : 'integer',
                    default => null,
                };
                if ($cast !== null) { $expectedCasts[$col] = $cast; }
            }
            $this->assertSame($defaults, $model->getAttributes(), $table.' defaults');
            $actualCasts = $model->getCasts();
            ksort($expectedCasts); ksort($actualCasts);
            $this->assertSame($expectedCasts, $actualCasts, $table.' casts');
        }
    }

    public function test_enum_json_and_microsecond_casts_in_memory(): void
    {
        $appearance = new Appearance(['appearance_type' => AppearanceType::Guest]);
        $this->assertSame(AppearanceType::Guest, $appearance->appearance_type);
        $this->assertSame('guest', $appearance->getAttributes()['appearance_type']);
        $this->assertSame(LifecycleStatus::Active, $appearance->lifecycle_status);
        $this->assertSame(1, $appearance->lock_version);
        $source = new SourceDefinition(['settings_json' => ['page' => 1]]);
        $this->assertFalse($source->enabled);
        $this->assertSame(['page' => 1], $source->settings_json);
        $this->assertNull((new SourceDefinition())->settings_json);
        $group = new Group(['active_from' => CarbonImmutable::parse('2026-12-31 15:00:00.123456', 'UTC')]);
        $this->assertInstanceOf(CarbonImmutable::class, $group->active_from);
        $this->assertSame('2026-12-31 15:00:00.123456', $group->getAttributes()['active_from']);
        $this->assertSame('123456', $group->active_from->format('u'));
    }

    public function test_calendar_dates_are_preserved_without_timezone_conversion(): void
    {
        $run = new CollectionRun(['period_from' => '2027-01-01','period_to' => '2027-01-02']);
        $this->assertSame('2027-01-01', $run->period_from);
        $this->assertSame('2027-01-02', $run->getAttributes()['period_to']);
        $this->assertSame('2027-01-01', $run->toArray()['period_from']);
        $coverage = new CoverageDay();
        $coverage->setRawAttributes(['target_date_jst' => '2027-01-01']);
        $this->assertSame('2027-01-01', $coverage->target_date_jst);
    }

    public function test_calendar_dates_reject_invalid_input(): void
    {
        foreach (['2027-02-29','2027-01-01 00:00:00','0000-01-01','2027-1-1',123] as $invalid) {
            try {
                $coverage = new CoverageDay();
                $coverage->target_date_jst = $invalid;
                $this->fail('Invalid calendar date was accepted.');
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('target_date_jst', $e->getMessage());
            }
        }
    }
}
