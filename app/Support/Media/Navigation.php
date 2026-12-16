<?php

declare(strict_types=1);

namespace App\Support\Media;

final class Navigation
{
    public const MASTER_ROUTE = 'media.master.index';

    /** Route names are the STEP 3-C supplemental naming convention, not existing routes. */
    public static function areas(): array
    {
        return [
            ['id'=>'SC-01', 'label'=>'ダッシュボード', 'route'=>'media.dashboard.index', 'path'=>'/'],
            ['id'=>'SC-02', 'label'=>'出演候補', 'route'=>'media.candidates.index', 'path'=>'/candidates'],
            ['id'=>'SC-03', 'label'=>'出演実績', 'route'=>'media.appearances.index', 'path'=>'/appearances'],
            ['id'=>'SC-04', 'label'=>'メンバー・所属', 'route'=>'media.members.index', 'path'=>'/members'],
            ['id'=>'SC-05', 'label'=>'番組・冠属性', 'route'=>'media.programs.index', 'path'=>'/programs'],
            ['id'=>'SC-06', 'label'=>'放送回・放送実績', 'route'=>'media.episodes.index', 'path'=>'/episodes'],
            ['id'=>'SC-07', 'label'=>'音楽歌唱別枠', 'route'=>'media.music.index', 'path'=>'/music-performances'],
            ['id'=>'SC-08', 'label'=>'収集・カバレッジ', 'route'=>'media.collectors.index', 'path'=>'/collectors'],
            ['id'=>'SC-09', 'label'=>'ランキング', 'route'=>'media.rankings.index', 'path'=>'/rankings'],
            ['id'=>'SC-10', 'label'=>'集計・ルール・出力', 'route'=>'media.aggregations.index', 'path'=>'/aggregations'],
        ];
    }

    public static function masters(): array
    {
        return [
            ['area'=>'SC-04', 'label'=>'グループ管理', 'route'=>'media.groups.index', 'phase'=>'3-C-02'],
            ['area'=>'SC-04', 'label'=>'期別管理', 'route'=>'media.generations.index', 'phase'=>'3-C-02'],
            ['area'=>'SC-04', 'label'=>'メンバー・別名管理', 'route'=>'media.members.index', 'phase'=>'3-C-03'],
            ['area'=>'SC-04', 'label'=>'所属履歴管理', 'route'=>'media.memberships.index', 'phase'=>'3-C-04'],
            ['area'=>'SC-05', 'label'=>'番組・別名管理', 'route'=>'media.programs.index', 'phase'=>'3-C-06'],
            ['area'=>'SC-05', 'label'=>'冠番組・レギュラー管理', 'route'=>'media.crown-roles.index', 'phase'=>'3-C-07'],
            ['area'=>'SC-06', 'label'=>'放送局管理', 'route'=>'media.channels.index', 'phase'=>'3-C-05'],
            ['area'=>'SC-08', 'label'=>'情報収集元管理', 'route'=>'media.source-definitions.index', 'phase'=>'3-C-08'],
        ];
    }

    /** Route existence alone does not prove that a later subfeature is implemented. */
    public static function masterEnabled(array $item): bool
    {
        // Later phases enable their entries explicitly after their acceptance tests.
        return in_array($item['route'], self::enabledMasterRoutes(), true)
            && in_array($item['phase'], self::enabledMasterPhases(), true)
            && \Illuminate\Support\Facades\Route::has($item['route']);
    }

    public static function enabledMasterRoutes(): array { return ['media.groups.index', 'media.generations.index', 'media.members.index', 'media.memberships.index', 'media.channels.index', 'media.programs.index', 'media.crown-roles.index', 'media.source-definitions.index']; }
    public static function enabledMasterPhases(): array { return ['3-C-02', '3-C-03', '3-C-04', '3-C-05', '3-C-06', '3-C-07', '3-C-08']; }
}
