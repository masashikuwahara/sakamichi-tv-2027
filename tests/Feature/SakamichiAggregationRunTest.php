<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Services\Media\{AggregationRunService as Runs,AggregationManifest};
use App\Models\{AggregationRun,AggregationResult};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiAggregationRunTest extends TestCase
{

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
        try { $this->travelTo(now()->setDate(2028,2,1)); $test($this->setupData()); }
        finally { $this->travelBack(); DB::rollBack(); }
        self::assertSame(0, DB::transactionLevel());
    }

    private function evidence(string $kind): int
    {
        return F::insert('evidence_items',['evidence_kind'=>$kind,'source_class'=>'broadcaster','url'=>'https://example.invalid/official',
            'observed_at'=>'2027-02-01 00:00:00','excerpt_or_note'=>'公式記録']);
    }

    private function setupData(): array
    {
        $f=F::create();
        DB::table('programs')->where('id',$f['program'])->update(['crown_review_evidence_id'=>$this->evidence('crown')]);
        foreach (['e1','e2','old'] as $key) {
            DB::table('episodes')->where('id',$f[$key])->update(['first_tv_evidence_item_id'=>$this->evidence('first_air')]);
            $ids=DB::table('broadcasts')->where('episode_id',$f[$key])->pluck('id');
            DB::table('broadcasts')->whereIn('id',$ids)->update(['actual_end_at'=>DB::raw('DATE_ADD(actual_start_at, INTERVAL 1 HOUR)')]);
            DB::table('broadcast_evidence_links')->whereIn('broadcast_id',$ids)->update(['evidence_item_id'=>$this->evidence('broadcast')]);
        }
        DB::table("group_performances")->where("id",$f["performance"])->update(["evidence_item_id"=>$this->evidence("performance")]);
        return $f;
    }

    private function saveRun(array $scopes=Runs::SCOPES): AggregationRun
    {
        $r=(new Runs())->execute(['from'=>'2027-01-01','to'=>'2027-02-01'],'2027-v1',$scopes);
        return AggregationRun::findOrFail($r['run_id']);
    }

    public function test_three_songs_one_group_episode_and_personal_totals_unchanged(): void
    {
        $this->isolated(function($f) {
            $run=$this->saveRun();
            self::assertSame('succeeded',$run->status->value);
            self::assertSame('2026-12-31 15:00:00',$run->period_from->format('Y-m-d H:i:s'));
            self::assertSame(3,$run->summary_json['counts']['countable']);
            self::assertSame(3,(int)$run->results()->where('scope','member_total')->sum('total'));
            self::assertSame(9,$run->results()->count());
            $song=$run->results()->where('scope','group_music')->sole();
            self::assertSame($f['g']['aoba'],$song->group_id);
            self::assertSame([1,1,1,0,0,0,0],[$song->rank,$song->total,$song->confirmed,$song->guest,$song->regular,$song->pending_type,$song->drama]);
            self::assertCount(3,$run->input_manifest_json['inputs']['songs']);
            self::assertSame($run->dataset_fingerprint,AggregationManifest::fingerprint($run->input_manifest_json));
        });
    }

    public function test_rerun_freezes_names_counts_and_manifest(): void
    {
        $this->isolated(function($f) {
            $a=$this->saveRun();
            $before=$a->getRawOriginal();
            $rows=$a->results()->orderBy('id')->get()->toArray();
            $b=$this->saveRun(array_reverse(Runs::SCOPES));
            self::assertNotSame($a->id,$b->id);
            self::assertSame($a->dataset_fingerprint,$b->dataset_fingerprint);
            DB::table('members')->where('id',$f['member'])->update(['canonical_name'=>'新しい表示名']);
            DB::table('appearances')->where('id',$f['a2'])->update(['lifecycle_status'=>'revoked']);
            $c=$this->saveRun();
            self::assertNotSame($a->dataset_fingerprint,$c->dataset_fingerprint);
            self::assertSame(2,$c->summary_json['counts']['countable']);
            self::assertSame('新しい表示名',$c->results()->where('scope','member_total')->where('member_id',$f['member'])->sole()->display_name);
            self::assertSame($before,$a->refresh()->getRawOriginal());
            self::assertSame($rows,$a->results()->orderBy('id')->get()->toArray());
        });
    }

    public function test_music_only_tie_and_missing_proof(): void
    {
        $this->isolated(function($f) {
            F::insert('group_performances',['episode_id'=>$f['e1'],'group_id'=>$f['g']['nogi'],
                'verification_status'=>'provisional','evidence_item_id'=>$this->evidence('performance')]);
            $a=$this->saveRun(['group_music']);
            self::assertSame([1,1],$a->results()->pluck('rank')->all());
            self::assertSame(1,(int)$a->results()->sum('provisional'));
            DB::table('group_performances')->where('id',$f['performance'])->update(['evidence_item_id'=>$f['ev']]);
            $b=$this->saveRun(['group_music']);
            self::assertSame(1,$b->summary_json['music_counts']['needs_review']);
            self::assertSame(1,$b->results()->sole()->provisional);
            DB::table('broadcasts')->where('episode_id',$f['e1'])->update(['actual_end_at'=>null]);
            self::assertSame(0,$this->saveRun(['group_music'])->results()->count());
        });
    }

    public function test_failed_second_result_leaves_no_partial_rows(): void
    {
        $this->isolated(function($f) {
            $old=$this->saveRun();
            $n=0;
            AggregationResult::creating(function() use (&$n) { return ++$n!==2; });
            try {
                $this->saveRun();
                self::fail('Expected a cancelled insert.');
            } catch (\RuntimeException $e) {
                self::assertSame('集計結果を保存できません。',$e->getMessage());
            }
            $failed=AggregationRun::orderByDesc('id')->firstOrFail();
            self::assertSame('failed',$failed->status->value);
            self::assertNull($failed->input_manifest_json);
            self::assertSame(0,$failed->results()->count());
            self::assertSame(9,$old->results()->count());
        });
    }

    public function test_command_requires_save_and_valid_scope(): void
    {
        $this->isolated(function($f) {
            $n=AggregationRun::count();
            $args=['from'=>'2027-01-01','until'=>'2028-01-01'];
            $this->artisan('sktv:aggregate',$args)->assertExitCode(2);
            $this->artisan('sktv:aggregate',$args+['--save'=>true,'--scope'=>['bogus']])->assertExitCode(2);
            self::assertSame($n,AggregationRun::count());
            $this->artisan('sktv:aggregate',$args+['--save'=>true])->assertExitCode(0);
            self::assertSame($n+1,AggregationRun::count());
        });
    }
}
