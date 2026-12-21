<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Episode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiEpisodePreviewTest extends TestCase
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

    public function test_merge_conflicts_and_read_only(): void
    {
        $this->isolated(function($f) {
            $url=self::URL.'/'.$f['e1'];
            F::insert('group_performances',['episode_id'=>$f['e2'],'group_id'=>$f['g']['aoba'],'verification_status'=>'confirmed','evidence_item_id'=>$f['ev']]);
            DB::table('broadcasts')->where('episode_id',$f['e2'])->update(['broadcast_key'=>hash('sha256','simulcast')]);
            DB::table('appearances')->where('id',$f['a2'])->update(['lifecycle_status'=>'revoked']);
            $sql=[];
            DB::listen(static function($q) use (&$sql) {
                if (preg_match('/^\s*(insert|update|delete|replace|alter|drop|truncate)\b/i',$q->sql)) { $sql[]=$q->sql; }
            });
            $this->get($url)->assertOk()->assertSee('統合・分割の影響を確認');
            $this->get($url.'/reconcile')->assertOk()->assertSee('関連明細 5 件');
            $this->post($url.'/merge-preview',['version'=>1,'target_episode_id'=>$f['e2']])
                ->assertOk()->assertSee('重複レビュー　出演')->assertSee('取消済み')->assertSee('重複レビュー　歌唱')
                ->assertSee('重複レビュー　局別放送')->assertSee('初回日時が異なります')->assertSee('根拠ID');
            $this->post($url.'/split-preview',['version'=>1])->assertOk()->assertSee('未割当です');
            self::assertSame([],$sql);
            self::assertFalse(Route::has('media.episodes.merge'));
            self::assertFalse(Route::has('media.episodes.split'));
        });
    }

    public function test_split_candidates_and_parent_links(): void
    {
        $this->isolated(function($f) {
            $url=self::URL.'/'.$f['e1'].'/split-preview';
            $c=F::insert('appearance_candidates',['candidate_key'=>hash('sha256','preview'),'episode_id'=>$f['e1'],
                'appearance_id'=>$f['a1'],'raw_member_text'=>'<script>test</script>']);
            $ids=DB::table('broadcasts')->where('episode_id',$f['e1'])->orderBy('id')->pluck('id');
            DB::table('broadcasts')->where('id',$ids[1])->update(['broadcast_kind'=>'rerun','rerun_of_broadcast_id'=>$ids[0]]);
            $choices=['a'.$f['a1']=>'keep','a'.$f['a4']=>'move','g'.$f['performance']=>'move',
                'b'.$ids[0]=>'keep','b'.$ids[1]=>'move','c'.$c=>'move'];
            $r=$this->post($url,['version'=>1,'choices'=>$choices])->assertOk()->assertSee('&lt;script&gt;',false)->assertDontSee('<script>test',false);
            self::assertCount(2,$r->viewData('issues'));
            $choices['b'.$ids[1]]=$choices['c'.$c]='keep';
            $this->post($url,['version'=>1,'choices'=>$choices])->assertOk()->assertSee('要確認 0 件')->assertSee('新しい回 2 件');
            $this->post($url,['version'=>1,'choices'=>array_fill_keys(array_keys($choices),'move')])->assertOk()->assertSee('両方に明細');
            self::assertSame($f['e1'],DB::table('appearance_candidates')->where('id',$c)->value('episode_id'));
        });
    }

    public function test_cross_program_stale_merged_and_invalid_requests(): void
    {
        $this->isolated(function($f) {
            $url=self::URL.'/'.$f['e1'];
            $p=F::insert('programs',['canonical_name'=>'別番組']);
            $id=F::insert('episodes',['program_id'=>$p,'logical_episode_key'=>hash('sha256','another')]);
            foreach ([$id,$f['e1'],0,[], '1.0'] as $target) {
                $this->post($url.'/merge-preview',['version'=>1,'target_episode_id'=>$target])->assertStatus(422);
            }
            foreach ([['x'=>'move'],['a1'=>['move']],['a1'=>'other']] as $choices) {
                $this->post($url.'/split-preview',['version'=>1,'choices'=>$choices])->assertStatus(422);
            }
            $this->post($url.'/split-preview',['version'=>1,'execute'=>1])->assertStatus(422);
            $this->post($url.'/split-preview',['version'=>2])->assertStatus(409);
            Episode::whereKey($f['e2'])->update(['merged_into_episode_id'=>$f['e1']]);
            $this->post($url.'/merge-preview',['version'=>1,'target_episode_id'=>$f['e2']])->assertStatus(409);
            $this->get(self::URL.'/'.$f['e2'].'/reconcile')->assertStatus(409);
            $this->get($url.'/merge-preview')->assertStatus(405);
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.1'])->post($url.'/split-preview',['version'=>1])->assertForbidden();
        });
    }
}
