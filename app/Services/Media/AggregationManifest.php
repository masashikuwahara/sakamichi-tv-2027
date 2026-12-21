<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\AppearanceEvidenceLink;
use Illuminate\Support\Facades\DB;

final class AggregationManifest
{
    public static function canonical(array $value): array
    {
        if (!array_is_list($value)) { ksort($value,SORT_STRING); }
        foreach ($value as $key=>$item) {
            if (is_array($item)) { $value[$key]=self::canonical($item); }
        }
        return $value;
    }

    public static function fingerprint(array $manifest): string
    {
        return hash('sha256',json_encode(self::canonical($manifest),
            JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    }

    private function rows(string $table,string $key,array $ids, string $columns='*'): array
    {
        if (!$ids) { return []; }
        $q=DB::table($table)->whereIntegerInRaw($key,$ids);
        if ($table==='appearance_evidence_links') { $q->whereRaw(AppearanceEvidenceLink::CONNECTED_SQL); }
        return $q->orderBy('id')->get(explode(',',$columns))->map(fn($r)=>(array)$r)->all();
    }

    public function inputs(array $appearances,array $music,string $from,string $until): array
    {
        $data=[];
        $ids=static fn(array $rows,string $key='id')=>array_values(array_unique(array_filter(array_column($rows,$key))));
        $a=$data['appearances']=$this->rows('appearances','id',array_keys($appearances),
            'id,episode_id,member_id,member_membership_id,appearance_type,verification_status,lifecycle_status,content_basis');
        $m=$data['group_performances']=$this->rows('group_performances','id',array_keys($music),
            'id,group_id,episode_id,verification_status,lifecycle_status,evidence_item_id');
        $data['songs']=$this->rows('group_performance_songs','group_performance_id',$ids($m),'id,group_performance_id,song_title,performance_order');
        $e=$data['episodes']=$this->rows('episodes','id',array_merge($ids($a,'episode_id'),$ids($m,'episode_id')),
            'id,program_id,first_tv_aired_at,first_tv_verification,first_tv_evidence_item_id,genre_override,crown_override,crown_override_evidence_item_id,merged_into_episode_id');
        $p=$data['programs']=$this->rows('programs','id',$ids($e,'program_id'),'id,canonical_name,default_genre,crown_review_status,crown_review_evidence_id');
        $c=$data['crowns']=$this->rows('program_crowns','program_id',$ids($p));
        $b=$data['broadcasts']=$this->rows('broadcasts','episode_id',$ids($e),
            'id,episode_id,channel_id,actual_start_at,actual_end_at,air_status,broadcast_kind');
        $data['channels']=$this->rows('channels','id',$ids($b,'channel_id'),'id,code,broadcast_type');
        $bl=$data['broadcast_links']=$this->rows('broadcast_evidence_links','broadcast_id',$ids($b));
        $al=$data['appearance_links']=$this->rows('appearance_evidence_links','appearance_id',$ids($a));
        $data['members']=$this->rows('members','id',$ids($a,'member_id'),'id,canonical_name');
        $mm=$data['memberships']=$this->rows('member_memberships','member_id',$ids($a,'member_id'));
        $data['groups']=$this->rows('groups','id',array_merge($ids($mm,'group_id'),$ids($m,'group_id'),$ids($c,'group_id')),'id,code,name');
        $data['generations']=$this->rows('generations','id',$ids($mm,'generation_id'),'id,group_id,label');
        $proofs=array_merge($ids($e,'first_tv_evidence_item_id'),$ids($e,'crown_override_evidence_item_id'),$ids($p,'crown_review_evidence_id'));
        foreach ([$mm,$m,$c,$bl,$al] as $rows) { $proofs=array_merge($proofs,$ids($rows,'evidence_item_id')); }
        $ev=$data['evidence']=$this->rows('evidence_items','id',$proofs,
            'id,source_record_version_id,url,evidence_kind,source_class,observed_at,published_at,excerpt_or_note');
        $data['versions']=$this->rows('source_record_versions','id',$ids($ev,'source_record_version_id'),
            'id,source_record_id,version_no,content_hash,first_seen_at');
        $data['coverage']=DB::table('coverage_days')->where('target_date_jst','>=',$from)->where('target_date_jst','<',$until)
            ->orderBy('id')->get(['id','source_definition_id','target_date_jst','coverage_status'])->map(fn($r)=>(array)$r)->all();
        $data['pending_ids']=DB::table('appearance_candidates')->whereIn('review_status',['new','awaiting_evidence'])->orderBy('id')->pluck('id')->all();
        return $data;
    }
}
