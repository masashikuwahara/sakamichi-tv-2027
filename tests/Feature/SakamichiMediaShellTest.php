<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\Media\Navigation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SakamichiMediaShellTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver'=>'array', 'cache.default'=>'array']);
        $this->withoutVite();
    }

    public function test_master_home_renders_ten_areas_without_business_queries(): void
    {
        $queries = [];
        DB::listen(static function ($event) use (&$queries): void { $queries[] = $event->sql; });
        $response = $this->get('http://localhost/master')->assertOk()
            ->assertSee('マスタ管理ホーム')->assertSee('未接続')->assertSee('aria-current="page"', false);
        foreach (Navigation::areas() as $area) {
            $response->assertSee($area['id'])->assertSee($area['label']);
            $response->assertSee('href="'.route($area['route']).'"', false);
        }
        foreach (Navigation::masters() as $item) {
            $response->assertSee($item['label']);
        }
        foreach (Navigation::masters() as $item) {
            if (in_array($item['phase'], ['3-C-02', '3-C-03', '3-C-04', '3-C-05', '3-C-06', '3-C-07', '3-C-08'], true)) {
                self::assertTrue(Navigation::masterEnabled($item));
                $response->assertSee(route($item['route']));
            } else {
                self::assertFalse(Navigation::masterEnabled($item));
            }
        }
        self::assertSame(8, substr_count($response->getContent(), '管理画面へ'));
        $response->assertDontSee('aria-disabled="true"', false);
        self::assertSame([], $queries);
    }

    public function test_master_home_rejects_post_and_escapes_flash(): void
    {
        $this->post('http://localhost/master')->assertStatus(405);
        $this->withSession(['status'=>'<script>alert(1)</script>'])->get('http://localhost/master')
            ->assertOk()->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_non_loopback_peer_and_non_local_host_are_denied(): void
    {
        $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.10'])
            ->withHeaders(['X-Forwarded-For'=>'127.0.0.1'])->get('http://localhost/master')->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR'=>'127.0.0.1'])
            ->get('http://example.invalid/master')->assertForbidden();
    }
}
