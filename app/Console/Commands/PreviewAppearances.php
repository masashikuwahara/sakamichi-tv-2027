<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Media\AppearanceAggregator;
use Illuminate\Console\Command;

final class PreviewAppearances extends Command
{
    protected $signature = 'sktv:appearance-preview {from} {until} {--json}';
    protected $description = '出演人回と順位を試算（JST、開始日以上・終了日未満、保存なし）';

    public function handle(AppearanceAggregator $service): int
    {
        if (!app()->environment('local','testing')) {
            $this->error('ローカル環境専用です。');
            return self::FAILURE;
        }
        try {
            $r = $service->preview($this->argument('from'),$this->argument('until'));
        } catch (\InvalidArgumentException|\DomainException $e) {
            $this->error($e->getMessage());
            return self::INVALID;
        }
        if ($this->option('json')) {
            $this->line(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }
        $this->line("試算・保存なし ／ {$r['from']} 以上 {$r['until']} 未満 JST ／ {$r['rule']} ／ {$r['generated_jst']}");
        $this->line('確認済み＋簡易採用。グループ歌唱は別枠。未調査や対象なしは出演ゼロを意味しません。');
        $c = $r['counts'];
        $this->line("期間内の出演実績　対象 {$c['countable']} 人回 ／ 除外 {$c['excluded']} 件 ／ 要確認 {$c['needs_review']} 件");
        $this->line("全期間　初回日時なし（有効実績） {$r['undated_active_all']} 件 ／ 新規・根拠待ち候補 {$r['pending_candidates_all']} 件");
        foreach ($r['complete_days'] as $source=>$days) {
            $this->line("調査完了（該当なしを含む） {$source}  {$days} / {$r['period_days']} 日");
        }
        if (!$r['complete_days']) { $this->line('収集元未登録'); }
        foreach ($r['reasons'] as $reason=>$n) {
            $this->line("対象外・要確認の理由（重複あり） {$reason} {$n}");
        }
        $this->showRows('個人総合',$r['member_total']);
        $this->showRows('グループ合計',$r['group_total']);
        foreach ($r['member_by_group'] as $rows) {
            $this->showRows('出演時所属別　'.$rows[0]['group_label'],$rows);
        }
        return self::SUCCESS;
    }

    private function showRows(string $title,array $rows): void
    {
        $this->line($title);
        if (!$rows) { $this->line('対象実績なし'); return; }
        $this->table(['順位','名称','人回','レギュラー','ゲスト','形態保留','ドラマ内数','確認済','簡易','番組数','内容回数'],
            array_map(static fn($r)=>[$r['rank'],$r['display_name'],$r['total'],$r['regular'],$r['guest'],$r['pending_type'],
                $r['drama'],$r['confirmed'],$r['provisional'],$r['distinct_programs'],$r['distinct_episodes']],$rows));
    }
}
