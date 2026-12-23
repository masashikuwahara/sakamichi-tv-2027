<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Media\{ScheduleImportService,HinataSchedule,NogiSchedule,SakuraSchedule};
use Illuminate\Console\Command;

final class ImportScheduleBatch extends Command
{
    protected $signature='sktv:schedule-batch {month} {directory} {--save} {--json}';
    protected $description='3グループの保存済み予定表を一括検査。--save で全件を同時に保存';

    public function handle(ScheduleImportService $service): int
    {
        $dir=$this->argument('directory');
        $month=$this->argument('month');
        if (!app()->environment('local','testing') || !preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D',$month)
            || $dir==='' || str_contains($dir,"://") || str_contains($dir,":\\\\")
            || str_starts_with(str_replace('\\','/',$dir),'//') || is_link($dir) || !is_dir($dir)) {
            $this->error('YYYY-MM とローカルフォルダを指定してください。');
            return self::INVALID;
        }
        $dir=rtrim($dir,'/\\').DIRECTORY_SEPARATOR;
        $files=[NogiSchedule::SOURCE=>'nogi_rendered.txt',SakuraSchedule::SOURCE=>'sakura.html',
            HinataSchedule::SOURCE=>'hinata.html'];
        if (!file_exists($dir.'nogi_rendered.txt') && !is_link($dir.'nogi_rendered.txt')) {
            $files[NogiSchedule::SOURCE]='nogi.html';
        }
        $pages=[];
        $save=(bool)$this->option('save');
        try {
            foreach ($files as $code=>$file) {
                $path=$dir.$file;
                if (is_link($path) || !is_file($path) || !is_readable($path)) {
                    throw new \RuntimeException('LOCAL_FILE_REQUIRED');
                }
                $html=file_get_contents($path,false,null,0,HinataSchedule::MAX+1);
                if (!$html || strlen($html)>HinataSchedule::MAX) { throw new \RuntimeException('INVALID_SIZE'); }
                $pages[$code]=$html;
            }
            $file='一括処理';
            $results=$service->importMany($month,$pages,$save);
        } catch (\Throwable $e) {
            if ($e->getPrevious() && isset($files[$e->getMessage()])) {
                $file=$files[$e->getMessage()];
                $e=$e->getPrevious();
            }
            $reason=preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'IMPORT_FAILED';
            $this->error("$file $reason");
            return self::FAILURE;
        }
        if ($this->option('json')) {
            $this->line(json_encode($results,JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        }
        foreach ($results as $code=>$r) {
            $line="{$files[$code]}　掲載 {$r['items']} 件 ／ 候補枠 {$r['slots']} 件";
            if ($save) { $line.=" ／ 履歴 #{$r['run_id']} ／ 新版 {$r['versions_written']} 件 ／ 候補作成・更新 {$r['candidates_upserted']} 件"; }
            $this->line($line);
        }
        $this->info($save?'3組とも部分取得として保存しました。出演実績・調査完了は変更していません。':'試算のみ。DB保存なし。');
        return self::SUCCESS;
    }
}
