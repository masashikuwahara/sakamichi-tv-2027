<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{AggregationRun,AggregationResult};

final class RankingContext
{
    public const BOTH=['confirmed','provisional'];
    public readonly array $groups;
    private array $labels=[];
    private array $members=[];

    public static function quality(array $filters): string
    {
        return ($filters['quality']??self::BOTH)===['confirmed']?'確認済みのみ':'確認済み ＋ 簡易採用';
    }

    public static function conditions(array $filters): string
    {
        return self::quality($filters).' ／ 表示：'.($filters['group_name']??'全グループ');
    }

    // Use only the saved decisions and affiliations. Transfers can contribute to two groups.
    public function __construct(AggregationRun $run)
    {
        $manifest=$run->input_manifest_json;
        $inputs=$manifest['inputs'];
        $groups=array_column($inputs['groups'],'name','id');
        $memberships=array_column($inputs['memberships'],null,'id');
        $terms=array_column($inputs['generations'],null,'id');
        $visible=[];
        foreach ($manifest['appearance_decisions'] as $d) {
            if ($d['decision']!=='countable') { continue; }
            $mid=$d['member_id'];
            $gid=$d['group_id'];
            $this->members[$gid][$mid]=true;
            $visible[$gid]=$groups[$gid]??$d['group_name'];
            $term=$terms[$memberships[$d['membership_id']]['generation_id']??0]??null;
            $name=$term && (int)$term['group_id']===(int)$gid?$term['label']:'期未登録';
            $this->labels[$mid][$gid][$name]=true;
            $this->labels[$mid][0][$visible[$gid].' '.$name]=true;
        }
        $this->groups=$visible;
    }

    public function memberIds(int $group): array
    {
        return array_keys($this->members[$group]??[]);
    }

    public function generation(AggregationResult $row): string
    {
        if (!$row->member_id) { return ''; }
        return implode(' ／ ',array_keys($this->labels[$row->member_id][$row->group_id??0]??[])) ?: '期未登録';
    }
}
