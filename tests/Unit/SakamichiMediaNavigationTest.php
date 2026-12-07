<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Media\Navigation;
use PHPUnit\Framework\TestCase;

final class SakamichiMediaNavigationTest extends TestCase
{
    public function test_catalog_matches_v03_area_ids_and_paths(): void
    {
        $areas = Navigation::areas();
        self::assertSame(array_map(fn ($i) => sprintf('SC-%02d', $i), range(1, 10)), array_column($areas, 'id'));
        self::assertSame(['/', '/candidates', '/appearances', '/members', '/programs', '/episodes', '/music-performances', '/collectors', '/rankings', '/aggregations'], array_column($areas, 'path'));
        self::assertCount(10, array_unique(array_column($areas, 'route')));
    }

    public function test_master_entries_cover_planned_areas_without_enabling_unfinished_features(): void
    {
        $masters = Navigation::masters();
        self::assertCount(8, $masters);
        self::assertSame(['SC-04','SC-05','SC-06','SC-08'], array_values(array_unique(array_column($masters, 'area'))));
        self::assertSame(['media.groups.index', 'media.generations.index'], Navigation::enabledMasterRoutes());
        self::assertSame(['3-C-02'], Navigation::enabledMasterPhases());
    }
}
