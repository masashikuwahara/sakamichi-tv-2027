<?php

declare(strict_types=1);

namespace App\Support\Sakamichi;

/** Temporary navigation catalog; canonical route names await the v0.3 route register. */
final class Step3CPreviewNavigation
{
    public const PREVIEW_ROUTE = 'sakamichi.step3c.preview';

    /** @return list<array{key:string,label:string,phase:string,route:?string,description:string}> */
    public static function items(): array
    {
        return [
            ['key' => 'overview', 'label' => 'マスタ管理ホーム', 'phase' => '3-C-01', 'route' => self::PREVIEW_ROUTE, 'description' => 'マスタ管理の共通画面を確認します。'],
            ['key' => 'groups', 'label' => 'グループ・期別管理', 'phase' => '3-C-02', 'route' => null, 'description' => '対象グループと期別情報を管理します。'],
            ['key' => 'members', 'label' => 'メンバー・別名管理', 'phase' => '3-C-03', 'route' => null, 'description' => '本人の識別情報と表記揺れを管理します。'],
            ['key' => 'memberships', 'label' => '所属履歴・移籍・卒業管理', 'phase' => '3-C-04', 'route' => null, 'description' => '放送時点の所属を判定するための履歴を管理します。'],
            ['key' => 'channels', 'label' => '放送局管理', 'phase' => '3-C-05', 'route' => null, 'description' => '地上波・BS・CSの放送局を管理します。'],
            ['key' => 'programs', 'label' => '番組・別名管理', 'phase' => '3-C-06', 'route' => null, 'description' => '番組の同一性、ジャンル、別名を管理します。'],
            ['key' => 'program-roles', 'label' => '冠番組・レギュラー管理', 'phase' => '3-C-07', 'route' => null, 'description' => '冠の根拠・有効期間、レギュラー任命を管理します。'],
            ['key' => 'sources', 'label' => '情報収集元管理', 'phase' => '3-C-08', 'route' => null, 'description' => '許可された収集元の定義を管理します。'],
        ];
    }
}
