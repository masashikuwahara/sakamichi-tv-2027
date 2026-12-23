@extends('media.layouts.app')
@section('title','ランキング')
@section('section','SC-09 / 保存済みの集計')
@section('heading','ランキング')
@section('content')
<div class="space-y-4 text-sm">
<form class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4" action="{{ route('media.rankings.index') }}" method="get">
<label>開始日（JST）<input class="mt-1 block rounded-lg border border-slate-300 p-2" type="date" name="from" value="{{ $v['from']??'' }}"></label>
<label>終了日（当日を含まない）<input class="mt-1 block rounded-lg border border-slate-300 p-2" type="date" name="until" value="{{ $v['until']??'' }}"></label>
<button class="rounded-lg bg-blue-800 px-4 py-2 font-bold text-white">期間一致で検索</button>
<a class="p-2 text-blue-800 underline" href="{{ route('media.rankings.index') }}">最新の集計</a>
<a class="ml-auto p-2 text-blue-800 underline" href="{{ route('media.aggregations.index') }}">集計・実行履歴へ</a>
</form>
@if(!$run)
<p class="rounded-xl border border-slate-200 bg-white p-8 text-center">{{ isset($v['from'])?'指定期間の保存結果がありません。':'成功した集計はまだありません。' }}</p>
@else
<form class="flex flex-wrap items-center gap-3" action="{{ route('media.rankings.index') }}">
<label for="run">保存履歴</label>
<select class="min-w-0 max-w-full rounded-lg border border-slate-300 bg-white p-2" id="run" name="run">
@foreach($history as $r)
<option value="{{ $r->id }}" @selected($run->id===$r->id)>#{{ $r->id }}　{{ $r->period_from->setTimezone('Asia/Tokyo')->format('Y/m/d') }} ～ {{ $r->period_to->setTimezone('Asia/Tokyo')->format('Y/m/d') }} 未満　生成 {{ $r->generated_at->setTimezone('Asia/Tokyo')->format('Y/m/d H:i') }}　{{ \App\Services\Media\RankingContext::conditions($r->filters_json) }}</option>
@endforeach
</select>
<button class="rounded-lg border border-blue-800 bg-white px-3 py-2 text-blue-800">履歴を開く</button>
<a class="inline-block font-semibold text-blue-800 underline" href="{{ route('media.aggregations.exports',['run'=>$run->id]) }}">CSV・XLSX出力</a>
<a class="text-blue-800 underline" href="{{ route('media.aggregations.show',$run->id) }}">集計詳細</a>
</form>
@if($stale)<p class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-amber-950">集計後に入力が変わりました。保存時の結果を表示しています。最新の順位を確認するには再集計してください。</p>@endif
@include('media.reports.summary')
<nav class="flex flex-wrap gap-2" aria-label="集計種別">
@foreach($available as $key=>$label)
<a class="rounded-lg px-4 py-2 font-bold {{ $scope===$key?'bg-blue-800 text-white':'border border-slate-200 bg-white text-blue-900' }}" href="{{ route('media.rankings.show',['run'=>$run->id,'scope'=>$key]) }}">{{ $label }}</a>
@endforeach
</nav>
<div class="flex flex-wrap items-center gap-3">
<strong>{{ $available[$scope] }}　{{ $rows->total() }} 件</strong>
@if($groups->isNotEmpty())
<form action="{{ route('media.rankings.show',$run->id) }}">
<input name="scope" type="hidden" value="{{ $scope }}">
<select aria-label="グループ" name="group" class="rounded-lg border border-slate-300 bg-white p-2"><option value="">全グループ</option>
@foreach($groups as $id=>$name)<option value="{{ $id }}" @selected(($v['group']??null)==$id)>{{ $name }}</option>@endforeach
</select> <button class="text-blue-800 underline">絞り込む</button></form>
@endif
<span class="ml-auto text-xs text-slate-600">@if($scope==='member_total')出演時の所属で絞り、総回数は全所属分を表示します。@endif 同数は同順位。絞り込み後も保存時の順位を表示します。</span>
</div>
@php($music=$scope==='group_music')
<div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
<table class="w-full whitespace-nowrap text-right tabular-nums">
<thead class="bg-slate-100"><tr><th class="p-3">順位</th><th class="p-3 text-left">{{ str_starts_with($scope,'member')?'メンバー':'グループ' }}</th>
@if($scope==='member_by_group')<th class="p-3 text-left">出演時所属</th>@endif
@if(str_starts_with($scope,'member'))<th class="p-3 text-left">{{ $scope==='member_total'?'出演時所属・期':'期' }}</th>@endif
<th class="p-3">{{ $music?'歌唱回数':'総回数' }}</th>
@unless($music)<th class="p-3">レギュラー</th><th class="p-3">ゲスト</th><th class="p-3">形態保留</th><th class="p-3">ドラマ内数</th>@endunless
<th class="p-3">確認済み</th><th class="p-3">簡易採用</th><th class="p-3">番組数</th><th class="p-3">内容回数</th></tr></thead>
<tbody>
@forelse($rows as $row)
<tr class="border-t border-slate-200 hover:bg-blue-50"><td class="p-3 font-bold">{{ $row->rank }} 位</td><th class="p-3 text-left">{{ $row->display_name }}</th>
@if($scope==='member_by_group')<td class="p-3 text-left">{{ $row->group_label }}</td>@endif
@if($row->member_id)<td class="p-3 text-left">{{ $context->generation($row) }}</td>@endif
<td class="p-3 text-lg font-bold text-blue-800">{{ $row->total }}</td>
@unless($music)
@foreach(['regular','guest','pending_type','drama'] as $key)<td class="p-3">{{ $row->$key }}</td>@endforeach
@endunless
@foreach(['confirmed','provisional','distinct_programs','distinct_episodes'] as $key)<td class="p-3">{{ $row->$key }}</td>@endforeach
</tr>
@empty<tr><td class="p-6 text-center" colspan="{{ $music?7:($scope==='member_by_group'?13:($scope==='member_total'?12:11)) }}">対象となる保存済みの行はありません。</td></tr>@endforelse
</tbody></table>
</div>
{{ $rows->links() }}
@endif
</div>
@endsection
