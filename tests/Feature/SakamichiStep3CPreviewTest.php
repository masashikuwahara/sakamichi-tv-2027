<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\Sakamichi\Step3CPreviewNavigation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** No RefreshDatabase, no migration, no seed, no business DB reads or writes. */
final class SakamichiStep3CPreviewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'array', 'cache.default' => 'array']);
        $this->withoutVite();
    }

    public function test_preview_renders_without_business_queries(): void
    {
        self::assertTrue(Route::has(Step3CPreviewNavigation::PREVIEW_ROUTE), 'Require the preview route file from routes/web.php first.');
        $queries = [];
        DB::listen(static function ($event) use (&$queries): void {
            $queries[] = $event->sql;
        });
        $response = $this->get(route(Step3CPreviewNavigation::PREVIEW_ROUTE));
        $response->assertOk()->assertSee('マスタ管理ホーム')->assertSee('aria-current="page"', false)->assertSee('aria-disabled="true"', false);
        foreach (Step3CPreviewNavigation::items() as $item) {
            $response->assertSee($item['label']);
        }
        self::assertSame([], $queries, 'Preview must not issue SQL queries.');
    }

    public function test_preview_rejects_post(): void
    {
        $this->post(route(Step3CPreviewNavigation::PREVIEW_ROUTE))->assertStatus(405);
    }

    public function test_preview_escapes_flash_message(): void
    {
        $this->withSession(['status' => '<script>alert(1)</script>'])
            ->get(route(Step3CPreviewNavigation::PREVIEW_ROUTE))
            ->assertOk()->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false);
    }
}
