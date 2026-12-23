<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{AggregationRun,Export};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

final class ExportService
{
    private const LABELS=['member_total'=>'個人総合','member_by_group'=>'出演時所属別','group_total'=>'グループ合計','group_music'=>'グループ歌唱'];

    public function generate(int $aggregation_run_id,string $format): array
    {
        if (!in_array($format,['csv','xlsx'],true)) { throw new \InvalidArgumentException('Invalid format'); }
        $run=AggregationRun::where('status','succeeded')->findOrFail($aggregation_run_id);
        $root=$this->root();
        File::ensureDirectoryExists($root,0700);
        $id=bin2hex(random_bytes(16));
        $stage=$root.'/.tmp-'.$id;
        $dir=$root.'/'.$id;
        if (!mkdir($stage,0700)) { throw new \RuntimeException('Export staging failed'); }
        $published=false;
        try {
            [$rows,$meta]=$this->tables($run);
            if ($format==='csv') {
                $this->csv($stage.'/info.csv',$meta);
                $name='ranking-'.hash_file('sha256',$stage.'/info.csv').'.csv';
                $this->csv($stage.'/'.$name,$rows);
            } else {
                $name='ranking.xlsx';
                (new RankingWorkbook())->write($stage.'/'.$name,$rows,$meta);
            }
            $hash=hash_file('sha256',$stage.'/'.$name);
            if (!$hash || !rename($stage,$dir)) { throw new \RuntimeException('Export publish failed'); }
            $published=true;
            $entry=DB::transaction(function() use ($run,$id,$format,$name,$hash) {
                $item=new Export(['aggregation_run_id'=>$run->id,'file_type'=>$format,
                    'file_path'=>$id.'/'.$name,'checksum'=>$hash]);
                if (!$item->save()) { throw new \RuntimeException('Export audit failed'); }
                return $item;
            });
            return ['export_id'=>$entry->id,'file_path'=>$entry->file_path,'checksum'=>$hash];
        } catch (\Throwable $e) {
            File::deleteDirectory($published?$dir:$stage);
            throw $e;
        }
    }

    private function root(): string
    {
        return storage_path('app/private/'.(app()->environment('testing')?'testing-':'').'sktv-exports');
    }

    public function download(Export $item,bool $metadata): array
    {
        abort_unless($item->aggregationRun()->where('status','succeeded')->exists(),404);
        $type=$item->file_type->value;
        $pattern=$type==='csv'?'ranking-([a-f0-9]{64})\.csv':'ranking\.xlsx';
        abort_unless(preg_match('~\A([a-f0-9]{32})/'.$pattern.'\z~D',$item->file_path,$matches),404);
        abort_if($metadata && $type!=='csv',404);
        $dir=$this->root().'/'.$matches[1];
        $file=$metadata?$dir.'/info.csv':$this->root().'/'.$item->file_path;
        abort_if(is_link($dir) || is_link($file) || !is_file($file) || !is_readable($file),404);
        $bytes=file_get_contents($file);
        abort_unless(is_string($bytes) && hash_equals($metadata?$matches[2]:$item->checksum,hash('sha256',$bytes)),409);
        $name='SKTV_run_'.$item->aggregation_run_id.($metadata?'_info':'_ranking').'.'.$type;
        return [$name,$bytes,$type==='csv'?'text/csv; charset=UTF-8':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
    }

    private function tables(AggregationRun $run): array
    {
        $s=$run->summary_json;
        $context=new RankingContext($run);
        $group=$run->filters_json['group_id']??null;
        $memberIds=$group?array_fill_keys($context->memberIds($group),true):[];
        $rows=[['集計種別','順位','表示名','出演時所属','総回数','レギュラー','ゲスト','形態保留','ドラマ内数','確認済み','簡易採用','番組数','内容回数','出演時の期（個人総合は所属併記）']];
        $meta=[['項目','内容'],['集計ID',$run->id],['開始日（JST・含む）',$s['from']],['終了日（JST・含まない）',$s['until']],
            ['ルール版',$s['rule']],['生成日時（JST）',$run->generated_at->setTimezone('Asia/Tokyo')->format('Y-m-d H:i:s')],
            ['入力識別値',$run->dataset_fingerprint],['採用品質',RankingContext::quality($run->filters_json)],['表示グループ',$run->filters_json['group_name']??'全グループ'],['件数・順位','集計情報の件数は全グループ。表示対象を絞っても保存時の順位・回数を維持'],['採用出演人回',$s['counts']['countable']],
            ['個人除外',$s['counts']['excluded']],['個人要確認',$s['counts']['needs_review']],
            ['歌唱回数',$s['music_counts']['countable']],['歌唱除外',$s['music_counts']['excluded']],['歌唱要確認',$s['music_counts']['needs_review']],
            ['初回日時なし（全期間）',$s['undated_active_all']],['新規・根拠待ち候補（全期間）',$s['pending_candidates_all']],
            ['集計単位','個人は1人×1内容回。歌唱は1グループ×1内容回で個人に加算しません。'],
            ['注意','未調査や対象実績なしは実際の出演ゼロを意味しません。簡易採用には推定を含みます。'],
            ['調査対象日数',$s['period_days']]];
        foreach ($s['complete_days'] as $code=>$days) { $meta[]=['調査完了日数（該当なし含む） '.$code,(int)$days]; }
        foreach ($s['result_counts'] as $scope=>$count) {
            $meta[]=[self::LABELS[$scope].' 保存行数',$count];
            $query=$run->results()->where('scope',$scope);
            if ($scope==='member_by_group') { $query->orderBy('group_id'); }
            $records=$query->orderBy('rank')->orderBy('id')->get();
            if ($records->count()!==$count) { throw new \RuntimeException('Incomplete snapshot'); }
            foreach ($records as $r) {
                if ($group && ($scope==='member_total'?!isset($memberIds[$r->member_id]):$r->group_id!=$group)) {
                    continue;
                }
                $rows[]=[self::LABELS[$scope],$r->rank,$r->display_name,$scope==='member_by_group'?$r->group_label:'',
                    $r->total,$r->regular,$r->guest,$r->pending_type,$r->drama,$r->confirmed,$r->provisional,$r->distinct_programs,$r->distinct_episodes,$context->generation($r)];
            }
        }
        return [$rows,$meta];
    }

    private function csv(string $path,array $rows): void
    {
        $fp=fopen($path,'xb');
        try {
            if (fwrite($fp,"\xEF\xBB\xBF")!==3) { throw new \RuntimeException('CSV write failed'); }
            foreach ($rows as $row) {
                $cells=array_map(static function($v) {
                    if (is_string($v) && preg_match('/\A(?:[\t\r\n]|[\p{Z}\p{C}]*[=+@\-＝＋＠－])/u',$v)) { return "'".$v; }
                    return $v;
                },$row);
                if (fputcsv($fp,$cells,',','"','',"\r\n")===false) { throw new \RuntimeException('CSV write failed'); }
            }
            if (!fflush($fp)) { throw new \RuntimeException('CSV flush failed'); }
        } finally { fclose($fp); }
    }
}
