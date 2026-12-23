@extends('media.layouts.app')
@section('title','集計・実行履歴')
@section('heading','集計・実行履歴')
@section('section','SC-10 / 集計・ルール・出力')
@section('content')
@php
    $fields=old() ?: $fields;
    $input='mt-1 block rounded-lg border border-slate-300 bg-white px-3 py-2';
@endphp
<div class="space-y-6 text-sm">
<form method="post" action="{{ route('media.aggregations.create') }}" class="space-y-5 rounded-xl border border-slate-200 bg-white p-5">
@csrf
<div class="flex flex-wrap justify-between gap-3"><h2 class="text-lg font-bold">新しい集計</h2><a class="inline-block font-semibold text-blue-800 underline" href="{{ route('media.aggregations.exports') }}">CSV・XLSX出力</a>
<a class="text-blue-800 underline" href="{{ route('media.aggregations.rules') }}">ルール版を確認</a></div>
<div class="flex flex-wrap items-end gap-4">
<label>開始日（JST）<input class="{{ $input }}" name="from" type="date" required min="2027-01-01" value="{{ is_string($fields['from']??null)?$fields['from']:'2027-01-01' }}"></label>
<label>終了日（当日を含まない）<input class="{{ $input }}" name="until" type="date" required min="2027-01-02" value="{{ is_string($fields['until']??null)?$fields['until']:'2028-01-01' }}"></label>
<label>ルール版<select class="{{ $input }}" name="rule"><option>2027-v1</option></select></label>
<label>採用品質<select class="{{ $input }}" name="quality">
<option value="both">確認済み ＋ 簡易採用</option>
<option value="confirmed" @selected(($fields['quality']??null)==='confirmed')>確認済みのみ</option>
</select></label>
<label>表示グループ<select class="{{ $input }}" name="group_id"><option value="">全グループ</option>
@foreach($groups as $id=>$name)<option value="{{ $id }}" @selected(($fields['group_id']??null)==$id)>{{ $name }}</option>@endforeach
</select></label>
</div>
<p class="text-slate-600">採用品質を適用して全グループを集計します。グループ指定はランキングの初期表示と出力に適用し、順位と回数は変えません。</p>
<fieldset class="flex flex-wrap gap-4"><legend class="mb-2 font-bold">保存するランキング</legend>
@foreach($labels as $key=>$label)
<label><input type="checkbox" name="scopes[]" value="{{ $key }}" @checked(in_array($key,(array)($fields['scopes']??array_keys($labels)),true))> {{ $label }}</label>
@endforeach
</fieldset>
@if($preview)
<div class="rounded-lg bg-blue-50 p-4 leading-7">
<strong>全種別の試算（未保存）</strong>　対象 {{ $preview['counts']['countable'] }} 人回　歌唱 {{ $preview['music'] }} 回　個人除外 {{ $preview['counts']['excluded'] }} 件　要確認 {{ $preview['counts']['needs_review'] }} 件　全期間の新規・根拠待ち {{ $preview['pending'] }} 件
@foreach($preview['reasons'] as $reason=>$n)
<p>{{ \App\Services\Media\AppearanceEligibilityService::REASONS[$reason]??$reason }}　{{ $n }} 件</p>
@endforeach
<p>全グループ・{{ ($fields['quality']??null)==='confirmed'?'確認済みのみ':'確認済み ＋ 簡易採用' }}　試算期間　{{ $fields['from'] }} 以上 ～ {{ $fields['until'] }} 未満。保存時に再判定します。</p>
</div>
@endif
<div class="flex flex-wrap items-center gap-3">
<button class="rounded-lg border border-blue-800 px-4 py-2 font-bold text-blue-800" name="action" value="preview">試算する</button>
<button class="rounded-lg bg-blue-800 px-4 py-2 font-bold text-white" name="action" value="save">集計して保存</button>
<span class="text-slate-600">保存するたびに新しい履歴が作成されます。</span>
</div>
</form>
<div class="flex justify-between"><h2 class="text-lg font-bold">実行履歴　{{ $runs->total() }} 件</h2><a class="text-blue-800 underline" href="{{ route('media.rankings.index') }}">ランキングへ</a></div>
<div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
<table class="w-full whitespace-nowrap text-left"><thead class="bg-slate-100">
<tr>@foreach(['集計ID','期間（JST・終了日未満）','状態','採用品質・表示条件','全体結果行数','生成日時（JST）','入力識別値（先頭）'] as $h)<th class="p-3">{{ $h }}</th>@endforeach</tr></thead>
<tbody>
@forelse($runs as $r)
<tr class="border-t border-slate-200">
<td class="p-3"><a class="text-blue-800 underline" href="{{ route('media.aggregations.show',$r->id) }}">#{{ $r->id }} 詳細</a></td>
<td class="p-3">{{ $r->period_from->setTimezone('Asia/Tokyo')->format('Y/m/d') }} ～ {{ $r->period_to->setTimezone('Asia/Tokyo')->format('Y/m/d') }}</td>
<td class="p-3">{{ $states[$r->status->value] }}</td>
<td class="p-3">{{ \App\Services\Media\RankingContext::conditions($r->filters_json) }}</td>
<td class="p-3">{{ $r->status->value==='succeeded'?array_sum($r->summary_json['result_counts']):'—' }}</td>
<td class="p-3">{{ $r->generated_at?->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s')??'—' }}</td>
<td class="p-3 font-mono">{{ substr($r->dataset_fingerprint??'—',0,12) }}</td></tr>
@empty<tr><td colspan="7" class="p-6 text-center">まだ集計していません。</td></tr>@endforelse
</tbody></table></div>
{{ $runs->links() }}
</div>
@endsection
