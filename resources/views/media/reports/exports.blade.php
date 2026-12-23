@extends('media.layouts.app')
@section('title','CSV・XLSX出力')
@section('section','SC-10 / 集計・ルール・出力')
@section('heading','CSV・XLSX出力')
@section('content')
<div class="space-y-5 text-sm">
<div class="flex justify-between gap-3">
<a class="text-blue-800 underline" href="{{ route('media.aggregations.index') }}">集計・実行履歴へ</a>
<a class="text-blue-800 underline" href="{{ route('media.rankings.index') }}">ランキングへ</a>
</div>
<section class="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
<h2 class="text-lg font-bold">保存済みのランキングを出力</h2>
@if($runs->isEmpty())
<p>出力できる集計がありません。集計画面で結果を保存してください。</p>
@else
<form action="{{ route('media.aggregations.export-create') }}" method="post" class="flex flex-wrap items-end gap-4">
@csrf
<label class="min-w-0">集計履歴（JST・終了日未満）
<select name="run" required class="mt-1 block max-w-full rounded-lg border border-slate-300 bg-white p-2">
@foreach($runs as $r)
<option value="{{ $r->id }}" @selected($selected===$r->id)>#{{ $r->id }}　{{ $r->period_from->setTimezone('Asia/Tokyo')->format('Y/m/d') }} ～ {{ $r->period_to->setTimezone('Asia/Tokyo')->format('Y/m/d') }}　生成 {{ $r->generated_at->setTimezone('Asia/Tokyo')->format('Y/m/d H:i') }}　{{ \App\Services\Media\RankingContext::conditions($r->filters_json) }}</option>
@endforeach
</select></label>
<button class="rounded-lg bg-blue-800 px-4 py-2 font-bold text-white" name="format" value="xlsx">XLSXを作成</button>
<button class="rounded-lg border border-blue-800 px-4 py-2 font-bold text-blue-800" name="format" value="csv">CSVを作成</button>
</form>
<p class="leading-6 text-slate-600">保存時の表示グループで全種別を出力します。ランキング画面での一時的な絞り込みは適用しません。<br>集計条件と調査進捗は、XLSXでは「集計情報」シート、CSVでは別ファイルです。</p>
@endif
</section>
<h2 class="text-lg font-bold">出力履歴　{{ $items->total() }} 件</h2>
<div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
<table class="w-full whitespace-nowrap text-left">
<thead class="bg-slate-100"><tr>@foreach(['出力ID','集計ID','作成日時（JST）','形式','ダウンロード','保存情報'] as $title)<th class="p-3">{{ $title }}</th>@endforeach</tr></thead>
<tbody>
@forelse($items as $item)
<tr class="border-t border-slate-200"><td class="p-3">#{{ $item->id }}</td>
<td class="p-3"><a class="text-blue-800 underline" href="{{ route('media.aggregations.show',$item->aggregation_run_id) }}">#{{ $item->aggregation_run_id }}</a></td>
<td class="p-3">{{ $item->created_at->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s') }}</td>
<td class="p-3 font-semibold">{{ strtoupper($item->file_type->value) }}</td>
<td class="p-3">
<a class="font-bold text-blue-800 underline" href="{{ route('media.aggregations.download',$item->id) }}">{{ $item->file_type->value==='csv'?'ランキングCSV':'Excelブック' }}</a>
@if($item->file_type->value==='csv')
<a class="ml-4 text-blue-800 underline" href="{{ route('media.aggregations.download',['export'=>$item->id,'part'=>'info']) }}">集計情報CSV</a>
@endif
</td><td class="p-3"><details><summary class="cursor-pointer text-blue-800">保存先・SHA-256</summary>
<p class="mt-2 max-w-xs whitespace-normal break-all font-mono text-xs">{{ $item->file_path }}<br>{{ $item->checksum }}</p>
</details></td></tr>
@empty<tr><td colspan="6" class="p-5 text-center">出力履歴はありません。</td></tr>@endforelse
</tbody></table></div>
{{ $items->links() }}
<p class="text-xs text-slate-600">保存先は storage/app/private/sktv-exports 内です。ダウンロード時にファイルの照合に失敗した場合は再作成してください。</p>
</div>
@endsection
