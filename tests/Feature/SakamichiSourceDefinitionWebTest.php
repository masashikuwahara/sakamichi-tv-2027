<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SourceType;
use App\Models\CoverageDay;
use App\Models\ReviewAction;
use App\Models\SourceDefinition;
use App\Services\Media\SourceDefinitionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

final class SakamichiSourceDefinitionWebTest extends TestCase
{
    private const URL = 'http://localhost/source-definitions';

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver'=>'array','cache.default'=>'array','media_sources.profiles'=>[]]);
        $this->withoutVite();
    }

    private function inTestDb(callable $test): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', DB::connection()->getDriverName());
        self::assertSame('sakamichi_tv_2027_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC', config('app.timezone'));
        self::assertSame('UTC', date_default_timezone_get());
        self::assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        self::assertSame(1, (int) DB::selectOne('SELECT @@session.foreign_key_checks AS enabled')->enabled);
        self::assertSame(0, DB::transactionLevel());
        DB::beginTransaction();
        try { $test(new SourceDefinitionService()); }
        finally { DB::rollBack(); }
        self::assertSame(0, DB::transactionLevel());
    }

    private function input(): array
    {
        return ['code'=>'web_'.bin2hex(random_bytes(8)), 'source_type'=>'manual', 'reason'=>'登録テスト'];
    }

    private function edit(SourceDefinition $source): array
    {
        return ['expected_updated_at'=>(new SourceDefinitionService())->version($source),'reason'=>'更新テスト'];
    }

    public function test_routes_local_only_and_missing_rows(): void
    {
        $this->inTestDb(function (): void {
            self::assertFalse(Route::has('media.collectors.index'));
            self::assertTrue(Route::has('media.members.index'));
            self::assertTrue(Route::has('media.programs.index'));
            $this->get(self::URL.'/create')->assertOk()->assertSee('name="_token"',false)
                ->assertDontSee('name="enabled"',false)->assertDontSee('name="base_url"',false)
                ->assertDontSee('name="collector_class"',false);
            $this->get(self::URL.'/0')->assertNotFound();
            $this->get(self::URL.'/0/edit')->assertNotFound();
            $this->patch(self::URL.'/0',['reason'=>'不存在','expected_updated_at'=>'2027-01-01 00:00:00.000000'])->assertNotFound();
            $this->delete(self::URL.'/1')->assertStatus(405);
            $this->post(self::URL.'/1/run')->assertNotFound();
            $this->get('http://localhost/collectors')->assertNotFound();
            $this->post('http://localhost/collectors/run')->assertNotFound();
            $this->get('http://example.invalid/source-definitions')->assertForbidden();
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.1'])->get(self::URL)->assertForbidden();
        });
    }

    public function test_all_types_disabled_unique_and_audited(): void
    {
        $this->inTestDb(function (): void {
            $before = ReviewAction::count();
            foreach (SourceType::cases() as $type) {
                $input = ['source_type'=>$type->value,'notes'=>'<script>blocked()</script>'] + $this->input();
                $this->post(self::URL,$input)->assertRedirect();
                $row = SourceDefinition::where('code',$input['code'])->firstOrFail();
                self::assertFalse($row->enabled);
                self::assertSame($type,$row->source_type);
                $this->assertDatabaseHas('review_actions',['target_type'=>'source_definitions','target_id'=>$row->id,
                    'action'=>'create','reason'=>$input['reason'],'actor'=>'local_admin']);
                $this->get(self::URL.'/'.$row->id)->assertOk()->assertSee($input['notes'])->assertDontSee($input['notes'],false);
                $this->post(self::URL,$input)->assertSessionHasErrors('code');
            }
            self::assertSame($before+8,ReviewAction::count());
        });
    }

    public function test_filter_sort_literal_search_and_pagination(): void
    {
        $this->inTestDb(function (SourceDefinitionService $s): void {
            $prefix = $this->input()['code'].'_';
            for ($i=0; $i<21; $i++) {
                $s->createSource(['code'=>$prefix.sprintf('%02d',$i)] + $this->input());
            }
            $other = $s->createSource(['code'=>$prefix.'other','source_type'=>'epg'] + $this->input());
            $url = self::URL.'?q='.$prefix.'&source_type=manual&enabled=0&sort=code';
            $this->get($url)->assertOk()->assertViewHas('sources',fn($p)=>$p->total()===21 && $p->perPage()===50);
            $this->get($url.'&per_page=20')->assertOk()->assertSeeInOrder([$prefix.'00',$prefix.'19'])
                ->assertDontSee($prefix.'20')->assertDontSee($other->code)->assertSee('source_type=manual')->assertSee('page=2');
            $this->get($url.'&per_page=20&page=2')->assertOk()->assertSee($prefix.'20');
            $this->get(self::URL.'?q='.$prefix.'&enabled=1&per_page=100&sort=updated_at')->assertOk()
                ->assertViewHas('sources',fn($p)=>$p->total()===0 && $p->perPage()===100);
            foreach (['q[]=x','source_type=fake','enabled=2','sort=notes','page=0','per_page=10','extra=x'] as $query) {
                $this->get(self::URL.'?'.$query)->assertStatus(422);
            }
        });
    }

    public function test_rejects_injection_and_never_flashes_configuration(): void
    {
        $this->inTestDb(function (SourceDefinitionService $s): void {
            $row = $s->createSource($this->input());
            $before = ReviewAction::count();
            $input = $this->input();
            foreach ([
                ['enabled'=>'1'], ['disable'=>'0'], ['settings_json'=>['secret'=>'PRIVATE']],
                ['base_url_mode'=>'set','base_url'=>'https://example.invalid/PRIVATE'],
                ['collector_class_mode'=>'set','collector_class'=>'App\\PRIVATE'],
                ['settings_mode'=>'set','settings'=>['unknown'=>'PRIVATE']],
                ['settings_mode'=>'set','settings'=>['timeout_seconds'=>'61']],
                ['settings_mode'=>'set','settings'=>['timeout_seconds'=>['PRIVATE']]],
                ['settings_mode'=>'set','settings'=>['max_days_per_run'=>'1.5']],
                ['settings_mode'=>'set','settings'=>[]], ['settings'=>['timeout_seconds'=>'1']],
                ['base_url_mode'=>'clear','base_url'=>'PRIVATE'], ['reason'=>' '], ['extra'=>'PRIVATE'],
            ] as $bad) {
                $this->post(self::URL,$bad+$input)->assertSessionHasErrors();
                self::assertStringNotContainsString('PRIVATE',serialize(session()->all()));
                $this->patch(self::URL.'/'.$row->id,$bad+$this->edit($row))->assertSessionHasErrors();
                self::assertStringNotContainsString('PRIVATE',serialize(session()->all()));
            }
            $this->patch(self::URL.'/'.$row->id,['code'=>null]+$this->edit($row))->assertSessionHasErrors('code');
            self::assertSame($row->getRawOriginal(),$row->fresh()->getRawOriginal());
            self::assertSame($before,ReviewAction::count());
            self::assertFalse(SourceDefinition::where('code',$input['code'])->exists());
        });
    }

    public function test_legacy_mask_keep_clear_and_disable(): void
    {
        $this->inTestDb(function (SourceDefinitionService $s): void {
            $row = $s->createSource($this->input());
            $legacy = ['base_url'=>'https://host.invalid/?PRIVATE_URL','collector_class'=>'App\\PRIVATE_CLASS',
                'settings_json'=>json_encode(['secret'=>'PRIVATE_JSON']),'enabled'=>1];
            DB::table('source_definitions')->where('id',$row->id)->update($legacy);
            $row->refresh();
            $url = self::URL.'/'.$row->id;
            foreach ([self::URL,$url,$url.'/edit'] as $path) {
                $this->get($path)->assertOk()->assertDontSee('PRIVATE',false);
            }
            $this->get($url.'/edit')->assertSee('設定あり（非表示）')->assertSee('name="disable"',false);
            $this->patch($url,$this->edit($row))->assertSessionHasErrors('enabled');
            $this->patch($url,['disable'=>'1','notes'=>'備考','settings_mode'=>'keep',
                'settings'=>['timeout_seconds'=>''],'base_url_mode'=>'keep','collector_class_mode'=>'keep']+$this->edit($row))
                ->assertRedirect($url);
            $row->refresh();
            self::assertFalse($row->enabled);
            self::assertSame('備考',$row->notes);
            foreach (['base_url','collector_class','settings_json'] as $field) {
                self::assertSame($legacy[$field],$row->getRawOriginal($field));
            }
            $this->patch($url,['base_url_mode'=>'set','base_url'=>'　']+$this->edit($row))->assertSessionHasErrors('base_url');
            self::assertSame($legacy['base_url'],$row->fresh()->base_url);
            $this->patch($url,['base_url_mode'=>'clear','collector_class_mode'=>'clear','settings_mode'=>'clear']+$this->edit($row))
                ->assertRedirect($url);
            $row->refresh();
            self::assertNull($row->base_url);
            self::assertNull($row->collector_class);
            self::assertNull($row->settings_json);
        });
    }

    public function test_explicit_replacement_integers_noop_and_stale_version(): void
    {
        $this->inTestDb(function (SourceDefinitionService $s): void {
            $input = $this->input();
            config(['media_sources.profiles'=>[$input['code']=>['source_type'=>'manual',
                'hosts'=>['schedule.example.org'],'collectors'=>['App\\Example']]]]);
            $values = ['base_url_mode'=>'set','base_url'=>'https://schedule.example.org/test',
                'collector_class_mode'=>'set','collector_class'=>'App\\Example',
                'settings_mode'=>'set','settings'=>['min_interval_seconds'=>'3600','timeout_seconds'=>'1','max_days_per_run'=>'31']];
            $this->post(self::URL,$values+$input)->assertRedirect();
            $row = SourceDefinition::where('code',$input['code'])->firstOrFail();
            self::assertSame(1,$row->settings_json['timeout_seconds']);
            self::assertSame(31,$row->settings_json['max_days_per_run']);
            self::assertSame(3600,$row->settings_json['min_interval_seconds']);
            self::assertSame($values['base_url'],$row->base_url);
            self::assertSame($values['collector_class'],$row->collector_class);
            $url = self::URL.'/'.$row->id;
            $old = $this->edit($row);
            $before = ReviewAction::count();
            $this->patch($url,$values+$old)->assertRedirect($url);
            self::assertSame($old,$this->edit($row->fresh()));
            self::assertSame($before,ReviewAction::count());
            $this->patch($url,['settings_mode'=>'set','settings'=>['timeout_seconds'=>'60']]+$old)->assertRedirect($url);
            self::assertSame(['timeout_seconds'=>60],$row->fresh()->settings_json);
            $this->patch($url,['reason'=>'']+$old)->assertSessionHasErrors('reason');
            $this->get($url.'/edit')->assertOk()->assertSee('value="'.$old['expected_updated_at'].'"',false)
                ->assertDontSee('schedule.example.org');
            $this->patch($url,$old)->assertStatus(409);
            self::assertSame($before+1,ReviewAction::count());
        });
    }

    public function test_history_counts_and_protected_fields(): void
    {
        $this->inTestDb(function (SourceDefinitionService $s): void {
            $row = $s->createSource($this->input());
            $day = CoverageDay::create(['source_definition_id'=>$row->id,'target_date_jst'=>'2027-01-01','coverage_status'=>'not_checked']);
            $snapshot = $day->fresh()->getRawOriginal();
            $url = self::URL.'/'.$row->id;
            $this->get($url)->assertOk()->assertViewHas('source',fn($item)=>(int)$item->coverage_days_count===1
                && (int)$item->source_records_count===0 && (int)$item->collection_runs_count===0);
            $this->get($url.'/edit')->assertOk()->assertSee('履歴から参照')->assertDontSee('name="source_type"',false);
            $this->patch($url,['source_type'=>'epg']+$this->edit($row))->assertSessionHasErrors('source_type');
            $this->patch($url,['notes'=>'更新']+$this->edit($row))->assertRedirect($url);
            self::assertSame('更新',$row->fresh()->notes);
            self::assertSame($snapshot,$day->fresh()->getRawOriginal());
        });
    }

    public function test_failed_audit_rolls_back_without_echoing_exception(): void
    {
        $this->inTestDb(function (SourceDefinitionService $s): void {
            $row = $s->createSource($this->input());
            $before = ReviewAction::count();
            $dispatcher = ReviewAction::getEventDispatcher();
            ReviewAction::setEventDispatcher(clone $dispatcher);
            try {
                ReviewAction::creating(static function (): void { throw new RuntimeException('PRIVATE_FAILURE'); });
                $this->patch(self::URL.'/'.$row->id,['notes'=>'変更']+$this->edit($row))->assertStatus(500)
                    ->assertDontSee('PRIVATE_FAILURE',false);
                self::assertSame($row->getRawOriginal(),$row->fresh()->getRawOriginal());
                self::assertSame($before,ReviewAction::count());
            } finally { ReviewAction::setEventDispatcher($dispatcher); }
        });
    }
}
