<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Episode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiEpisodeReadTest extends TestCase
{
    private const URL = 'http://localhost/episodes';

    private function isolated(callable $test): void
    {
        $this->withoutVite();
        config(['session.driver'=>'array','cache.default'=>'array']);
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', DB::connection()->getDriverName());
        self::assertSame('sakamichi_tv_2027_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC', config('app.timezone'));
        self::assertSame('UTC', date_default_timezone_get());
        self::assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        self::assertSame(1, (int) DB::selectOne('SELECT @@session.foreign_key_checks AS enabled')->enabled);
        self::assertSame(0, DB::transactionLevel());
        DB::beginTransaction();
        try { $test(F::create()); }
        finally { DB::rollBack(); }
        self::assertSame(0, DB::transactionLevel());
    }

    private function results(array $filters)
    {
        return $this->get(self::URL.'?'.http_build_query($filters))->assertOk()->viewData('episodes');
    }

    public function test_one_content_row_with_multiple_stations_and_no_write_queries(): void
    {
        $this->isolated(function ($f) {
            $writes = [];
            DB::listen(static function ($event) use (&$writes) {
                if (preg_match('/^\s*(insert|update|delete|replace|alter|drop|truncate)\b/i',$event->sql)) {
                    $writes[] = $event->sql;
                }
            });
            $p = $this->results(['program_id'=>$f['program']]);
            self::assertSame(3,$p->total());
            self::assertSame(50,$p->perPage());
            $row = $p->getCollection()->firstWhere('id',$f['e1']);
            self::assertSame(2,(int)$row->active_people_count);
            self::assertSame(2,(int)$row->broadcasts_count);
            $this->get(self::URL.'/'.$row->id)->assertOk()->assertSee('架空局')->assertSee('架空BS局')
                ->assertSee('同時放送')->assertSee('2027/01/01 00:30:00')->assertSee('架空テスト専用');
            self::assertSame([],$writes);
        });
    }

    public function test_filters_must_match_one_airing_and_jst_half_open_bounds(): void
    {
        $this->isolated(function ($f) {
            $filter = ['program_id'=>$f['program'],'channel_id'=>$f['bs'],'air_status'=>'aired'];
            self::assertSame(0,$this->results($filter+['broadcast_kind'=>'original'])->total());
            self::assertSame([$f['e1']],$this->results($filter+['broadcast_kind'=>'simulcast'])->pluck('id')->all());
            $dates = ['from'=>'2027-01-01T00:30','until'=>'2027-01-16T10:00','program_id'=>$f['program']];
            self::assertSame([$f['e1']],$this->results($dates)->pluck('id')->all());
            self::assertSame([$f['old']],$this->results(['program_id'=>$f['program'],'until'=>$dates['from']])->pluck('id')->all());
        });
    }

    public function test_unknown_first_air_remains_pending_despite_observed_airings(): void
    {
        $this->isolated(function ($f) {
            DB::table('episodes')->where('id',$f['e1'])->update(['episode_no'=>'0','first_tv_aired_at'=>null,
                'first_tv_verification'=>'unknown','first_tv_evidence_item_id'=>null]);
            $p = $this->results(['program_id'=>$f['program'],'first_tv_verification'=>'unknown','episode_no'=>'0']);
            self::assertSame([$f['e1']],$p->pluck('id')->all());
            $this->get(self::URL.'/'.$f['e1'])->assertOk()->assertSee('未確認・集計保留')->assertSee('初回根拠なし');
            self::assertNull(Episode::findOrFail($f['e1'])->first_tv_aired_at);
        });
    }

    public function test_output_escapes_original_schedule_program_title_and_evidence(): void
    {
        $this->isolated(function ($f) {
            $value = '<script>bad()</script>';
            DB::table('programs')->where('id',$f['program'])->update(['canonical_name'=>$value]);
            DB::table('episodes')->where('id',$f['e1'])->update(['title'=>$value]);
            DB::table('broadcasts')->where('episode_id',$f['e1'])->update(['original_schedule_text'=>'25:30 '.$value]);
            DB::table('evidence_items')->where('id',$f['ev'])->update(['excerpt_or_note'=>$value]);
            $this->get(self::URL.'?program_id='.$f['program'])->assertOk()->assertSee($value)->assertDontSee($value,false);
            $this->get(self::URL.'/'.$f['e1'])->assertOk()->assertSee('25:30 '.$value)->assertDontSee($value,false);
        });
    }

    public function test_pagination_and_merged_history(): void
    {
        $this->isolated(function ($f) {
            for ($i=0;$i<21;$i++) {
                F::insert('episodes',['program_id'=>$f['program'],'logical_episode_key'=>hash('sha256','extra'.$i)]);
            }
            $id = F::insert('episodes',['program_id'=>$f['program'],'logical_episode_key'=>hash('sha256','merged'),
                'merged_into_episode_id'=>$f['e1']]);
            $filters = ['program_id'=>$f['program'],'per_page'=>20,'first_tv_verification'=>'unknown','sort'=>'id'];
            $p = $this->results($filters);
            self::assertSame(21,$p->total());
            self::assertStringContainsString('first_tv_verification=unknown',$p->nextPageUrl());
            self::assertSame(1,$this->results($filters+['page'=>2])->count());
            self::assertSame(100,$this->results(['per_page'=>100,'sort'=>'oldest'])->perPage());
            $this->get(self::URL.'/'.$id)->assertOk()->assertSee('統合済み')->assertSee(self::URL.'/'.$f['e1']);
        });
    }

    public function test_navigation_local_access_and_invalid_queries(): void
    {
        $this->isolated(function ($f) {
            self::assertTrue(Route::has('media.episodes.index'));
            self::assertFalse(Route::has('media.collectors.index'));
            $this->get('http://localhost/master')->assertOk()->assertSee(self::URL);
            foreach (['from=2027-02-30T12:00','from=2027-01-01T10:00&until=2027-01-01T10:00',
                'sort=sql','per_page=10','page=0','air_status[]=aired','program_id=-1','extra=1',
                'first_tv_verification=verified','broadcast_kind=fake'] as $query) {
                $this->get(self::URL.'?'.$query)->assertStatus(422);
            }
            $this->get(self::URL.'/0')->assertNotFound();
            $this->delete(self::URL.'/'.$f['e1'])->assertStatus(405);
            $this->get('http://example.invalid/episodes')->assertForbidden();
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.2'])->get(self::URL)->assertForbidden();
        });
    }
}
