<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Media\MemberAliasService;
use App\Support\MemberNameNormalizer;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class PreviewHinabaseRoster extends Command
{
    protected $signature = 'sktv:roster-preview {csv}';
    protected $description = 'HINABASEPLUS 公開名簿の照合のみ。登録・所属判定なし';
    private const HEADER = ['group_code','source_id','name','furigana','generation','joined_at','left_at','is_graduated'];

    public function handle(MemberAliasService $service): int
    {
        $path = str_replace('\\', '/', $this->argument('csv'));
        if (!app()->environment('local','testing') || str_contains($path,'://') || str_starts_with($path,'//')
            || is_link($path) || !is_file($path) || !is_readable($path) || filesize($path)>4194304) {
            $this->error('ローカルCSVを確認してください。上限4 MiB');
            return self::INVALID;
        }
        $file = fopen($path,'rb');
        if (fread($file,3)!=="\xEF\xBB\xBF") { rewind($file); }
        $rows = $keys = [];
        $counts = ['nogi'=>0,'sakura'=>0,'hinata'=>0];
        try {
            if (fgetcsv($file,0,',','"','')!==self::HEADER) {
                throw new InvalidArgumentException('ヘッダー不一致。列名付きUTF-8・カンマ区切りで出力してください。');
            }
            $n=1;
            while (($fields=fgetcsv($file,0,',','"',''))!==false) {
                ++$n;
                if ($fields===[null]) { continue; }
                if (count($fields)!==8 || !mb_check_encoding($fields,'UTF-8')
                    || preg_match('/[\p{Cc}\p{Cf}]/u',implode('',$fields))) {
                    throw new InvalidArgumentException("レコード $n の列数・文字コード・制御文字を確認してください。");
                }
                [$g,$id,$name,$kana,$gen,$start,$end,$grad]=$fields;
                $ref="$g#$id";
                if (!isset($counts[$g]) || !preg_match('/^[1-9][0-9]*$/D',$id) || isset($rows[$ref])
                    || in_array($name,['','NULL','\\N'],true) || mb_strlen($name)>100 || mb_strlen($kana)>100) {
                    throw new InvalidArgumentException("レコード $n のグループ・ID重複・氏名を確認してください。");
                }
                $terms=[$name];
                if (!in_array($kana,['','NULL','\\N'],true)) { $terms[]=$kana; }
                foreach ($terms as $term) {
                    $keys[MemberNameNormalizer::normalize($term)][$ref]=true;
                }
                ++$counts[$g];
                $rows[$ref]=[$terms,$gen,$start,$end,$grad];
            }
            if (!$rows || !feof($file)) { throw new InvalidArgumentException('データなし、または読込エラー'); }
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());
            return self::INVALID;
        } finally { fclose($file); }

        $holds=0;
        foreach ($rows as $ref=>[$terms,$gen,$start,$end,$grad]) {
            $flags=$ids=[];
            foreach ($terms as $term) {
                if (count($keys[MemberNameNormalizer::normalize($term)])>1) { $flags['名簿内重複']=true; }
                foreach ($service->candidateMemberIds($term) as $id) { $ids[$id]=true; }
            }
            if ($ids) { $flags['既存候補ID='.implode(',',array_keys($ids))]=true; }
            if ($grad!=='0') { $flags[$grad==='1'?'卒業フラグあり':'卒業区分要確認']=true; }
            if (!in_array($end,['','NULL','\\N'],true)) { $flags['終了情報あり']=true; }
            if (in_array($gen,['','NULL','\\N'],true)) { $flags['期別未確認']=true; }
            if (!$this->validDate($start)) { $flags['開始日未確認']=true; }
            if ($flags) { ++$holds; }
            $this->output->writeln("$ref $terms[0] ".($flags?'保留 '.implode(' ',array_keys($flags)):'根拠確認待ち'),
                \Symfony\Component\Console\Output\OutputInterface::OUTPUT_RAW);
        }
        foreach ($counts as $g=>$count) { $this->line("$g $count 件".($count===0?'（入力なし）':'')); }
        $this->info('入力 '.count($rows)." 件 / 保留 $holds 件 / 根拠確認待ち ".(count($rows)-$holds).' 件 / DB保存なし');
        return self::SUCCESS;
    }

    private function validDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d)?$/D',$value,$m)===1
            && checkdate((int)$m[2],(int)$m[3],(int)$m[1]);
    }
}
