<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Models\{AggregationResult, AggregationRun, Appearance, AppearanceCandidate, AppearanceEvidenceLink, Broadcast, BroadcastEvidenceLink, CandidateEvidenceLink, Channel, CollectionRun, CoverageDay, Episode, EvidenceItem, Export, Generation, Group, GroupPerformance, GroupPerformanceSong, Member, MemberAlias, MemberMembership, MemberProgramRole, Program, ProgramAlias, ProgramCrown, ReviewAction, RuleVersion, SourceDefinition, SourceRecord, SourceRecordVersion};
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Synthetic data only. The caller must check the test database and open a transaction. */
final class SakamichiRelationGraph
{
    /** @var array<string, list<array{model: Model, input: array}>> */
    public array $rows = [];

    private function add(string $class, array $input): Model
    {
        $model = new $class();
        foreach (array_keys($input) as $attribute) {
            if (!$model->isFillable($attribute)) {
                throw new LogicException($class.' attribute not fillable: '.$attribute);
            }
        }
        $model->fill($input);
        if (!$model->save()) {
            throw new LogicException('Unable to save '.$class);
        }
        $this->rows[$model->getTable()][] = ['model' => $model, 'input' => $input];
        return $model;
    }

    /** A graph is isolated from seeded data and from other graphs by unique keys and IDs. */
    public function build(): array
    {
        $token = bin2hex(random_bytes(8));
        $code = 'rel_'.$token;
        $hash = static fn (string $key): string => hash('sha256', $token.':'.$key);
        $from = '2026-12-31 15:00:00.123456';
        $air = '2027-01-01 01:30:00.654321';
        $to = '2027-02-01 00:00:00.000000';
        $g = $this->add(Group::class, ['code'=>$code, 'name'=>'検証グループ '.$token]);
        $gen = $this->add(Generation::class, ['group_id'=>$g->id, 'generation_code'=>'1', 'label'=>'検証1期']);
        $m = $this->add(Member::class, ['canonical_name'=>'検証メンバー '.$token]);
        $this->add(MemberAlias::class, ['member_id'=>$m->id, 'alias'=>'検証別名A', 'normalized_alias'=>'test_a', 'group_hint_id'=>$g->id]);
        $this->add(MemberAlias::class, ['member_id'=>$m->id, 'alias'=>'検証別名B', 'normalized_alias'=>'test_b']);
        $ch = $this->add(Channel::class, ['code'=>$code, 'name'=>'検証放送局', 'broadcast_type'=>'terrestrial']);
        $src = $this->add(SourceDefinition::class, ['code'=>$code, 'source_type'=>'manual', 'settings_json'=>['synthetic'=>true]]);
        $run = $this->add(CollectionRun::class, ['source_definition_id'=>$src->id, 'period_from'=>'2027-01-01', 'period_to'=>'2027-01-02', 'started_at'=>$from, 'status'=>'succeeded', 'finished_at'=>$air]);
        $record = $this->add(SourceRecord::class, ['source_definition_id'=>$src->id, 'item_key'=>$hash('record'), 'first_seen_at'=>$from, 'last_seen_at'=>$air]);
        $version = $this->add(SourceRecordVersion::class, ['source_record_id'=>$record->id, 'version_no'=>1, 'content_hash'=>$hash('content'), 'normalized_payload'=>['title'=>'検証番組'], 'first_seen_at'=>$from, 'collection_run_id'=>$run->id]);
        $evidence = function (string $kind, ?int $versionId) use ($token, $air): Model {
            return $this->add(EvidenceItem::class, ['source_record_version_id'=>$versionId, 'url'=>'https://example.invalid/'.$token.'/'.$kind, 'evidence_kind'=>$kind, 'source_class'=>'other', 'observed_at'=>$air]);
        };
        $e = $evidence('appearance', $version->id);
        $eFirst = $evidence('first_air', $version->id);
        $eCrown = $evidence('crown', null);
        $membership = $this->add(MemberMembership::class, ['member_id'=>$m->id, 'group_id'=>$g->id, 'generation_id'=>$gen->id, 'started_at'=>$from, 'verification_status'=>'verified', 'evidence_item_id'=>$e->id]);
        $m2 = $this->add(Member::class, ['canonical_name'=>'検証メンバーB '.$token]);
        $this->add(MemberMembership::class, ['member_id'=>$m2->id, 'group_id'=>$g->id, 'started_at'=>$from]);
        $p = $this->add(Program::class, ['canonical_name'=>'検証番組 '.$token, 'default_genre'=>'variety', 'crown_review_status'=>'reviewed', 'crown_review_evidence_id'=>$eCrown->id]);
        $this->add(Program::class, ['canonical_name'=>'未審査番組 '.$token]);
        $this->add(ProgramAlias::class, ['program_id'=>$p->id, 'alias'=>'検証番組別名', 'normalized_alias'=>'rel_alias']);
        $this->add(ProgramCrown::class, ['program_id'=>$p->id, 'group_id'=>$g->id, 'starts_at'=>$from, 'verification_status'=>'verified', 'evidence_item_id'=>$eCrown->id]);
        $this->add(ProgramCrown::class, ['program_id'=>$p->id, 'member_id'=>$m->id, 'starts_at'=>$from]);
        $this->add(MemberProgramRole::class, ['member_id'=>$m->id, 'program_id'=>$p->id, 'role_kind'=>'regular', 'starts_at'=>$from, 'evidence_item_id'=>$e->id]);
        $ep = $this->add(Episode::class, ['program_id'=>$p->id, 'logical_episode_key'=>$hash('episode'), 'first_tv_aired_at'=>$air, 'first_tv_verification'=>'confirmed', 'first_tv_evidence_item_id'=>$eFirst->id, 'crown_override'=>'include', 'crown_override_evidence_item_id'=>$eCrown->id]);
        $merged = $this->add(Episode::class, ['program_id'=>$p->id, 'logical_episode_key'=>$hash('merged'), 'merged_into_episode_id'=>$ep->id]);
        $broadcast = $this->add(Broadcast::class, ['episode_id'=>$ep->id, 'channel_id'=>$ch->id, 'broadcast_key'=>$hash('original'), 'actual_start_at'=>$air, 'air_status'=>'aired', 'broadcast_kind'=>'original']);
        $rerun = $this->add(Broadcast::class, ['episode_id'=>$ep->id, 'channel_id'=>$ch->id, 'broadcast_key'=>$hash('rerun'), 'actual_start_at'=>'2027-01-03 00:00:00.000000', 'air_status'=>'aired', 'broadcast_kind'=>'rerun', 'rerun_of_broadcast_id'=>$broadcast->id]);
        $this->add(BroadcastEvidenceLink::class, ['broadcast_id'=>$broadcast->id, 'evidence_item_id'=>$eFirst->id, 'evidence_role'=>'first_air']);
        $appearance = $this->add(Appearance::class, ['episode_id'=>$ep->id, 'member_id'=>$m->id, 'member_membership_id'=>$membership->id, 'appearance_type'=>'guest', 'verification_status'=>'confirmed', 'content_basis'=>'studio', 'approved_at'=>$air]);
        $candidate = $this->add(AppearanceCandidate::class, ['candidate_key'=>$hash('candidate'), 'source_record_id'=>$record->id, 'member_id'=>$m->id, 'episode_id'=>$ep->id, 'appearance_id'=>$appearance->id, 'review_status'=>'accepted_confirmed', 'content_basis'=>'studio']);
        $this->add(AppearanceCandidate::class, ['candidate_key'=>$hash('unresolved'), 'raw_member_text'=>'未解決']);
        $this->add(CandidateEvidenceLink::class, ['candidate_id'=>$candidate->id, 'evidence_item_id'=>$e->id]);
        $this->add(AppearanceEvidenceLink::class, ['appearance_id'=>$appearance->id, 'evidence_item_id'=>$e->id]);
        $this->add(ReviewAction::class, ['target_type'=>'appearance', 'target_id'=>$appearance->id, 'action'=>'test', 'new_values'=>['id'=>$appearance->id], 'reason'=>'検証用データ']);
        $performance = $this->add(GroupPerformance::class, ['episode_id'=>$ep->id, 'group_id'=>$g->id, 'verification_status'=>'confirmed', 'evidence_item_id'=>$e->id]);
        $this->add(GroupPerformanceSong::class, ['group_performance_id'=>$performance->id, 'song_title'=>'検証曲', 'normalized_song_title'=>'test_song', 'performance_order'=>1]);
        $rule = $this->add(RuleVersion::class, ['code'=>$code, 'definition_json'=>['synthetic'=>true], 'definition_hash'=>$hash('rule')]);
        $agg = $this->add(AggregationRun::class, ['rule_version_id'=>$rule->id, 'period_from'=>$from, 'period_to'=>$to, 'filters_json'=>['synthetic'=>true], 'status'=>'queued']);
        $this->add(AggregationResult::class, ['aggregation_run_id'=>$agg->id, 'result_key'=>'member', 'scope'=>'member_total', 'member_id'=>$m->id, 'display_name'=>'検証メンバー', 'total'=>1, 'guest'=>1, 'confirmed'=>1]);
        $this->add(AggregationResult::class, ['aggregation_run_id'=>$agg->id, 'result_key'=>'group', 'scope'=>'group_total', 'group_id'=>$g->id, 'display_name'=>'検証グループ', 'total'=>1, 'guest'=>1, 'confirmed'=>1]);
        $this->add(AggregationResult::class, ['aggregation_run_id'=>$agg->id, 'result_key'=>'both', 'scope'=>'member_by_group', 'member_id'=>$m->id, 'group_id'=>$g->id, 'display_name'=>'検証メンバー', 'total'=>1, 'guest'=>1, 'confirmed'=>1]);
        $this->add(CoverageDay::class, ['source_definition_id'=>$src->id, 'target_date_jst'=>'2027-01-01', 'coverage_status'=>'complete', 'collection_run_id'=>$run->id]);
        $this->add(CoverageDay::class, ['source_definition_id'=>$src->id, 'target_date_jst'=>'2027-01-02', 'coverage_status'=>'not_checked']);
        $this->add(Export::class, ['aggregation_run_id'=>$agg->id, 'file_type'=>'csv', 'file_path'=>'synthetic/'.$token.'.csv', 'checksum'=>$hash('export')]);
        return compact('g', 'm', 'ep', 'merged', 'broadcast', 'rerun', 'appearance', 'membership', 'candidate', 'e', 'eFirst', 'eCrown');
    }
}
