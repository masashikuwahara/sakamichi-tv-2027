<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;

final class SakamichiCandidateReadTest extends TestCase
{
    private const URL = 'http://localhost/candidates';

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

    private function candidate(array $data=[]): int
    {
        return F::insert('appearance_candidates',$data+['candidate_key'=>bin2hex(random_bytes(32))]);
    }

    private function ids(array $args): array
    {
        return $this->get(self::URL.'?'.http_build_query($args))->assertOk()->viewData('candidates')->pluck('id')->all();
    }

    public function test_navigation_unresolved_escaping_and_read_only(): void
    {
        $this->isolated(function($f) {
            $key=bin2hex(random_bytes(32));
            $id=$this->candidate(['candidate_key'=>$key,'raw_member_text'=>'<script>unsafe()</script>','raw_schedule_text'=>'12月31日25時']);
            $writes=[];
            DB::listen(static function($event) use (&$writes) {
                if (preg_match('/^\s*(insert|update|delete|replace|alter|drop|truncate)\b/i',$event->sql)) { $writes[]=$event->sql; }
            });
            $this->get('http://localhost/master')->assertOk()->assertSee(route('media.candidates.index'));
            $this->get(self::URL.'?candidate_key='.$key)->assertOk()->assertSee('#'.$id.' 詳細')->assertSee('未特定')
                ->assertSee('12月31日25時')->assertDontSee('<script>unsafe()',false);
            $this->get(self::URL.'/'.$id)->assertOk()->assertSee('本人未特定')->assertSee('放送回未特定')
                ->assertSee('候補の根拠なし')->assertSee('&lt;script&gt;',false)->assertDontSee('<form',false);
            self::assertSame([],$writes);
        });
    }

    public function test_jst_same_airing_and_recheck(): void
    {
        $this->isolated(function($f) {
            $args=['program_id'=>$f['program']];
            $id=$this->candidate(['episode_id'=>$f['e1'],'requires_recheck_at'=>'2027-01-02 00:00:00','review_status'=>'awaiting_evidence']);
            $old=$this->candidate(['episode_id'=>$f['old']]);
            self::assertSame([$id],$this->ids($args+['from'=>'2027-01-01','to'=>'2027-01-01','medium'=>'bs']));
            self::assertSame([],$this->ids($args+['from'=>'2027-01-03','to'=>'2027-01-03','medium'=>'terrestrial']));
            self::assertSame([$old],$this->ids($args+['from'=>'2027-01-03','to'=>'2027-01-03','medium'=>'bs']));
            self::assertSame([$id],$this->ids($args+['recheck'=>'yes','review_status'=>'awaiting_evidence']));
            self::assertSame([$old],$this->ids($args+['recheck'=>'no']));
        });
    }

    public function test_membership_at_first_air_separate_from_appearance(): void
    {
        $this->isolated(function($f) {
            $args=['member_id'=>$f['member']];
            $linked=$this->candidate($args+['episode_id'=>$f['e1'],'appearance_id'=>$f['a1'],'review_status'=>'accepted_confirmed']);
            $possible=$this->candidate($args+['episode_id'=>$f['e2']]);
            self::assertSame([$linked],$this->ids($args+['group_id'=>$f['g']['aoba'],'quality'=>'confirmed']));
            self::assertSame([],$this->ids($args+['group_id'=>$f['g']['nogi']]));
            self::assertSame([$possible],$this->ids($args+['group_id'=>$f['g']['nogi'],'membership'=>'possible']));
            self::assertSame([],$this->ids($args+['group_id'=>$f['g']['aoba'],'membership'=>'possible']));
            $this->get(self::URL.'/'.$linked)->assertOk()->assertSee('架空局')->assertSee('架空BS局')->assertSee('青葉坂46')
                ->assertSee('2027/01/01 00:30:00')->assertSee('ゲスト')->assertSee('確認済み採用');
        });
    }

    public function test_all_versions_evidence_and_history(): void
    {
        $this->isolated(function($f) {
            $source=DB::table('source_definitions')->where('code','nogi_official_schedule')->value('id');
            $at='2027-01-01 16:00:00';
            $run=F::insert('collection_runs',['source_definition_id'=>$source,'period_from'=>'2027-01-01','period_to'=>'2027-01-02',
                'started_at'=>$at,'finished_at'=>$at,'status'=>'succeeded']);
            $rec=F::insert('source_records',['source_definition_id'=>$source,'item_key'=>bin2hex(random_bytes(32)),'first_seen_at'=>$at,'last_seen_at'=>$at]);
            foreach (['版A','版B','版A'] as $n=>$title) {
                $v=F::insert('source_record_versions',['source_record_id'=>$rec,'version_no'=>$n+1,'content_hash'=>hash('sha256',$title),
                    'normalized_payload'=>json_encode(['title'=>$title,'raw'=>'<script>bad</script>']),'raw_path'=>'private/hidden-file',
                    'first_seen_at'=>$at,'collection_run_id'=>$run]);
            }
            $c=$this->candidate(['source_record_id'=>$rec,'member_id'=>$f['member']]);
            DB::table('evidence_items')->where('id',$f['ev'])->update(['source_record_version_id'=>$v,'published_at'=>$at]);
            F::insert('candidate_evidence_links',['candidate_id'=>$c,'evidence_item_id'=>$f['ev']]);
            DB::table('review_actions')->insert(['target_type'=>'appearance_candidates','target_id'=>$c,'action'=>'hold','reason'=>'要照合の記録','created_at'=>$at]);
            $this->get(self::URL.'?source_id='.$source.'&member_id='.$f['member'])->assertOk()->assertSee('根拠 1 件')->assertSee('2027/01/02 01:00:00');
            $this->get(self::URL.'/'.$c)->assertOk()->assertSeeInOrder(['第3版','版A','第2版','版B','第1版','版A'])
                ->assertDontSee('hidden-file')->assertDontSee('<script>bad',false)->assertSee('要照合の記録')->assertSee('架空テスト専用');
            self::assertSame(0,(int)DB::table('source_definitions')->where('id',$source)->value('enabled'));
        });
    }

    public function test_literal_search_and_paging(): void
    {
        $this->isolated(function($f) {
            $args=['member_id'=>$f['member']];
            for ($i=1;$i<=21;$i++) { $id=$this->candidate($args+['raw_program_text'=>$i===21?'記号%_!':'記号abc!']); }
            self::assertSame([$id],$this->ids($args+['q'=>'%_!']));
            self::assertCount(20,$this->ids($args+['per_page'=>20]));
            self::assertCount(1,$this->ids($args+['per_page'=>20,'page'=>2]));
            $this->get(self::URL.'?q=absent-'.$id)->assertOk()->assertSee('表示できる候補はありません');
        });
    }

    public function test_invalid_filters_methods_and_nonlocal_access(): void
    {
        $this->isolated(function($f) {
            foreach (['from=2027-02-29','to=2027-01-01&from=2027-01-02','q[]=1','page=0','review_status=accepted',
                'unknown=1','per_page=500','medium=web','group_id=999999','recheck=maybe','member_id=-1'] as $bad) {
                $this->get(self::URL.'?'.$bad)->assertStatus(422);
            }
            $this->get(self::URL.'/0')->assertNotFound();
            $this->post(self::URL)->assertStatus(405);
            $this->post(self::URL.'/1/approve')->assertNotFound();
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.4'])->get(self::URL)->assertForbidden();
        });
    }
}
