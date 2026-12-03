<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Sakamichi\Step3CPreviewNavigation;
use PHPUnit\Framework\TestCase;

final class SakamichiStep3CPreviewNavigationTest extends TestCase
{
    public function test_catalog_is_ordered_and_has_unique_keys(): void
    {
        $items = Step3CPreviewNavigation::items();
        self::assertSame(['overview', 'groups', 'members', 'memberships', 'channels', 'programs', 'program-roles', 'sources'], array_column($items, 'key'));
        self::assertSame(8, count(array_unique(array_column($items, 'key'))));
        self::assertSame(['3-C-01', '3-C-02', '3-C-03', '3-C-04', '3-C-05', '3-C-06', '3-C-07', '3-C-08'], array_column($items, 'phase'));
    }

    public function test_only_preview_has_a_route(): void
    {
        $items = Step3CPreviewNavigation::items();
        self::assertSame(Step3CPreviewNavigation::PREVIEW_ROUTE, $items[0]['route']);
        foreach (array_slice($items, 1) as $item) {
            self::assertNull($item['route']);
            self::assertNotSame('', $item['label']);
            self::assertNotSame('', $item['description']);
        }
    }
}
