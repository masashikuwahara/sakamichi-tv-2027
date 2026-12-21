@extends('media.layouts.app')
@section('title','補完対象日の確認')
@section('heading','補完対象日の確認')
@section('section','SC-08 / 収集状況')
@section('content')
@php
    $input='mt-1 block w-full rounded-md border border-slate-300 p-2';
    $card='space-y-4 rounded-xl border border-slate-200 bg-white p-5';
@endphp
<div class="max-w-5xl space-y-4 text-sm">
<a href="{{ route('media.collectors.index') }}" class="text-blue-800 underline">← 収集・カバレッジ</a>
<p>参照専用です。無効な収集元も確認できます。収集の実行・予約・設定変更は行いません。</p>
@if($error)<p role="alert" class="rounded-lg bg-red-50 p-3 text-red-900">{{ $error }}</p>@endif
<form class="{{ $card }}" action="{{ route('media.collectors.preview') }}">
<input type="hidden" name="preview" value="1">
<div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
<label class="min-w-0">収集元<select name="source" required class="{{ $input }}">
<option value="">選択してください</option>
@foreach($sources as $s)
<option value="{{ $s->code }}" @selected(($fields['source']??'')===$s->code)>{{ $s->code }}（{{ $s->enabled?'有効':'無効' }}）</option>
@endforeach
</select></label>
@foreach(['from'=>'開始日','to'=>'終了日'] as $k=>$label)
<label>{{ $label }}（JST）<input class="{{ $input }}" type="date" name="{{ $k }}" value="{{ $fields[$k]??'' }}" required></label>
@endforeach
<label>上限日数（1～31）<input class="{{ $input }}" name="limit" type="number" min="1" max="31" required value="{{ $fields['limit']??'' }}"></label>
</div>
<fieldset class="space-y-2">
<legend class="font-bold">対象状態（複数選択可）</legend>
<div class="flex flex-wrap gap-4">
@foreach($labels as $key=>$label)
<label><input type="checkbox" name="states[]" value="{{ $key }}" @checked(in_array($key,$states,true))> {{ $label }}</label>
@endforeach
</div></fieldset>
<p class="text-slate-600">開始日・終了日を含みます。未来日と取得不可の日は除外します。収集元に上限がある場合は、入力値との小さい方を使います。</p>
<button class="rounded-lg bg-[#2468a7] px-5 py-2 font-bold text-white">対象日を確認</button>
</form>
@if($plan)
<section class="{{ $card }}">
<h2 class="text-lg font-bold">対象 {{ count($plan['days']) }} 日 ／ 上限 {{ $plan['limit'] }} 日</h2>
<p>{{ $plan['source'] }}（{{ $plan['enabled']?'有効':'無効' }}）　{{ $plan['from'] }} ～ {{ $plan['to'] }} ／ 本日 {{ $plan['today'] }} まで</p>
<div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
@forelse($plan['days'] as $day=>$status)
<div class="flex justify-between rounded-lg bg-slate-50 p-3"><strong>{{ $day }}</strong><span>{{ $labels[$status] }}</span></div>
@empty<p>条件に合う対象日はありません。</p>@endforelse
</div>
@if($plan['resume_from'])
<a class="inline-block text-blue-800 underline" href="{{ route('media.collectors.preview',['source'=>$plan['source'],'from'=>$plan['resume_from'],'to'=>$plan['to'],'limit'=>$fields['limit'],'states'=>$states,'preview'=>1]) }}">次の期間を確認（{{ $plan['resume_from'] }} から）</a>
@endif
<p>期間内の取得不可（対象外）　{{ count($plan['unavailable']) }} 日</p>
@if($plan['unavailable'])<p class="break-words text-slate-600">{{ implode('、',$plan['unavailable']) }}</p>@endif
</section>
@endif
</div>
@endsection
