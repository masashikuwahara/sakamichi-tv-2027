<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use ReflectionMethod;
use Tests\TestCase;

final class SakamichiRelationDefinitionTest extends TestCase
{
    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(__DIR__.'/../Fixtures/'.$name), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_relation_map_covers_every_frozen_foreign_key(): void
    {
        $schema = $this->fixture('sakamichi_model_schema_v04.json');
        $map = $this->fixture('sakamichi_relation_map_v04.json');
        $expected = [];
        foreach ($schema as $child => $definition) {
            foreach ($definition['foreign'] as [$local, $parent, $remote]) {
                $expected[] = [$child, $local, $parent, $remote];
            }
        }
        $actual = array_map(fn ($row) => [$row['child'], $row['local'], $row['parent'], $row['remote']], $map);
        $this->assertCount(52, $map);
        $this->assertSame($expected, $actual);
        $this->assertCount(2, array_filter($map, fn ($row) => count($row['local']) > 1));
    }

    public function test_all_relationships_use_the_expected_models_and_keys(): void
    {
        $classes = $this->fixture('sakamichi_model_class_map.json');
        $map = $this->fixture('sakamichi_relation_map_v04.json');
        $seen = [];
        foreach ($map as $row) {
            $childClass = 'App\\Models\\'.$classes[$row['child']];
            $parentClass = 'App\\Models\\'.$classes[$row['parent']];
            $child = new $childClass();
            $parent = new $parentClass();
            $forward = $row['belongsTo'];
            $inverse = $row['hasMany'];
            $this->assertInstanceOf(BaseModel::class, $child);
            foreach ([[$childClass, $forward, BelongsTo::class], [$parentClass, $inverse, HasMany::class]] as [$class, $method, $type]) {
                $key = $class.'::'.$method;
                $this->assertArrayNotHasKey($key, $seen);
                $seen[$key] = true;
                $reflection = new ReflectionMethod($class, $method);
                $this->assertTrue($reflection->isPublic());
                $this->assertSame(0, $reflection->getNumberOfRequiredParameters());
                $this->assertSame($type, (string) $reflection->getReturnType());
            }
            // No SQL is executed. Suppress instance-specific where clauses just as eager loading does.
            $belongs = Relation::noConstraints(fn () => $child->{$forward}());
            $many = Relation::noConstraints(fn () => $parent->{$inverse}());
            $this->assertInstanceOf(BelongsTo::class, $belongs);
            $this->assertSame($parentClass, get_class($belongs->getRelated()));
            $this->assertSame($child, $belongs->getChild());
            $this->assertSame($row['local'][0], $belongs->getForeignKeyName());
            $this->assertSame($row['remote'][0], $belongs->getOwnerKeyName());
            $this->assertInstanceOf(HasMany::class, $many);
            $this->assertSame($childClass, get_class($many->getRelated()));
            $this->assertSame($parent, $many->getParent());
            $this->assertSame($row['local'][0], $many->getForeignKeyName());
            $this->assertSame($row['remote'][0], $many->getLocalKeyName());
        }
        $this->assertCount(104, $seen);
    }
}
