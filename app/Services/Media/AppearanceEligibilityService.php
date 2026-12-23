<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{Appearance,Episode,MemberMembership,RuleVersion};
use App\Services\Media\Rules\{CrownExclusionPolicy as Crown,MembershipAtAirTime};
use App\Support\BroadcastDateTime as Time;

final class AppearanceEligibilityService
{
    public const REASONS=[
        'FIRST_AIR_UNKNOWN'=>'初回放送の日時・公式根拠が未確定です。',
        'AIR_NOT_CONFIRMED'=>'初回日時と一致する放送済みの局別実績・根拠を確認してください。',
        'OUTSIDE_PERIOD'=>'初回放送が対象期間外です。',
        'RERUN_OF_OLD_EPISODE'=>'対象年より前の放送回です。再放送では加算しません。',
        'MEMBERSHIP_MISSING'=>'初回時点の確認済み所属がありません。',
        'MEMBERSHIP_AMBIGUOUS'=>'所属の重複または実績に記録された所属との差異があります。',
        'TARGET_CROWN'=>'対象グループまたはメンバーの冠番組です。',
        'CROWN_REVIEW_PENDING'=>'冠番組の審査または公式根拠が不足しています。',
        'ARCHIVAL_ONLY'=>'過去映像・静止画・名前のみのため対象外です。',
        'BASIS_UNRESOLVED'=>'本人の出演内容を確認してください。',
        'DRAMA_UNVERIFIED'=>'ドラマは話別の本人出演確認が必要です。',
        'MUSIC_UNVERIFIED'=>'音楽番組は独立した個人企画を確認してください。グループ歌唱は別枠です。',
        'APPEARANCE_REVOKED'=>'取消済みです。',
        'MERGED'=>'統合済みの旧放送回です。',
        'EVIDENCE_INSUFFICIENT'=>'出演の公式根拠が不足しています。',
        'RULE_UNAVAILABLE'=>'確定ルール2027-v1を確認できません。',
    ];

    public function evaluate(int $appearance_id,array $period,string $rule_version): array
    {
        $a=Appearance::with('evidenceLinks.evidenceItem')->findOrFail($appearance_id);
        $proof=$this->hasProof($a);
        return $this->inspect($a->episode_id,$a->member_id,$a->content_basis->value,$proof,$period,$rule_version,$a);
    }

    private function hasProof(Appearance $a): bool
    {
        return $a->evidenceLinks->contains(fn($l)=>in_array($l->evidence_role->value,['primary','supporting'],true)
            && Crown::official($l->evidenceItem,'appearance'));
    }

    /** For read-only lists and aggregation only. No data lives beyond the current chunk. */
    public function evaluateBatch(iterable $items,array $period,string $rule): array
    {
        $rows=new \Illuminate\Database\Eloquent\Collection($items);
        if ($rows->isEmpty()) { return []; }
        $rows->load(['evidenceLinks.evidenceItem','episode.firstTvEvidence','episode.crownOverrideEvidence',
            'episode.program.crownReviewEvidence','episode.program.crowns.evidenceItem','episode.program.crowns.group',
            'episode.broadcasts.channel','episode.broadcasts.evidenceLinks.evidenceItem']);
        $history=MemberMembership::with('group')->verified()->whereIn('member_id',$rows->pluck('member_id')->unique())
            ->orderBy('id')->get()->groupBy('member_id');
        $version=RuleVersion::where('code',$rule)->first();
        $results=[];
        foreach ($rows as $a) {
            $verified=$history->get($a->member_id) ?? new \Illuminate\Database\Eloquent\Collection();
            $results[$a->id]=$this->decide($a->episode,$a->member_id,$a->content_basis->value,
                $this->hasProof($a),$period,$rule,$a,$version,$verified);
        }
        return $results;
    }

    public function inspect(int $episodeId,int $memberId,string $basis,bool $proof,array $period,
        string $rule='2027-v1',?Appearance $saved=null): array
    {
        $e=Episode::with(['program','firstTvEvidence','broadcasts.channel','broadcasts.evidenceLinks.evidenceItem'])->findOrFail($episodeId);
        return $this->decide($e,$memberId,$basis,$proof,$period,$rule,$saved,RuleVersion::where('code',$rule)->first(),null);
    }

