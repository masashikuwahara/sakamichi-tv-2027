@extends('media.layouts.app')
@section('title','音楽歌唱別枠')
@section('heading','音楽歌唱別枠')
@section('section','SC-07 / 歌唱台帳')
@section('content')
@php
    $card='space-y-4 rounded-xl border border-slate-200 bg-white p-5';
    $input='mt-1 block w-full rounded-md border border-slate-300 bg-white p-2';
    $button='inline-block rounded-lg bg-[#2468a7] px-4 py-2 font-bold text-white';
    $link='text-blue-800 underline';
    $quality=\App\Services\Media\CandidateReviewService::QUALITY;
    $date=fn($e)=>$e->first_tv_aired_at?->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s')??'未確定';
@endphp
<div class="space-y-4 text-sm">
<div class="flex flex-wrap items-center justify-between gap-3">
<p>1グループ・1放送回につき1件です。曲数や参加人数は個人出演に加算しません。</p>
<a class="{{ $button }}" href="{{ route('media.music.create') }}">＋ 歌唱を登録</a></div>
<form class="flex flex-wrap items-end gap-4 rounded-xl border border-slate-200 bg-white p-4">
<label>グループ<select name="group" class="{{ $input }}"><option value="">すべて</option>
@foreach($groups as $g)<option value="{{ $g->id }}" @selected(request('group')==(string)$g->id)>{{ $g->name }}</option>@endforeach
</select></label>
<label>状態<select name="status" class="{{ $input }}"><option value="">すべて</option>
<option value="active" @selected(request('status')==='active')>有効</option><option value="revoked" @selected(request('status')==='revoked')>取消済み</option></select></label>
<button class="{{ $button }}">検索</button><a class="{{ $link }} py-2" href="{{ route('media.music.index') }}">条件をクリア</a></form>
<h2 class="font-bold">台帳 {{ $rows->total() }} 件　<span class="font-normal">集計前の記録です。</span></h2>
<div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
<table class="w-full text-left"><thead class="bg-slate-100"><tr>
@foreach(['初回放送（JST）','グループ','番組・内容回','曲数','曲名（歌唱順）','品質・状態'] as $label)
<th class="p-3">{{ $label }}</th>@endforeach
</tr></thead><tbody>
@forelse($rows as $item)
<tr class="border-t border-slate-200 align-top">
<td class="p-3"><a class="{{ $link }}" href="{{ route('media.music.show',$item->id) }}">#{{ $item->id }} 詳細</a><br>{{ $date($item->episode) }}</td>
<td class="p-3 font-bold">{{ $item->group->name }}</td>
<td class="p-3">{{ $item->episode->program->canonical_name }}<br>#{{ $item->episode_id }} {{ $item->episode->episode_no }} {{ $item->episode->title }}</td>
<td class="p-3">{{ $item->songs->count() }}曲</td>
<td class="max-w-xs break-all p-3">@forelse($item->songs as $song)<p>{{ $song->performance_order }}. {{ $song->song_title }}</p>@empty 曲名未登録 @endforelse</td>
<td class="p-3">{{ $quality[$item->verification_status->value] }} ／ {{ $item->lifecycle_status->value==='active'?'有効':'取消済み' }}</td></tr>
@empty<tr><td colspan="6" class="p-8 text-center">該当する歌唱記録はありません。</td></tr>@endforelse
</tbody></table></div>
{{ $rows->links() }}
</div>
@endsection
