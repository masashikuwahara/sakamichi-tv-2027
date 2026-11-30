<?php

declare(strict_types=1);

namespace Tests\Unit;

use BackedEnum;
use PHPUnit\Framework\TestCase;
use ReflectionEnum;

final class SakamichiEnumTest extends TestCase
{
    public function test_all_enum_columns_match_the_frozen_physical_schema(): void
    {
        $rows = json_decode(file_get_contents(__DIR__.'/../Fixtures/sakamichi_enum_manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(31, $rows);
        $seen = [];
        foreach ($rows as $row) {
            $key = $row['table'].'.'.$row['column'];
            self::assertArrayNotHasKey($key, $seen);
            $seen[$key] = true;
            $class = 'App\\Enums\\'.$row['enum'];
            self::assertTrue(enum_exists($class), $key);
            self::assertTrue(is_subclass_of($class, BackedEnum::class), $key);
            self::assertSame('string', (new ReflectionEnum($class))->getBackingType()->getName(), $key);
            self::assertSame($row['values'], array_column($class::cases(), 'value'), $key);
            foreach ($row['values'] as $value) {
                self::assertSame($value, $class::from($value)->value, $key);
            }
            self::assertNull($class::tryFrom('__invalid_enum_value__'), $key);
            if ($row['default'] !== null) {
                self::assertNotNull($class::tryFrom(trim($row['default'], "'")), $key);
            }
        }
    }
}
