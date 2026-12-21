@extends('media.layouts.app')
@section('title','出演候補')
@section('heading','出演候補')
@section('section','SC-02 / 候補一覧')
@section('content')
@php
    $input='mt-1 block w-full rounded-md border border-slate-300 bg-white px-2 py-2 text-sm';
    $date=static fn($at)=>$at?->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s') ?? '未記録';
@endphp
<div class="mb-4 flex flex-wrap items-center justify-between gap-3 text-sm"><p>候補の登録・審査ができます。候補件数は出演回数と異なります。</p><a class="rounded-lg bg-[#2468a7] px-4 py-2 font-bold text-white" href="{{ route('media.candidates.manual') }}">＋ 候補を手動登録</a></div>
<form method="get" action="{{ route('media.candidates.index') }}" class="rounded-xl border border-slate-200 bg-white p-5 text-sm">
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <label class="min-w-0">メンバー・番組の原文<input class="{{ $input }}" type="search" name="q" maxlength="200" placeholder="部分一致" value="{{ $filters['q']??'' }}"></label>
        @foreach(['review_status'=>'候補状態','recheck'=>'再照合','quality'=>'実績の採用品質','group_id'=>'グループ','membership'=>'所属の参照方法','member_id'=>'メンバー','program_id'=>'番組','source_id'=>'収集元','medium'=>'媒体'] as $key=>$label)
            <label class="min-w-0">{{ $label }}
                <select class="{{ $input }}" name="{{ $key }}">
                    @if($key!=='membership')<option value="">すべて</option>@endif
                    @foreach($options[$key] as $id=>$text)
                        <option value="{{ $id }}" @selected((string)($filters[$key]??'')===(string)$id)>{{ $text }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        @foreach(['from'=>'実放送日・開始','to'=>'実放送日・終了'] as $key=>$label)
            <label class="min-w-0">{{ $label }}（JST）<input class="{{ $input }}" type="date" name="{{ $key }}" value="{{ $filters[$key]??'' }}"></label>
        @endforeach
        <label class="min-w-0 sm:col-span-2">候補キー（完全一致）<input class="{{ $input }}" name="candidate_key" maxlength="64" value="{{ $filters['candidate_key']??'' }}"></label>
        <label>表示件数<select class="{{ $input }}" name="per_page">
            @foreach($options['per_page'] as $n=>$text)<option value="{{ $n }}" @selected((int)($filters['per_page']??50)===$n)>{{ $text }}</option>@endforeach
        </select></label>
        <div class="flex items-end gap-4"><button class="rounded-lg bg-[#2468a7] px-5 py-2 font-bold text-white">検索</button>
            <a class="py-2 text-blue-700 underline" href="{{ route('media.candidates.index') }}">条件をクリア</a>
        </div>
    </div>
    <p class="mt-3 text-xs text-slate-600">終了日を含みます。所属の参照方法はグループ指定時のみ有効です。所属候補には初回日時が所属期間内にある未審査の所属履歴も含みます。</p>
</form>
<h2 class="mb-3 mt-6 font-bold">出演候補　{{ number_format($candidates->total()) }} 件</h2>
<div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
<table class="w-full min-w-[960px] text-left text-sm">
    <thead class="bg-slate-100"><tr>
        @foreach(['ID ／ 状態','候補メンバー','番組 ／ 放送回','局別の実開始（JST）／ 原表記','収集元 ／ 根拠','最終操作（JST）'] as $label)
            <th class="p-3">{{ $label }}</th>
        @endforeach
    </tr></thead>
    <tbody>
    @forelse($candidates as $c)
        <tr class="border-t border-slate-200 align-top">
            <td class="whitespace-nowrap p-3">
                <a class="font-bold text-blue-700 underline" href="{{ route('media.candidates.show',$c->id) }}">#{{ $c->id }} 詳細</a>
                <p class="mt-1">{{ $options['review_status'][$c->review_status->value] }}</p>
                @if($c->requires_recheck_at)<strong class="text-amber-800">要再照合</strong>@endif
            </td>
            <td class="max-w-48 break-all p-3">{{ $c->member ? '#'.$c->member_id.' '.$c->member->canonical_name : '未特定' }}
                <p class="text-xs text-slate-600">{{ $c->raw_member_text }}</p>
                @if($c->appearance)<p>{{ $c->appearance->memberMembership?->group?->name }} ／ {{ $options['quality'][$c->appearance->verification_status->value] }}{{ $c->appearance->lifecycle_status->value==='revoked'?'（取消済み）':'' }}</p>@endif
            </td>
            <td class="max-w-56 break-all p-3">{{ $c->episode ? $c->episode->program->canonical_name.' #'.$c->episode_id : '未特定' }}<p class="text-xs text-slate-600">{{ $c->raw_program_text }}</p></td>
            <td class="max-w-64 p-3">
                @forelse(($c->episode?->broadcasts ?? []) as $b)
                    <p>{{ $b->channel->name }}　{{ $date($b->actual_start_at) }}</p>
                @empty 未登録 @endforelse
                <p class="break-all text-xs text-slate-600">{{ $c->raw_schedule_text }}</p>
            </td>
            <td class="max-w-40 break-all p-3">{{ $c->sourceRecord?->sourceDefinition?->code ?? '未紐付け' }}<p>根拠 {{ $c->evidence_links_count }} 件</p></td>
            <td class="p-3">{{ $date($c->latest_action) }}</td>
        </tr>
    @empty
        <tr><td class="p-8 text-center text-slate-600" colspan="6">表示できる候補はありません。未収集の日の出演有無は判断できません。</td></tr>
    @endforelse
    </tbody>
</table>
</div>
<div class="mt-4">{{ $candidates->links() }}</div>
@endsection
