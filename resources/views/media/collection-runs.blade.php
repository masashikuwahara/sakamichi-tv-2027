@extends('media.layouts.app')
@section('title','収集実行履歴')
@section('heading',isset($row)?'実行履歴 #'.$row->id:'収集実行履歴')
@section('section','SC-08 / 実行履歴')
@section('content')
@php
    $input='mt-1 block w-full rounded-md border border-slate-300 p-2';
    $date=fn($v)=>$v?->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s')??'—';
    $link='text-blue-800 underline';
    $metrics=['items'=>'取得','versions_written'=>'新版','candidates_upserted'=>'候補作成・更新'];
@endphp
<div class="space-y-4 text-sm">
<div class="flex flex-wrap gap-4">
<a class="{{ $link }}" href="{{ route('media.collectors.index',isset($row)?['source'=>$row->source_definition_id,'month'=>substr($row->period_from,0,7)]:array_intersect_key($f,['source'=>1])) }}">← 収集・カバレッジ</a>
@isset($row)<a class="{{ $link }}" href="{{ route('media.collectors.runs',['source'=>$row->source_definition_id]) }}">同じ収集元の履歴</a>@endisset
</div>
@isset($rows)
<form class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4">
<label class="min-w-0">収集元<select name="source" class="{{ $input }}"><option value="">すべて</option>
@foreach($sources as $s)<option value="{{ $s->id }}" @selected((int)($f['source']??0)===$s->id)>{{ $s->code }}</option>@endforeach
</select></label>
<label>実行状態<select name="status" class="{{ $input }}"><option value="">すべて</option>
@foreach($states as $v=>$label)<option value="{{ $v }}" @selected(($f['status']??'')===$v)>{{ $label }}</option>@endforeach
</select></label>
@foreach(['from'=>'開始日以上','until'=>'終了日未満'] as $k=>$label)
<label>実行開始・{{ $label }}（JST）<input type="date" class="{{ $input }}" name="{{ $k }}" value="{{ $f[$k]??'' }}"></label>
@endforeach
<button class="rounded-lg bg-[#2468a7] px-5 py-2 font-bold text-white">検索</button>
<a class="{{ $link }} py-2" href="{{ route('media.collectors.runs') }}">条件をクリア</a>
</form>
<h2 class="font-bold">実行履歴　{{ $rows->total() }} 件</h2>
@endisset
<div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
<table class="w-full text-left"><thead class="bg-slate-100"><tr>
@foreach(['実行ID・収集元','状態','対象期間（両端含む）','開始・終了（JST）',...array_values($metrics)] as $col)
<th class="p-3">{{ $col }}</th>@endforeach
</tr></thead><tbody>
@forelse($rows??[$row] as $r)
<tr class="border-t border-slate-200 align-top">
<td class="p-3"><a class="{{ $link }}" href="{{ route('media.collectors.detail',$r->id) }}">#{{ $r->id }}</a><br>{{ $r->sourceDefinition->code }}</td>
<td class="p-3 font-bold @if(in_array($r->status->value,['failed','partial'])) text-red-800 @endif">{{ $states[$r->status->value] }}</td>
<td class="p-3">{{ $r->period_from }} ～ {{ $r->period_to }}</td>
<td class="p-3">{{ $date($r->started_at) }}<br>{{ $date($r->finished_at) }}</td>
@foreach($metrics as $key=>$label)<td class="p-3">{{ is_int($r->counts_json[$key]??null)?$r->counts_json[$key]:'—' }}</td>@endforeach
</tr>
@empty<tr><td colspan="7" class="p-8 text-center">該当する実行履歴はありません。</td></tr>@endforelse
</tbody></table></div>
<p>「—」は未記録です。候補の作成・更新件数は出演回数とは異なります。</p>
@isset($rows)
{{ $rows->links() }}
@else
<section class="space-y-2 rounded-xl border border-slate-200 bg-white p-5">
<h2 class="font-bold">実行時の記録</h2>
<p>調査結果　{{ $labels[$row->counts_json['coverage']??'']??'未記録' }}</p>
@if($row->error_message!==null)
<p class="whitespace-pre-wrap break-all text-red-800">エラー　{{ $row->error_message }}</p>
@endif
</section>
<section class="space-y-3 rounded-xl border border-slate-200 bg-white p-5">
<h2 class="font-bold">この実行で保存した版　{{ $versions->total() }} 件</h2>
@if($versions->isNotEmpty())
<p class="text-xs text-slate-600">リンク先は現在の候補詳細です。各版の候補は作成・更新件数と一致しない場合があります。</p>
@endif
@forelse($versions as $v)
<p>記事 #{{ $v->source_record_id }}　 第{{ $v->version_no }}版　{{ $v->version_no===1?'新規':'変更' }} ／ 版ID #{{ $v->id }} ／ {{ $date($v->first_seen_at) }} JST</p>
<div class="flex flex-wrap gap-2 text-sm">
    <span>この版を出典とする候補</span>
    @forelse($v->linkedCandidateIds as $candidateId)
        <a class="{{ $link }}" href="{{ route('media.candidates.show',$candidateId) }}">候補 #{{ $candidateId }}</a>
    @empty
        <span>紐づけなし</span>
    @endforelse
</div>
@empty<p>この実行に紐づく新版はありません。</p>@endforelse
{{ $versions->links() }}
</section>
@endisset
</div>
@endsection
