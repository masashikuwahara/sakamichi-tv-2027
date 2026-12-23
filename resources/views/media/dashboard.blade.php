@extends('media.layouts.app')
@section('title','ダッシュボード')
@section('section','SC-01 / テレビ出演集計')
@section('heading','ダッシュボード')
@section('content')
@php
    $panel='rounded-xl border border-slate-200 bg-white p-5';
    $link='font-semibold text-blue-800 underline underline-offset-4';
    $pending=$candidates->sum();
    $unavailable=$sources->sum(fn($s)=>$s['counts']['unavailable']??0);
    $labels=['complete'=>'取得済み','complete_no_items'=>'該当なし','partial'=>'部分取得','failed'=>'失敗','unavailable'=>'取得不可','not_checked'=>'未調査'];
@endphp
<div class="space-y-5 text-sm">
<form action="{{ route('media.dashboard.index') }}" class="flex flex-wrap items-end gap-3" method="get">
@foreach(['from'=>['開始日（JST）',$from],'until'=>['終了日（当日を含まない）',$until]] as $key=>[$label,$value])
<label>{{ $label }}<input type="date" class="mt-1 block rounded-lg border border-slate-300 bg-white px-3 py-2" name="{{ $key }}" value="{{ $value }}" min="2027-01-01" required></label>
@endforeach
<button class="rounded-lg bg-blue-800 px-4 py-2 font-bold text-white">期間一致で表示</button>
<a class="{{ $link }} p-2" href="{{ route('media.dashboard.index') }}">最新の集計</a>
<a class="ml-auto rounded-lg border border-blue-800 bg-white px-4 py-2 font-semibold text-blue-800" href="{{ route('media.aggregations.index') }}">集計・実行履歴へ</a>
</form>
<div class="grid gap-4 xl:grid-cols-2">
<section class="rounded-xl bg-[#162b49] p-6 text-white">
<div class="flex flex-wrap items-center justify-between gap-2">
<h2 class="font-semibold text-blue-100">採用済みの出演人回</h2>
@if($run)<a class="rounded-full bg-[#284c76] px-3 py-1 text-xs" href="{{ route('media.aggregations.show',$run->id) }}">集計 #{{ $run->id }}　詳細 →</a>@endif
</div>
@if($total!==null)
<div class="my-4 flex flex-wrap items-baseline gap-2"><strong class="text-4xl tabular-nums">{{ number_format($total) }}</strong>人回</div>
<p class="mb-4">確認済み　{{ number_format($rows->sum('confirmed')) }}　／　簡易採用　{{ number_format($rows->sum('provisional')) }}</p>
@if(!$total)<p class="mb-3">該当データなし。実際の出演がゼロだったことを意味しません。</p>@endif
@else
<p class="my-5 text-2xl font-bold">{{ $run?'出演人回は未集計':'未集計' }}</p>
<p class="mb-4 text-blue-100">{{ $run?'この履歴にはグループ歌唱のみ保存されています。':'指定期間の成功履歴がありません。' }}</p>
@endif
<p class="border-t border-[#435d80] pt-3 text-xs leading-6 text-blue-100">{{ $from }} 以上 ～ {{ $until }} 未満（JST）<br>
@if($run){{ \App\Services\Media\RankingContext::conditions($run->filters_json) }}（この画面は全体）　{{ $run->summary_json['rule'] }}　生成 {{ $run->generated_at->setTimezone('Asia/Tokyo')->format('Y/m/d H:i') }} JST　識別値 {{ substr($run->dataset_fingerprint,0,12) }}@endif</p>
@if($run)<a class="mt-3 inline-block font-semibold underline underline-offset-4" href="{{ route('media.rankings.show',$run->id) }}">保存時のランキングを見る</a>@endif
</section>
<section class="{{ $panel }}">
<h2 class="mb-4 text-base font-bold">出演時の所属別 <span class="text-xs font-normal text-slate-600">／ 人回</span></h2>
@foreach($byGroup as $g)
<div class="my-3 flex items-center gap-3">
<span class="w-24 shrink-0 font-medium">{{ $g['name'] }}</span>
<div class="h-2 grow overflow-hidden rounded-full bg-slate-100">
@if($g['total']!==null && $total)<div class="h-full rounded-full bg-blue-600" style="width:{{ round(100*$g['total']/$total,2) }}%"></div>@endif
</div>
@if($g['total']!==null)
<a class="{{ $link }} w-16 text-right tabular-nums" href="{{ route('media.rankings.show',['run'=>$run->id,'scope'=>$scope,'group'=>$g['id']]) }}">{{ number_format($g['total']) }}</a>
@else<span class="text-xs text-slate-500">{{ $grouped?'該当なし':'未集計' }}</span>@endif
</div>
@endforeach
<p class="mt-4 border-t border-slate-100 pt-3 text-xs text-slate-600">同じ放送回に3人が出演した場合は3人回です。グループ歌唱は別枠です。</p>
</section>
</div>
<h2 class="text-lg font-bold">現在の確認状況 <span class="text-xs font-normal text-slate-500">／ 全期間・保存時の件数とは別に表示</span></h2>
<div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
<section class="{{ $panel }}">
<h3 class="font-semibold">確認待ち候補</h3>
<p class="my-2"><strong class="text-2xl">{{ number_format($pending) }}</strong> 件</p>
@foreach(['new'=>'新規','awaiting_evidence'=>'根拠待ち'] as $key=>$label)
<a class="{{ $link }} mr-2 inline-block text-xs" href="{{ route('media.candidates.index',['review_status'=>$key]) }}">{{ $label }} {{ $candidates[$key]??0 }} 件</a>
@endforeach
</section>
@foreach([['要再照合',$recheck,'候補を見る',route('media.candidates.index',['recheck'=>'yes'])],['収集失敗',$failures,'失敗履歴を見る',route('media.collectors.runs',['status'=>'failed'])],['一部失敗',$partial,'一部失敗を見る',route('media.collectors.runs',['status'=>'partial'])]] as [$label,$n,$action,$url])
<a class="{{ $panel }} hover:border-blue-500" href="{{ $url }}">
<h3 class="font-semibold">{{ $label }}</h3>
<p class="my-2"><strong class="text-2xl {{ $n?'text-amber-800':'' }}">{{ number_format($n) }}</strong> 件</p>
<span class="{{ $link }} text-xs">{{ $action }} →</span>
</a>
@endforeach
</div>
<section class="{{ $panel }}">
<div class="flex flex-wrap items-center justify-between gap-3">
<h2 class="text-base font-bold">収集元別の調査状況</h2>
<a class="{{ $link }}" href="{{ route('media.collectors.index') }}">収集カレンダーへ</a>
</div>
<p class="my-3 text-slate-600">指定期間のうち {{ $today }}（JST）まで　{{ $days }} 日分
@if($days && $sources->isNotEmpty())　／　取得不可 延べ {{ $unavailable }} 日@endif</p>
@if(!$days)<p>対象期間はまだ始まっていません。</p>
@elseif($sources->isEmpty())<p>収集元は未登録です。</p>
@else
<div class="overflow-x-auto">
<table class="w-full whitespace-nowrap text-right tabular-nums">
<thead class="bg-slate-100"><tr><th class="p-3 text-left">収集元</th>
@foreach($labels as $label)<th class="p-3">{{ $label }}</th>@endforeach</tr></thead>
<tbody>
@foreach($sources as $s)
<tr class="border-b border-slate-100"><th class="p-3 text-left">
<a class="{{ $link }}" href="{{ route('media.collectors.index',['source'=>$s['id'],'month'=>$s['month']]) }}">{{ $s['code'] }}</a>
<span class="ml-2 text-xs font-normal text-slate-500">{{ $s['enabled']?'有効':'無効' }}</span></th>
@foreach($labels as $key=>$label)<td class="p-3">{{ $s['counts'][$key]??0 }}</td>@endforeach</tr>
@endforeach
</tbody></table></div>
<p class="mt-3 text-xs text-slate-600">単位は日です。該当なしは調査済み、未調査は記録なしを含みます。出演の有無はこの表だけでは判断できません。</p>
@endif
</section>
</div>
@endsection
