@extends('media.layouts.app')
@section('title', 'グループ詳細')
@section('heading', 'グループ詳細')
@section('section', 'SC-04 / グループ管理')
@section('content')
<div class="mb-4 flex flex-wrap gap-4"><a class="text-blue-700 underline" href="{{ route('media.groups.index') }}">一覧へ</a><a class="text-blue-700 underline" href="{{ route('media.groups.edit', $group) }}">編集</a><a class="text-blue-700 underline" href="{{ route('media.generations.index', ['group_id'=>$group->id]) }}">期別管理</a></div>
<section class="rounded-xl border bg-white p-5"><h2 class="mb-4 text-xl font-bold">{{ $group->name }}</h2>
<dl class="grid gap-3 sm:grid-cols-[10rem_1fr] text-sm">
@foreach (['コード'=>$group->code,'カラー'=>$group->color,'活動開始（JST）'=>$group->active_from ? \App\Support\BroadcastDateTime::toJst($group->active_from)->format('Y-m-d H:i:s.u') : null,'活動終了（JST・含まない）'=>$group->active_to ? \App\Support\BroadcastDateTime::toJst($group->active_to)->format('Y-m-d H:i:s.u') : null,'期別件数'=>$group->generations_count,'備考'=>$group->notes] as $key=>$value)
<dt class="font-medium text-slate-600">{{ $key }}</dt><dd class="whitespace-pre-wrap break-words">{{ $value ?? '未設定' }}</dd>
@endforeach
</dl></section>
@endsection
