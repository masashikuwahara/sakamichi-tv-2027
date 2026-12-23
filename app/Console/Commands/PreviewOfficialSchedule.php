<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Media\{NogiSchedule,HinataSchedule,SakuraSchedule,SchedulePreviewClient};
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

final class PreviewOfficialSchedule extends Command
{
    protected $signature='sktv:official-preview {source} {month} {--html=} {--live} {--terms-reviewed} {--json}';
    protected $description='乃木坂46・櫻坂46・日向坂46 公開月間表の取得・解析試験（DB保存・有効化なし）';

    public function handle(HinataSchedule $parser,SchedulePreviewClient $client): int
    {
        $path=$this->option('html');
        $month=$this->argument('month');
        $live=$this->option('live');
        $source=$this->argument('source');
        if (!app()->environment('local','testing') || !in_array($source,[NogiSchedule::SOURCE,HinataSchedule::SOURCE,SakuraSchedule::SOURCE],true)
            || ($live && ($source===NogiSchedule::SOURCE || $path!==null || !$this->option('terms-reviewed') || !app()->environment('local')))
            || (!$live && (!$path || $this->option('terms-reviewed')))) {
            $this->error('乃木坂46・櫻坂46・日向坂46の保存HTMLを指定してください。実通信試験には櫻坂46・日向坂46のサイト別承認が必要です。');
            return self::INVALID;
        }
        try {
            HinataSchedule::url($month);
            if ($live) {
                $html=$client->fetchSource($source,$month);
            } else {
                if (preg_match('~://|^[\\\\/]{2}~',$path) || !preg_match($source===NogiSchedule::SOURCE?'/\.(?:html?|txt)$/iD':'/\.html?$/iD',$path)
                    || !is_file($path) || !is_readable($path)) { throw new \InvalidArgumentException('LOCAL_HTML_REQUIRED'); }
                $html=file_get_contents($path,false,null,0,HinataSchedule::MAX+1);
            }
            if ($source===SakuraSchedule::SOURCE) { $parser=new SakuraSchedule(); }
            if ($source===NogiSchedule::SOURCE) { $parser=new NogiSchedule(); }
            $data=$parser->parse($html,$month);
            $data['mode']=$live?'live_preview':'local_html';
            $data['saved']=false;
            $flags=JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR;
            if ($this->option('json')) {
                $this->output->writeln(json_encode($data,$flags),OutputInterface::OUTPUT_RAW);
            } else {
                $this->info('テレビ掲載 '.count($data['items']).' 件 ／ DB保存なし・調査完了判定なし');
                foreach (array_slice($data['items'],0,5) as $row) {
                    $this->output->writeln($row['listing_day'].' '.$row['text'],OutputInterface::OUTPUT_RAW);
                }
                if ($data['warnings']) { $this->warn(json_encode($data['warnings'],$flags)); }
            }
            return $data['warnings']?self::FAILURE:self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error(preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'PREVIEW_FAILED');
            return self::FAILURE;
        }
    }
}
