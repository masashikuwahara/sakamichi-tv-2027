<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{Appearance, AppearanceCandidate, RuleVersion, SourceDefinition};
use App\Support\BroadcastDateTime as Time;
use Illuminate\Support\Facades\DB;

final class AppearanceAggregator
{
    private const RULE = '2027-v1';
    private const HASH = 'ee8ff7989134d629eab35bfc7df93f427cd8c05c97b79101a8d4c419b7f5bf87';

    /** JST midnight bounds, exclusive end. No saved run or results. */
    public function preview(string $from, string $until): array
    {
        return $this->calculate($from,$until,false)['preview'];
    }

    public function calculate(string $from, string $until, bool $capture = true, bool $confirmedOnly = false): array
    {
        $period = ['from'=>Time::fromJstBroadcast($from,'00:00'), 'to'=>Time::fromJstBroadcast($until,'00:00')];
        if ($from < '2027-01-01' || $from >= $until) {
            throw new \InvalidArgumentException('2027-01-01以降で開始日より後の終了日を指定してください。');
        }

        return DB::transaction(function () use ($from, $until, $period, $capture, $confirmedOnly) {
            $rule = RuleVersion::where('code',self::RULE)->first();
            if (!$rule?->locked_at || $rule->definition_hash !== self::HASH ||
                hash('sha256',json_encode($rule->definition_json,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)) !== self::HASH) {
                throw new \DomainException('確定ルール2027-v1を検証できません。');
            }
            $service = new AppearanceEligibilityService();
            $decisions = $totals = $groups = $byGroup = $reasons = [];
            $counts = ['countable'=>0,'excluded'=>0,'needs_review'=>0];
            // One appearance per member and episode (unique key). Never join broadcasts into the count.
            $query = Appearance::with(['member:id,canonical_name'])
                ->whereHas('episode',fn($q)=>$q->firstTvBetween($period['from'],$period['to']));
            foreach ($query->lazyById(200)->chunk(200) as $chunk) {
                $items=$chunk->all();
                $batch=$service->evaluateBatch($items,$period,self::RULE);
                foreach ($items as $a) {
                    $d=$batch[$a->id];
                    if (in_array('RULE_UNAVAILABLE',$d['reason_codes'],true)) {
                        throw new \DomainException('集計ルールが無効です。');
                    }
                    if ($confirmedOnly && $d['decision']==='countable' && $a->verification_status->value!=='confirmed') {
                        $d['decision']='filtered';
                        $counts['filtered']??=0;
                    }
                    if ($capture) {
                        sort($d['broadcast_ids'],SORT_NUMERIC);
                        $decisions[$a->id]=$d;
                    }
                    $counts[$d['decision']]++;
                    if ($d['decision'] !== 'countable') {
                        foreach ($d['reason_codes'] as $reason) {
                            $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
                        }
                        continue;
                    }
                    $group = $d['group_id'];
                    $byGroup[$group] ??= [];
                    $this->add($totals,$a,$d,'member_total');
                    $this->add($groups,$a,$d,'group_total');
                    $this->add($byGroup[$group],$a,$d,'member_by_group');
                }
            }
            ksort($byGroup);
            ksort($reasons);
            $sources = SourceDefinition::withCount(['coverageDays as complete_days'=>fn($q)=>$q
                ->where('target_date_jst','>=',$from)->where('target_date_jst','<',$until)
                ->whereIn('coverage_status',['complete','complete_no_items'])])->orderBy('code')->get();
            $preview = [
                'from'=>$from,'until'=>$until,'rule'=>self::RULE,'generated_jst'=>now('Asia/Tokyo')->toIso8601String(),
                'counts'=>$counts,'reasons'=>$reasons,
                'undated_active_all'=>Appearance::active()->whereHas('episode',fn($q)=>$q->whereNull('first_tv_aired_at'))->count(),
                'pending_candidates_all'=>AppearanceCandidate::whereIn('review_status',['new','awaiting_evidence'])->count(),
                'period_days'=>$period['from']->diff($period['to'])->days,
                'complete_days'=>$sources->pluck('complete_days','code')->all(),
                'member_total'=>$this->rank($totals),'group_total'=>$this->rank($groups),
                'member_by_group'=>array_map($this->rank(...),$byGroup),
            ];
            return compact('preview','decisions');
        });
    }

    private function add(array &$rows, Appearance $a, array $d, string $scope): void
    {
        $groupOnly = $scope === 'group_total';
        $id = $groupOnly ? $d['group_id'] : $a->member_id;
        $rows[$id] ??= [
            'scope'=>$scope,'member_id'=>$groupOnly ? null : $a->member_id,
            'group_id'=>$scope === 'member_total' ? null : $d['group_id'],
            'group_label'=>$scope === 'member_total' ? null : $d['group_name'],
            'display_name'=>$groupOnly ? $d['group_name'] : $a->member->canonical_name,
            'total'=>0,'regular'=>0,'guest'=>0,'pending_type'=>0,'drama'=>0,'confirmed'=>0,'provisional'=>0,
        ];
        $row = &$rows[$id];
        $row['total']++;
        $row[$a->appearance_type->value]++;
        $row[$a->verification_status->value]++;
        $row['drama'] += (int)($d['genre'] === 'drama');
        $row['programs'][$a->episode->program_id] = true;
        $row['episodes'][$a->episode_id] = true;
    }

    public function rank(array $rows): array
    {
        usort($rows,static fn($a,$b)=>($b['total'] <=> $a['total'])
            ?: strcmp($a['display_name'],$b['display_name'])
            ?: (($a['member_id'] ?? $a['group_id']) <=> ($b['member_id'] ?? $b['group_id'])));
        $last = null;
        foreach ($rows as $i=>&$row) {
            if ($last !== $row['total']) {
                $rank = $i+1;
                $last = $row['total'];
            }
            $row['rank'] = $rank;
            $row['distinct_programs'] = count($row['programs']);
            $row['distinct_episodes'] = count($row['episodes']);
            unset($row['programs'],$row['episodes']);
        }
        return $rows;
    }
}
