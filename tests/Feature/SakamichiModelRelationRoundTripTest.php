<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Appearance;
use App\Models\Group;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\SakamichiRelationGraph;
use Tests\TestCase;

final class SakamichiModelRelationRoundTripTest extends TestCase
{
    private function inTestTransaction(callable $test): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', config('database.default'));
        self::assertSame('sakamichi_tv_2027_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC', config('app.timezone'));
        self::assertSame('UTC', date_default_timezone_get());
        self::assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        self::assertSame(1, (int) DB::selectOne('SELECT @@session.foreign_key_checks AS enabled')->enabled);
        self::assertSame(1, (int) DB::selectOne('SELECT @@session.check_constraint_checks AS enabled')->enabled);
        self::assertSame(0, DB::transactionLevel());
        DB::beginTransaction();
        try { $test(); } finally { DB::rollBack(); }
        self::assertSame(0, DB::transactionLevel());
    }

    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(base_path('tests/Fixtures/'.$name)), true, 512, JSON_THROW_ON_ERROR);
    }

    private function normalize(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s.u P');
        }
        if ($value instanceof \BackedEnum) {
            return [$value::class, $value->value];
        }
        return $value;
    }

    public function test_all_thirty_models_insert_and_reload_with_casts_and_timestamps(): void
    {
        $graph = new SakamichiRelationGraph();
        $this->inTestTransaction(function () use ($graph): void {
            $keys = $graph->build();
            $classes = $this->fixture('sakamichi_model_class_map.json');
            self::assertCount(30, $classes);
            self::assertEqualsCanonicalizing(array_keys($classes), array_keys($graph->rows));
            foreach ($graph->rows as $table => $rows) {
                foreach ($rows as $row) {
                    $model = $row['model'];
                    $class = 'App\\Models\\'.$classes[$table];
                    self::assertInstanceOf($class, $model);
                    self::assertTrue($model->exists);
                    self::assertGreaterThan(0, $model->getKey());
                    $read = $class::findOrFail($model->getKey());
                    self::assertSame($table, $read->getTable());
                    self::assertSame($model->getKey(), $read->getKey());
                    foreach (array_keys($row['input']) as $field) {
                        self::assertSame($this->normalize($model->getAttribute($field)), $this->normalize($read->getAttribute($field)), "$table.$field");
                    }
                    self::assertInstanceOf(DateTimeInterface::class, $read->created_at);
                    if (in_array($table, ['review_actions','exports'], true)) {
                        self::assertArrayNotHasKey('updated_at', $read->getAttributes());
                    } else {
                        self::assertInstanceOf(DateTimeInterface::class, $read->updated_at);
                    }
                }
            }
            // An ordinary mutable field can be changed and refreshed; no audit-row updates.
            $keys['g']->notes = '検証用更新';
            self::assertTrue($keys['g']->save());
            self::assertSame('検証用更新', $keys['g']->fresh()->notes);
        });
        // All inserted rows are gone; AUTO_INCREMENT counters may advance.
        foreach ($graph->rows as $table => $rows) {
            self::assertSame(0, DB::table($table)->whereIn('id', array_map(static fn ($r) => $r['model']->getKey(), $rows))->count(), $table);
        }
    }

    private function ids(iterable $models): array
    {
        $ids = [];
        foreach ($models as $model) { $ids[] = (int) $model->getKey(); }
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    public function test_all_fifty_two_foreign_keys_resolve_in_both_directions_and_nullable_links(): void
    {
        $this->inTestTransaction(function (): void {
            $graph = new SakamichiRelationGraph();
            $graph->build();
            $graph->build(); // separate keys, multiple parents and children per relationship
            $map = $this->fixture('sakamichi_relation_map_v04.json');
            $classes = $this->fixture('sakamichi_model_class_map.json');
            self::assertCount(52, $map);
            $nullEdges = 0;
            foreach ($map as $edge) {
                $child = $edge['child']; $parent = $edge['parent'];
                $fk = $edge['local'][0]; $pk = $edge['remote'][0];
                $belongsTo = $edge['belongsTo']; $hasMany = $edge['hasMany'];
                $childClass = 'App\\Models\\'.$classes[$child];
                $parentClass = 'App\\Models\\'.$classes[$parent];
                $childModels = array_column($graph->rows[$child], 'model');
                $parentModels = array_column($graph->rows[$parent], 'model');
                $childIds = $this->ids($childModels); $parentIds = $this->ids($parentModels);
                $children = $childClass::query()->with($belongsTo)->whereKey($childIds)->get();
                $parents = $parentClass::query()->with($hasMany)->whereKey($parentIds)->get();
                self::assertCount(count($childIds), $children);
                self::assertCount(count($parentIds), $parents);
                $sawNull = false; $sawNonNull = false;
                foreach ($children as $c) {
                    $value = $c->getAttribute($fk);
                    $label = "$child.$belongsTo";
                    self::assertTrue($c->relationLoaded($belongsTo), $label);
                    $eager = $c->getRelation($belongsTo);
                    $direct = $c->{$belongsTo}()->first();
                    if ($value === null) {
                        $sawNull = true;
                        self::assertNull($eager, $label);
                        self::assertNull($direct, $label);
                        continue;
                    }
                    $sawNonNull = true;
                    self::assertInstanceOf($parentClass, $eager, $label);
                    self::assertInstanceOf($parentClass, $direct, $label);
                    self::assertSame((int) $value, (int) $eager->getAttribute($pk), $label);
                    self::assertSame((int) $value, (int) $direct->getAttribute($pk), $label);
                    self::assertContains((int) $eager->getKey(), $parentIds, $label);
                    // Check the second component of composite foreign keys as well.
                    foreach ($edge['local'] as $i => $local) {
                        self::assertSame($c->getAttribute($local), $eager->getAttribute($edge['remote'][$i]), $label);
                    }
                }
                self::assertTrue($sawNonNull, "$child.$fk has no non-null fixture");
                $nullEdges += (int) $sawNull;
                foreach ($parents as $p) {
                    $label = "$parent.$hasMany";
                    $expected = [];
                    foreach ($children as $c) {
                        if ($c->getAttribute($fk) !== null && (int) $c->getAttribute($fk) === (int) $p->getAttribute($pk)) {
                            $expected[] = (int) $c->getKey();
                        }
                    }
                    sort($expected, SORT_NUMERIC);
                    self::assertTrue($p->relationLoaded($hasMany), $label);
                    self::assertSame($expected, $this->ids($p->getRelation($hasMany)), $label);
                    self::assertSame($expected, $this->ids($p->{$hasMany}()->get()), $label);
                }
            }
            self::assertSame(19, $nullEdges, 'Nullable FK fixture coverage');
        });
    }

    public function test_nested_eager_loading_and_self_references(): void
    {
        $this->inTestTransaction(function (): void {
            $graph = new SakamichiRelationGraph();
            $a = $graph->build(); $b = $graph->build();
            $relations = ['member', 'memberMembership.group', 'memberMembership.generation', 'episode.program', 'episode.broadcasts.channel', 'episode.broadcasts.rerunOfBroadcast', 'evidenceLinks.evidenceItem'];
            $rows = Appearance::query()->with($relations)->whereKey([$a['appearance']->id, $b['appearance']->id])->get()->keyBy('id');
            self::assertCount(2, $rows);
            foreach ([$a,$b] as $keys) {
                $read = $rows->get($keys['appearance']->id);
                self::assertTrue($read->relationLoaded('member'));
                self::assertTrue($read->relationLoaded('memberMembership'));
                self::assertTrue($read->relationLoaded('episode'));
                self::assertTrue($read->relationLoaded('evidenceLinks'));
                self::assertSame($keys['m']->id, $read->member->id);
                self::assertTrue($read->memberMembership->relationLoaded('group'));
                self::assertTrue($read->memberMembership->relationLoaded('generation'));
                self::assertSame($keys['g']->id, $read->memberMembership->group->id);
                self::assertSame($keys['g']->id, $read->memberMembership->generation->group_id);
                self::assertTrue($read->episode->relationLoaded('program'));
                self::assertTrue($read->episode->relationLoaded('broadcasts'));
                self::assertSame($keys['ep']->program_id, $read->episode->program->id);
                self::assertCount(2, $read->episode->broadcasts);
                foreach ($read->episode->broadcasts as $broadcast) {
                    self::assertTrue($broadcast->relationLoaded('channel'));
                    self::assertTrue($broadcast->relationLoaded('rerunOfBroadcast'));
                    self::assertSame($broadcast->channel_id, $broadcast->channel->id);
                }
                $rerun = $read->episode->broadcasts->firstWhere('id', $keys['rerun']->id);
                self::assertSame($keys['broadcast']->id, $rerun->rerunOfBroadcast->id);
                self::assertSame($keys['ep']->id, $keys['merged']->fresh()->mergedIntoEpisode->id);
                self::assertCount(1, $read->evidenceLinks);
                self::assertTrue($read->evidenceLinks->first()->relationLoaded('evidenceItem'));
                self::assertSame($keys['e']->id, $read->evidenceLinks->first()->evidenceItem->id);
            }
        });
    }
}
