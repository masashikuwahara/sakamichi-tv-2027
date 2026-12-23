@extends('media.layouts.app')
@section('title','集計詳細')
@section('section','SC-10 / 実行履歴')
@section('heading','集計 #'.$run->id.'　'.$states[$run->status->value])
@section('content')
<div class="space-y-5 text-sm">
<a class="text-blue-800 underline" href="{{ route('media.aggregations.index') }}">集計・履歴に戻る</a>
@if($run->status->value==='succeeded')
@include('media.reports.summary')
<div class="space-y-3 rounded-xl border border-slate-200 bg-white p-5">
<a class="inline-block font-semibold text-blue-800 underline" href="{{ route('media.aggregations.exports',['run'=>$run->id]) }}">CSV・XLSX出力</a>
<h2 class="font-bold">保存したランキング（全グループの行数）</h2>
@foreach($run->summary_json['result_counts'] as $key=>$n)
<a class="block text-blue-800 underline" href="{{ route('media.rankings.show',['run'=>$run->id,'scope'=>$key]) }}">{{ $labels[$key] }}　{{ $n }} 行</a>
@endforeach
<p class="break-all">入力識別値　{{ $run->dataset_fingerprint }}</p>
<p>個人除外 {{ $run->summary_json['counts']['excluded'] }} 件　歌唱除外 {{ $run->summary_json['music_counts']['excluded'] }} 件　歌唱要確認 {{ $run->summary_json['music_counts']['needs_review'] }} 件</p>
@foreach($run->summary_json['reasons'] as $reason=>$n)
<p>{{ \App\Services\Media\AppearanceEligibilityService::REASONS[$reason]??$reason }}　{{ $n }} 件</p>
@endforeach
</div>
@else
<p>{{ $run->period_from->setTimezone('Asia/Tokyo')->format('Y-m-d') }} 以上 ～ {{ $run->period_to->setTimezone('Asia/Tokyo')->format('Y-m-d') }} 未満（JST）　{{ $run->ruleVersion->code }}</p>
<p>{{ $run->status->value==='failed'?'集計に失敗しました。結果は公開されていません。':'完了後に再読み込みしてください。' }}</p>
@endif
</div>
@endsection
