@if($episode->first_tv_verification->value === 'unknown' || !$episode->first_tv_evidence_item_id || !$episode->first_tv_aired_at)
    <span class="rounded bg-amber-50 px-2 py-1 text-amber-900">未確認・集計保留</span>
@else
    <span class="rounded bg-blue-50 px-2 py-1 text-blue-900">{{ $options['first_tv_verification'][$episode->first_tv_verification->value] }}</span>
@endif
