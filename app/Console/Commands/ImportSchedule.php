<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Media\{ScheduleImportService,HinataSchedule,NogiSchedule};
use Illuminate\Console\Command;

final class ImportSchedule extends Command
{
    protected $signature='sktv:schedule-import {source} {month} {file} {--save} {--json}';
    protected $description='保存済み公式予定表を検査。--save 時のみ候補として記録（実通信・実績登録なし）';

    public function handle(ScheduleImportService $service): int
    {
        $file=$this->argument('file');
        $source=$this->argument('source');
        $ext=$source===NogiSchedule::SOURCE?'/\.(?:html?|txt)$/iD':'/\.html?$/iD';
        if (!app()->environment('local','testing') || preg_match('~://|^[\\\\/]{2}~',$file)
            || !preg_match($ext,$file) || is_link($file) || !is_file($file) || !is_readable($file)) {
            $this->error('ローカルに保存した公式月間表を指定してください。');
            return self::INVALID;
        }
        try {
            $html=file_get_contents($file,false,null,0,HinataSchedule::MAX+1);
            $result=$service->import($source,$this->argument('month'),$html,(bool)$this->option('save'));
            if ($this->option('json')) {
                $this->line(json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
            } else {
                $this->line("掲載 {$result['items']} 件 ／ 候補枠 {$result['slots']} 件");
                if ($result['saved']) {
                    $this->info("履歴 #{$result['run_id']}　新版 {$result['versions_written']} 件 ／ 候補作成・更新 {$result['candidates_upserted']} 件");
                    $this->line('部分取得として保存しました。調査完了・出演実績は変更していません。');
                } else {
                    $this->line('試算のみ。DB保存なし。');
                }
            }
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error(preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'IMPORT_FAILED');
            return self::FAILURE;
        }
    }
}