    private function decide(Episode $e,int $memberId,string $basis,bool $proof,array $period,string $rule,
        ?Appearance $saved,?RuleVersion $version,?\Illuminate\Database\Eloquent\Collection $verified): array
    {
        $from=Time::toUtc($period['from']);
        $to=Time::toUtc($period['to']);
        if ($from>=$to) { throw new \InvalidArgumentException('Invalid reporting period'); }
        $at=$e->first_tv_aired_at;
        $genre=($e->genre_override ?? $e->program->default_genre)->value;
        $pending=$excluded=$aired=[];
        $m=null;
        $crown=null;
        if ($rule!=='2027-v1' || !$version?->locked_at ||
            $version->definition_hash!=='ee8ff7989134d629eab35bfc7df93f427cd8c05c97b79101a8d4c419b7f5bf87'
            || hash('sha256',json_encode($version->definition_json,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR))!==$version->definition_hash) {
            $pending[]='RULE_UNAVAILABLE';
        }
        if ($saved?->lifecycle_status->value==='revoked') { $excluded[]='APPEARANCE_REVOKED'; }
        if ($e->merged_into_episode_id) { $excluded[]='MERGED'; }
        if (!$proof) { $pending[]='EVIDENCE_INSUFFICIENT'; }
        if (!$at || $e->first_tv_verification->value==='unknown' || !Crown::official($e->firstTvEvidence,'first_air')) {
            $pending[]='FIRST_AIR_UNKNOWN';
        } else {
            if ($at<$from || $at>=$to || $at<Time::yearBounds(2027)['from']) {
                $excluded[]='OUTSIDE_PERIOD';
                if ($at<Time::yearBounds(2027)['from'] && $e->broadcasts->contains(fn($b)=>$b->broadcast_kind->value==='rerun'
                    && $b->air_status->value==='aired' && $b->actual_start_at>=$from && $b->actual_start_at<$to)) {
                    $excluded[]='RERUN_OF_OLD_EPISODE';
                }
            }
            foreach ($e->broadcasts as $b) {
                if ($b->air_status->value!=='aired' || !$b->actual_start_at || $b->actual_start_at!=$at
                    || !$b->actual_end_at || $b->actual_end_at<=$at || $b->actual_end_at>now('UTC')
                    || !in_array($b->channel->broadcast_type->value,['terrestrial','bs','cs'],true)
                    || in_array($b->broadcast_kind->value,['rerun','delayed'],true)
                    || !$b->evidenceLinks->contains(fn($l)=>$l->evidence_role->value!=='contradicting'
                        && in_array($l->evidenceItem->evidence_kind->value,['broadcast','first_air'],true))) { continue; }
                $aired[]=$b->id;
            }
            if (!$aired) { $pending[]='AIR_NOT_CONFIRMED'; }
            $resolved=$verified===null ? (new MembershipAtAirTime())->resolve($memberId,$at)
                : MembershipAtAirTime::fromVerified($verified,$at);
            $m=$resolved['membership'];
            if ($resolved['status']==='ambiguous' || ($m && $saved && $m->id!==$saved->member_membership_id)) {
                $pending[]='MEMBERSHIP_AMBIGUOUS';
            } elseif (!$m || !in_array($m->group->code,GroupGenerationService::GROUP_CODES,true)) {
                $pending[]='MEMBERSHIP_MISSING';
            }
            $crown=$verified===null ? (new Crown())->evaluate($e->program_id,$e->id,$at)
                : Crown::forEpisode($e->program,$e,Time::formatUtc($at));
            if ($crown['is_crown']===null) { $pending[]='CROWN_REVIEW_PENDING'; }
            elseif ($crown['is_crown']) { $excluded[]='TARGET_CROWN'; }
        }
        if (in_array($basis,['archival_only','still_photo','name_only'],true)) { $excluded[]='ARCHIVAL_ONLY'; }
        elseif ($basis==='unknown') { $pending[]='BASIS_UNRESOLVED'; }
        elseif ($genre==='drama' && $basis!=='drama_scene') { $pending[]='DRAMA_UNVERIFIED'; }
        elseif ($genre==='music' && $basis!=='independent_music_segment') { $pending[]='MUSIC_UNVERIFIED'; }
        // Eager loading and single-row queries can return identical broadcasts in different orders.
        sort($aired,SORT_NUMERIC);
        return [
            'decision'=>$excluded?'excluded':($pending?'needs_review':'countable'),
            'reason_codes'=>array_merge($excluded,$pending),'pending'=>$pending,
            'episode_id'=>$e->id,'member_id'=>$memberId,'rule_version'=>$rule,
            'first_tv_aired_at_jst'=>$at?Time::toJst($at)->format('Y/m/d H:i:s'):null,
            'membership_group_id'=>$m?->group_id,'group_id'=>$m?->group_id,'membership_id'=>$m?->id,
            'group_name'=>$m?->group?->name,'broadcast_ids'=>$aired,'genre'=>$genre,
            'crown'=>$crown['status']??'pending','first_proof'=>$e->first_tv_evidence_item_id,
        ];
    }
}
