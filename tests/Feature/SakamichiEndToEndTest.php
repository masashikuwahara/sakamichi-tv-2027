<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Services\Media\{AggregationRunService as Runs,NogiSchedule};
use App\Models\{AggregationRun,Export,AppearanceCandidate as Candidate,ReviewAction};
use Tests\Fixtures\SakamichiTvFixture as F;
use Tests\TestCase;
use Illuminate\Support\Facades\File;

final class SakamichiEndToEndTest extends TestCase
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

    private function ticket(string $url,array $data): array
    {
        $r=$this->post($url.'/approval-preview',$data)->assertOk();
        self::assertNotNull($r->viewData('ticket'),json_encode($r->viewData('result')));
        return ['ticket'=>$r->viewData('ticket'),'checked'=>'1','quality_checked'=>'1','reason'=>'公式記録で照合'];
    }

    private function page(string $name='A',string $extra=''): string
    {
        return '<html><body>2027年1月<div>1金</div><a href="/s/official/media/detail/912345678?ima=01">'
            .'テレビ 24:30～ 架空局「'.$name.'」</a>'.$extra.'</body></html>';
    }


    private function ingest(string $names,string $title='架空テスト外番組',string $time='10:00'): array
    {
        $html='<div class="js-apischedule-list"><div class="sc--day"><p class="sc--day__d">16</p><p class="sc--day__w">Sat</p>'
            .'<div class="m--scone"><a class="m--scone__a" href="/s/n46/media/detail/8912345?wd00=2027&amp;wd01=01&amp;wd02=16&amp;pri1=202701">'
            .'<div class="m--scone__cat tv"><p class="m--scone__cat__name">テレビ</p><p class="m--scone__st">'.$time.'〜</p></div>'
            .'<p class="m--scone__start">'.$time.'〜</p><p class="m--scone__ttl">架空局「'.$title.'」'.$names.'</p></a></div></div></div>';
        $dir=storage_path('snapshots');
        if (!is_dir($dir)) { mkdir($dir,0700,true); }
        file_put_contents($dir.'/nogi_rendered.txt',$html);
        file_put_contents($dir.'/hinata.html',$this->page());
        file_put_contents($dir.'/sakura.html','<html><body><div class="com-calendindinav"><p class="year">2027</p><p class="month">1</p></div>'
                .'<div id="schedule_area"><ul><li><p class="type">テレビ</p><a class="js-schedule-detail-modal" href="#count_42_03">MORE</a></li></ul></div>'
                .'<div class="module-modal js-schedule-detail count_42_03"><p class="date">2027.01.03&nbsp;&nbsp;25:56～</p>'
                .'<p class="type">テレビ</p><h2 class="title">架空局「テスト」</h2><ul class="members"></ul></div></body></html>');
        $status=\Illuminate\Support\Facades\Artisan::call('sktv:schedule-batch',[
            'month'=>'2027-01','directory'=>$dir,'--save'=>true,'--json'=>true,
        ]);
        $json=\Illuminate\Support\Facades\Artisan::output();
        self::assertSame(0,$status,$json);
        return json_decode($json,true,flags:JSON_THROW_ON_ERROR);
    }

    private function verifyFiles(AggregationRun $run,int $expected): void
    {
        $this->get('/rankings/'.$run->id)->assertOk()->assertSee('テスト出演者B');
        $csv=$this->make($run,'csv');
        $url='/exports/'.$csv->id.'/download';
        $bytes=$this->get($url)->assertOk()->getContent();
        self::assertSame($csv->checksum,hash('sha256',$bytes));
        $this->get($url.'?part=info')->assertOk()->assertSee($run->dataset_fingerprint);
        $records=[];
        foreach (explode("\r\n",trim(substr($bytes,3))) as $line) {
            $row=str_getcsv($line,',','"','');
            if ($row[0]==='個人総合') { $records[]=[$row[2],(int)$row[4]]; }
        }
        self::assertCount(2,$records);
        self::assertContains(['テスト出演者B',$expected],$records);
        self::assertSame($expected+2,array_sum(array_column($records,1)));

        $book=$this->make($run,'xlsx');
        $xlsx=$this->get('/exports/'.$book->id.'/download')->assertOk()->getContent();
        self::assertSame($book->checksum,hash('sha256',$xlsx));
        $path=storage_path("inspect-{$book->id}.zip");
        file_put_contents($path,$xlsx);
        $zip=new \PharData($path);
        try {
            self::assertStringContainsString($run->dataset_fingerprint,$zip['xl/worksheets/sheet2.xml']->getContent());
            $doc=new \DOMDocument();
            self::assertTrue($doc->loadXML($zip['xl/worksheets/sheet1.xml']->getContent(),LIBXML_NONET));
            $xpath=new \DOMXPath($doc);
            $xpath->registerNamespace('x',$doc->documentElement->namespaceURI);
            $actual=[];
            foreach ($xpath->query('//x:row') as $row) {
                $cells=[];
                foreach ($xpath->query('x:c',$row) as $cell) {
                    $cells[$cell->getAttribute('r')[0]]=$cell->textContent;
                }
                if (($cells['A']??'')==='個人総合') { $actual[]=[$cells['C'],(int)$cells['E']]; }
            }
            self::assertSame($records,$actual);
        } finally { unset($zip); \Phar::unlinkArchive($path); }
    }

    public function test_batch_review_repeat_revoke_and_frozen_exports(): void
    {
        $this->isolated(function($f){
            F::insert('member_aliases',['member_id'=>$f['member2'],'alias'=>'架空二','normalized_alias'=>'架空二']);
            $sum=fn($run)=>(int)$run->results()->where('scope','member_total')->sum('total');
            $base=$sum($this->saveRun());
            $batch=$this->ingest('架空二');
            self::assertSame([1,1,1],array_column($batch,'versions_written'));
            $first=$batch[NogiSchedule::SOURCE]['run_id'];
            $id=\App\Models\CollectionRun::findOrFail($first)->sourceRecordVersions()->sole()->evidenceItems()->sole()->candidateLinks()->sole()->candidate_id;
            $url=self::URL.'/'.$id;
            $s=$this->get($url)->assertOk()->viewData('suggestions');
            self::assertSame([$f['member2']],$s['memberIds']);
            self::assertSame([$f['e2']],$s['episodeIds']);
            self::assertSame($base,$sum($this->saveRun()));
            $this->post($url.'/hold',['expected_revision'=>1,'reason'=>'本人出演の根拠を添付',
                'source_class'=>'broadcaster','url'=>'https://example.invalid/episode16',
                'excerpt_or_note'=>'架空番組の当該話に本人が出演'])->assertRedirect();
            $proof=DB::table('candidate_evidence_links')->where('candidate_id',$id)
                ->join('evidence_items','evidence_items.id','=','candidate_evidence_links.evidence_item_id')
                ->where('evidence_kind','appearance')->sole()->evidence_item_id;
            $d=['expected_revision'=>2,'episode_id'=>$f['e2'],'member_id'=>$f['member2'],'type'=>'pending_type','quality'=>'confirmed','basis'=>'drama_scene','evidence_ids'=>[$proof]];
            $this->post($url.'/approve',$this->ticket($url,$d))->assertRedirect($url);
            $a=$this->saveRun();
            self::assertSame($base+1,$sum($a));
            $counts=fn()=>array_map(fn($t)=>DB::table($t)->count(),['source_records','source_record_versions','appearance_candidates','appearances','candidate_evidence_links']);
            $snapshot=$counts();
            $repeat=$this->ingest('架空二');
            self::assertSame([0,0,0],array_column($repeat,'candidates_upserted'));
            $second=$repeat[NogiSchedule::SOURCE]['run_id'];
            self::assertNotSame($first,$second);
            self::assertSame($snapshot,$counts());
            self::assertSame('accepted_confirmed',Candidate::findOrFail($id)->review_status->value);
            $b=$this->saveRun();
            self::assertSame($sum($a),$sum($b));
            self::assertSame($a->dataset_fingerprint,$b->dataset_fingerprint);
            self::assertSame(4,$sum($b));
            $actual=Candidate::findOrFail($id)->appearance_id;
            $this->post('/appearances/'.$actual,['action'=>'revoke','revision'=>1,'confirm'=>'1',
                'reason'=>'出演記録の誤りを確認'])->assertRedirect();
            self::assertTrue(ReviewAction::where('target_type','appearances')->where('target_id',$actual)
                ->where('action','revoke')->exists());
            $corrected=$this->saveRun();
            self::assertSame($base,$sum($corrected));
            self::assertNotSame($b->dataset_fingerprint,$corrected->dataset_fingerprint);
            $this->verifyFiles($corrected,1);
            $this->verifyFiles($b,2);
        });
    }
}
