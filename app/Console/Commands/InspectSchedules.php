<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Media\{ScheduleInspection,HinataSchedule};
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

final class InspectSchedules extends Command
{
    protected $signature='sktv:schedule-check {month} {directory} {--json}';
    protected $description='保存HTMLの構造を一括診断（外部通信・DB書き込みなし）';

    public function handle(ScheduleInspection $inspector): int
    {
        $dir=$this->argument('directory');
        $month=$this->argument('month');
        if (!app()->environment('local','testing') || !preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D',$month)
            || preg_match('~://|^[\\\\/]{2}~',$dir) || !is_dir($dir)) {
            $this->error('YYYY-MM とローカルフォルダを指定してください。');
            return self::INVALID;
        }
        $report=[];
        $ok=true;
        foreach (ScheduleInspection::SOURCES as $code=>$host) {
            $file=$dir.DIRECTORY_SEPARATOR.$code.'.html';
            if ($code==='nogi' && file_exists($dir.DIRECTORY_SEPARATOR.'nogi_rendered.txt')) {
                $file=$dir.DIRECTORY_SEPARATOR.'nogi_rendered.txt';
            }
            if (is_link($file)) { $report[$code]=['error'=>'LINK_REJECTED']; $ok=false; continue; }
            if (!file_exists($file)) { continue; }
            try {
                if (!is_file($file) || !is_readable($file)) { throw new \RuntimeException(); }
                $html=file_get_contents($file,false,null,0,HinataSchedule::MAX+1);
                $r=$inspector->inspect($code,$month,$html);
                $report[$code]=$r;
                if ($r['warnings']) { $ok=false; }
            } catch (\Throwable) {
                $report[$code]=['error'=>'HTML_READ_OR_PARSE_FAILED'];
                $ok=false;
            }
        }
        if (!$report) { $this->error('nogi_rendered.txt / nogi.html / sakura.html / hinata.html のいずれかが必要です。'); return self::INVALID; }
        if ($this->option('json')) {
            $this->output->writeln(json_encode($report,JSON_THROW_ON_ERROR),OutputInterface::OUTPUT_RAW);
        } else {
            $this->info('構造診断のみ。見出し・時刻の数は出演回数ではありません。');
            foreach ($report as $code=>$r) {
                if (isset($r['error'])) { $this->error($code.' '.$r['error']); continue; }
                $n=$r['signals'];
                $this->line("$code  テレビ表記 {$n['tv']} ／ 時刻 {$n['times']} ／ 詳細リンク {$n['links']} ／ 抽出 {$r['preview']}");
                if ($r['warnings']) { $this->warn(implode(', ',$r['warnings'])); }
            }
        }
        return $ok?self::SUCCESS:self::FAILURE;
    }
}
