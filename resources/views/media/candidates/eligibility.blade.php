<section class="space-y-2 rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm">
    <h3 class="font-bold">2027年 集計適格性　{{ ['countable'=>'集計対象','excluded'=>'集計対象外','needs_review'=>'確認待ち'][$result['decision']] }}</h3>
    @foreach($result['reason_codes'] as $code)
        <p>{{ \App\Services\Media\AppearanceEligibilityService::REASONS[$code] }} <small>{{ $code }}</small></p>
    @endforeach
    <p>初回（JST） {{ $result['first_tv_aired_at_jst'] ?? '未確認' }} ／ 所属 {{ $result['group_name'] ?? '未確定' }}</p>
    <p>冠判定　{{ ['pending'=>'未確認','excluded'=>'対象冠番組','non_crown'=>'冠除外なし'][$result['crown']] }} ／ 初回の局別実績 {{ count($result['broadcast_ids']) }} 件</p>
    <p class="text-xs">判定ルール {{ $result['rule_version'] }}　集計前の判定です。</p>
</section>
