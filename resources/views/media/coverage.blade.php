@extends('media.layouts.app')
@section('title','収集・カバレッジ')
@section('heading','収集・カバレッジ')
@section('section','SC-08 / 収集状況')
@section('content')
@php
    $colors=['complete'=>'bg-emerald-50 text-emerald-900','complete_no_items'=>'bg-blue-50 text-blue-900',
        'partial'=>'bg-amber-50 text-amber-900','failed'=>'bg-red-50 text-red-900',
        'unavailable'=>'bg-violet-50 text-violet-900','not_checked'=>'bg-slate-50 text-slate-600'];
    $link='text-blue-800 underline';
    $input='mt-1 block w-full rounded-md border border-slate-300 p-2';
@endphp
<div class="space-y-5 text-sm">
<div class="flex flex-wrap items-center justify-between gap-3">
<p>参照専用です。ここから収集を実行したり、収集元を有効にしたりすることはできません。</p>
<div class="flex items-center gap-4"><a class="{{ $link }}" href="{{ route('media.source-definitions.index') }}">収集元設定</a>
<a class="rounded-lg bg-[#2468a7] px-4 py-2 font-bold text-white" href="{{ route('media.collectors.runs') }}">実行履歴</a></div></div>
@if($selected)
<form class="flex flex-wrap items-end gap-4 rounded-xl border border-slate-200 bg-white p-4">
<label class="min-w-0">収集元<select name="source" class="{{ $input }}">
@foreach($sources as $s)<option value="{{ $s->id }}" @selected($selected->id===$s->id)>{{ $s->code }}</option>@endforeach
</select></label>
<label>調査月（JST）<input type="month" required name="month" value="{{ $month }}" class="{{ $input }}"></label>
<button class="rounded-lg bg-slate-800 px-5 py-2 font-bold text-white">表示</button>
<a href="{{ route('media.collectors.runs',['source'=>$selected->id]) }}" class="{{ $link }} py-2">この収集元の履歴</a>
<a class="{{ $link }} py-2" href="{{ route('media.collectors.preview',['source'=>$selected->code,'from'=>$month.'-01','to'=>$start->format('Y-m-t')]) }}">補完対象日を確認</a>
</form>
<section class="rounded-xl border border-slate-200 bg-white p-4">
<h2 class="break-all text-base font-bold">{{ $start->format('Y年n月') }}　{{ $selected->code }}</h2>
<div class="my-3 flex flex-wrap gap-2">
@foreach($labels as $status=>$name)
<span class="rounded-md px-3 py-1 {{ $colors[$status] }}">{{ $name }}　<strong>{{ $totals[$status]??0 }}</strong> 日</span>
@endforeach
</div>
<div class="overflow-x-auto"><div class="grid min-w-[580px] grid-cols-7 gap-1">
@foreach(['月','火','水','木','金','土','日'] as $weekday)<div class="py-1 text-center font-bold">{{ $weekday }}</div>@endforeach
@for($n=1;$n<(int)$start->format('N');$n++)<span></span>@endfor
@foreach($days as $date=>$d)
<div class="rounded-md p-2 {{ $colors[$d['status']] }}" title="{{ $d['checked_at_jst']??$date }}">
@if($d['run_id'])
<a class="block underline" href="{{ route('media.collectors.detail',$d['run_id']) }}" aria-label="{{ $date }} {{ $labels[$d['status']] }} 実行 #{{ $d['run_id'] }}">
@endif
<strong>{{ (int)substr($date,8) }}</strong> <span class="text-xs">{{ $labels[$d['status']] }}</span>
@if($d['run_id'])</a>@endif
</div>
@endforeach
</div></div>
<p class="mt-3 text-slate-600">各日は最新の調査結果です。「該当なし」は取得データがなかった日で、実際の出演が0件だったことを示しません。未調査には将来の日付も含みます。</p>
</section>
<div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
<table class="w-full text-left"><thead class="bg-slate-100"><tr>
@foreach(['収集元・種別','設定','最終成功（JST）','最終取得対象日','選択月の未調査','選択月の失敗','管理'] as $label)<th class="p-3">{{ $label }}</th>@endforeach
</tr></thead><tbody>
@foreach($sources as $s)
<tr class="border-t border-slate-200 @if($s->id===$selected->id) bg-blue-50 @endif">
<td class="p-3"><a class="{{ $link }}" href="{{ route('media.collectors.index',['source'=>$s->id,'month'=>$month]) }}">{{ $s->code }}</a> ／ {{ $types[$s->source_type->value] }}
@if($s->notes)<details><summary class="cursor-pointer">備考・利用制限</summary><p class="max-w-md whitespace-pre-wrap break-all">{{ $s->notes }}</p></details>@endif</td>
<td class="p-3">{{ $s->enabled?'有効':'無効' }}</td>
<td class="p-3">{{ $s->last_success?(new \DateTimeImmutable($s->last_success,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Asia/Tokyo'))->format('Y/m/d H:i:s'):'成功履歴なし' }}</td>
<td class="p-3">{{ $s->last_complete??'未取得' }}</td>
<td class="p-3">{{ count($days)-$s->checked }} 日</td><td class="p-3">{{ $s->failures }} 日</td>
<td class="p-3"><a class="{{ $link }}" href="{{ route('media.source-definitions.show',$s->id) }}">詳細</a></td>
</tr>
@endforeach
</tbody></table></div>
@else
<p class="rounded-xl bg-white p-6">登録された収集元はありません。</p>
@endif
</div>
@endsection
