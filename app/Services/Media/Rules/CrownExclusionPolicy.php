<?php

declare(strict_types=1);

namespace App\Services\Media\Rules;

use App\Models\{Episode, EvidenceItem, Program, ProgramCrown};
use App\Services\Media\GroupGenerationService;
use App\Support\{BroadcastDateTime, MembershipPeriod};
use DateTimeInterface;

/** Crown predicate only; never authorizes an appearance or final aggregation. */
final class CrownExclusionPolicy
{
    public const OFFICIAL = ['group_official','broadcaster','program_official','official_sns','official_video'];

    public static function official(?EvidenceItem $e, string $kind): bool
    {
        return $e !== null && $e->evidence_kind->value === $kind && in_array($e->source_class->value, self::OFFICIAL, true);
    }

    public function evaluate(int $programId, int $episodeId, string|DateTimeInterface $atJst): array
    {
        $at = is_string($atJst) ? MembershipPeriod::utc($atJst) : BroadcastDateTime::formatUtc($atJst);
        $p = Program::query()->with(['crownReviewEvidence','crowns.evidenceItem','crowns.group'])->findOrFail($programId);
        $e = Episode::query()->where('program_id',$programId)->with('crownOverrideEvidence')->findOrFail($episodeId);
        return self::forEpisode($p,$e,$at);
    }

    /** The caller supplies the same program and episode with their review evidence loaded. */
    public static function forEpisode(Program $p,Episode $e,string $at): array
    {
        if ($p->id!==$e->program_id) { throw new \LogicException('PROGRAM_MISMATCH'); }
        if ($e->first_tv_aired_at === null || $e->first_tv_verification->value === 'unknown' || $e->first_tv_evidence_item_id === null || $e->merged_into_episode_id !== null || BroadcastDateTime::formatUtc($e->first_tv_aired_at) !== $at) {
            return self::result(null,'FIRST_AIR_UNRESOLVED');
        }
        return self::decide($p->crown_review_status->value, self::official($p->crownReviewEvidence,'crown'),
            $p->crowns->map(fn($row)=>self::snapshot($row))->all(),$at,$e->crown_override->value,
            self::official($e->crownOverrideEvidence,'crown'),$e->crown_override_evidence_item_id,$p->crown_review_evidence_id);
    }

    public static function snapshot(ProgramCrown $r): array
    {
        return ['id'=>$r->id,'group_id'=>$r->group_id,'member_id'=>$r->member_id,
            'starts_at'=>BroadcastDateTime::formatUtc($r->starts_at),'ends_at'=>$r->ends_at ? BroadcastDateTime::formatUtc($r->ends_at) : null,
            'verification_status'=>$r->verification_status->value,'evidence_item_id'=>$r->evidence_item_id,
            'official'=>self::official($r->evidenceItem,'crown') && ($r->group_id === null || in_array($r->group?->code, GroupGenerationService::GROUP_CODES, true))];
    }

    /** Inputs are canonical UTC snapshots. Each stored owner is an explicit target-crown assertion. */
    public static function decide(string $review, bool $reviewProof, array $crowns, string $at, string $override='inherit', bool $overrideProof=false, ?int $overrideEvidence=null, ?int $reviewEvidence=null): array
    {
        if ($override !== 'inherit') {
            if (!$overrideProof || $overrideEvidence === null) { return self::result(null,'CROWN_OVERRIDE_UNVERIFIED'); }
            if ($override === 'exclude') { return self::result(true,'EPISODE_CROWN_EXCLUDE',[],[$overrideEvidence]); }
            if ($override === 'include' && $review === 'reviewed' && $reviewProof) { return self::result(false,'EPISODE_CROWN_INCLUDE',[],[$overrideEvidence,$reviewEvidence]); }
            return self::result(null,'CROWN_REVIEW_PENDING');
        }
        $owners=[]; $evidence=[]; $pending=false;
        foreach ($crowns as $r) {
            if (!MembershipPeriod::contains($r['starts_at'],$r['ends_at'],$at)) { continue; }
            if ($r['verification_status'] !== 'verified' || !$r['official'] || $r['evidence_item_id'] === null || (($r['group_id'] === null) === ($r['member_id'] === null))) { $pending=true; continue; }
            $owners[]=['crown_id'=>$r['id'],'group_id'=>$r['group_id'],'member_id'=>$r['member_id']];
            $evidence[]=$r['evidence_item_id'];
        }
        if ($owners !== []) { return self::result(true,'TARGET_CROWN',$owners,$evidence); }
        if ($pending) { return self::result(null,'CROWN_PERIOD_PENDING'); }
        if ($review !== 'reviewed' || !$reviewProof) { return self::result(null,'CROWN_REVIEW_PENDING'); }
        return self::result(false,'NON_CROWN',[],[$reviewEvidence]);
    }

    private static function result(?bool $crown,string $reason,array $owners=[],array $evidence=[]): array
    {
        return ['is_crown'=>$crown,'status'=>$crown === null ? 'pending' : ($crown ? 'excluded' : 'non_crown'),
            'reason_code'=>$reason,'owners'=>$owners,'evidence_ids'=>array_values(array_unique(array_filter($evidence,fn($id)=>$id !== null)))];
    }
}
