<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Services\Media\{AggregationRunService as Runs,ExportService};
use App\Models\{AggregationRun,Export};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;
use Illuminate\Support\Facades\File;

final class SakamichiExportTest extends TestCase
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
        $original=storage_path();
        $sandbox=$original."/framework/testing/export-".bin2hex(random_bytes(10));
        app()->useStoragePath($sandbox);
        DB::beginTransaction();
        try { $this->travelTo(now()->setDate(2028,2,1)); $test($this->setupData()); }
        finally { $this->travelBack(); DB::rollBack(); app()->useStoragePath($original); File::deleteDirectory($sandbox); }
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

    private function make(AggregationRun $run,string $format): Export
    {
        $this->post('/exports',['run'=>$run->id,'format'=>$format])->assertStatus(303);
        return Export::where('aggregation_run_id',$run->id)->where('file_type',$format)->orderByDesc('id')->firstOrFail();
    }

    public function test_previous_run_csv_with_bom_separate_metadata_and_frozen_rows(): void
    {
        $this->isolated(function($f) {
            $run=$this->saveRun();
            DB::table('members')->where('id',$f['member'])->update(['canonical_name'=>'変更後']);
            DB::table('appearances')->where('id',$f['a2'])->update(['lifecycle_status'=>'revoked']);
            $this->saveRun();
            $this->get('/exports?run='.$run->id)->assertOk()->assertSee('CSVを作成');
            $item=$this->make($run,'csv');
            $url='/exports/'.$item->id.'/download';
            $csv=$this->get($url)->assertOk()->getContent();
            self::assertSame($item->checksum,hash('sha256',$csv));
            self::assertStringStartsWith("\xEF\xBB\xBF",$csv);
            self::assertStringContainsString('個人総合,1,テスト出演者A,,2,1,1,0,1,1,1,1,2',$csv);
            self::assertStringNotContainsString('変更後',$csv);
            self::assertSame(10,substr_count($csv,"\r\n"));
            $info=$this->get($url.'?part=info')->assertOk()->getContent();
            self::assertStringContainsString('2027-v1',$info);
            self::assertStringContainsString($run->dataset_fingerprint,$info);
            self::assertStringContainsString('2027-02-01',$info);
            self::assertStringContainsString('未調査',$info);
        });
    }

    public function test_spreadsheet_text_is_literal_and_numbers_are_numeric(): void
    {
        $this->isolated(function($f) {
            $name='=1+1';
            DB::table('members')->where('id',$f['member'])->update(['canonical_name'=>$name]);
            DB::table('members')->where('id',$f['member2'])->update(['canonical_name'=>'　@例']);
            $run=$this->saveRun(['member_total']);
            $csv=$this->make($run,'csv');
            $bytes=$this->get('/exports/'.$csv->id.'/download')->assertOk()->getContent();
            self::assertStringContainsString("'=1+1",$bytes);
            self::assertStringContainsString("'　@例",$bytes);
            $book=$this->make($run,'xlsx');
            $url='/exports/'.$book->id.'/download';
            $xlsx=$this->get($url)->assertOk()->getContent();
            self::assertSame($book->checksum,hash('sha256',$xlsx));
            $path=storage_path('inspect.zip');
            file_put_contents($path,$xlsx);
            $zip=new \PharData($path);
            $xml=$zip['xl/worksheets/sheet1.xml']->getContent();
            self::assertStringNotContainsString('<f>',$xml);
            self::assertStringContainsString('>=1+1</t>',$xml);
            self::assertStringContainsString('r="E2" s="0" t="n"><v>2</v>',$xml);
            self::assertStringContainsString($run->dataset_fingerprint,$zip['xl/worksheets/sheet2.xml']->getContent());
            unset($zip);
            \Phar::unlinkArchive($path);
            $this->get($url.'?part=info')->assertNotFound();
        });
    }

    public function test_corruption_missing_files_and_unknown_paths_fail_closed(): void
    {
        $this->isolated(function($f) {
            $run=$this->saveRun();
            $csv=$this->make($run,'csv');
            $url='/exports/'.$csv->id.'/download';
            $file=storage_path('app/private/testing-sktv-exports/'.$csv->file_path);
            file_put_contents(dirname($file).'/info.csv','broken');
            $this->get($url.'?part=info')->assertStatus(409);
            file_put_contents($file,'broken');
            $this->get($url)->assertStatus(409);
            unlink($file);
            $this->get($url)->assertNotFound();
            $this->get($url.'?path=anything')->assertStatus(422);
            $csv->update(['file_path'=>'../outside.csv']);
            $this->get($url)->assertNotFound();
            self::assertSame('succeeded',$run->refresh()->status->value);
        });
    }

    public function test_only_successful_local_runs_and_known_formats(): void
    {
        $this->isolated(function($f) {
            $run=$this->saveRun();
            $id=DB::table('aggregation_runs')->insertGetId(['status'=>'failed']+array_diff_key($run->getRawOriginal(),
                array_flip(['id','summary_json','input_manifest_json','dataset_fingerprint','generated_at'])));
            $n=Export::count();
            $this->post('/exports',['run'=>$id,'format'=>'csv'])->assertNotFound();
            $this->postJson('/exports',['run'=>$run->id,'format'=>'xls'])->assertStatus(422);
            $this->post('/exports',['run'=>$run->id,'format'=>'csv','file_path'=>'x'])->assertStatus(422);
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.10'])->post('/exports',['run'=>$run->id,'format'=>'csv'])->assertForbidden();
            self::assertSame($n,Export::count());
        });
    }

    public function test_cancelled_audit_removes_files_and_preserves_results(): void
    {
        $this->isolated(function($f) {
            $run=$this->saveRun();
            Export::creating(fn()=>false);
            try {
                (new ExportService())->generate($run->id,'csv');
                self::fail('Expected failure.');
            } catch (\RuntimeException $e) {
                self::assertSame('Export audit failed',$e->getMessage());
            }
            self::assertSame([],File::directories(storage_path('app/private/testing-sktv-exports')));
            self::assertSame(0,$run->exports()->count());
            self::assertSame(9,$run->results()->count());
        });
    }
}
