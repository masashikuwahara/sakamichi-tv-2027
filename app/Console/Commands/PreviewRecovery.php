<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Media\RecoveryPreview;
use Illuminate\Console\Command;

final class PreviewRecovery extends Command
{
    protected $signature='sktv:recovery-preview {source} {from} {to} {--state=*} {--limit=} {--json}';
    protected $description='補完対象日を確認します（JST・両端含む・読み取り専用）';

    public function handle(RecoveryPreview $preview): int
    {
        if (!app()->environment('local','testing')) {
            $this->error('ローカル環境専用です。');
            return self::FAILURE;
        }
        try {
            $r=$preview->inspect(['source'=>$this->argument('source'),'from'=>$this->argument('from'),
                'to'=>$this->argument('to'),'states'=>$this->option('state'),'limit'=>$this->option('limit')]);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());
            return self::INVALID;
        }
        if ($this->option('json')) {
            $this->line(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }
        $this->line($r['source'].' ／ '.($r['enabled']?'有効':'無効').' ／ 参照専用・実行なし');
        $this->line("JST {$r['from']} ～ {$r['to']} （本日 {$r['today']} まで）");
        $this->line('対象 '.count($r['days']).' 日 ／ 上限 '.$r['limit'].' 日');
        foreach ($r['days'] as $date=>$state) { $this->line($date.'  '.RecoveryPreview::LABELS[$state]); }
        $this->line('次の開始日 '.($r['resume_from']??'なし'));
        $this->line('取得不可（対象外） '.(implode(', ',$r['unavailable'])?:'なし'));
        return self::SUCCESS;
    }
}
