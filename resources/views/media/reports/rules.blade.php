@extends('media.layouts.app')
@section('title','集計ルール')
@section('section','SC-10 / ルール版')
@section('heading','集計ルール')
@section('content')
<a class="text-sm text-blue-800 underline" href="{{ route('media.aggregations.index') }}">集計に戻る</a>
@forelse($rules as $rule)
<section class="mt-4 space-y-3 rounded-xl border border-slate-200 bg-white p-5 text-sm">
<h2 class="text-lg font-bold">{{ $rule->code }}　{{ $rule->locked_at?'固定済み':'未固定' }}　使用履歴 {{ $rule->aggregation_runs_count }} 件</h2>
<p>{{ $rule->description }}</p>
<p class="break-all">定義ハッシュ　{{ $rule->definition_hash }}</p>
<pre class="overflow-x-auto rounded-lg bg-slate-50 p-4">{{ json_encode($rule->definition_json,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) }}</pre>
</section>
@empty<p>ルール未登録</p>@endforelse
@endsection
