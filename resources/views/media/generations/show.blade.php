@extends('media.layouts.app')
@section('title', '期別詳細')
@section('heading', '期別詳細')
@section('section', 'SC-04 / 期別管理')
@section('content')
<div class="mb-4 flex flex-wrap gap-4"><a class="text-blue-700 underline" href="{{ route('media.generations.index', ['group_id'=>$generation->group_id]) }}">所属グループの期別一覧</a><a class="text-blue-700 underline" href="{{ route('media.generations.edit', $generation) }}">編集</a></div>
<section class="rounded-xl border bg-white p-5"><h2 class="mb-4 text-xl font-bold">{{ $generation->label }}</h2><dl class="grid gap-3 text-sm sm:grid-cols-[10rem_1fr]">
@foreach(['所属グループ'=>$generation->group->name,'期別コード'=>$generation->generation_code,'表示名'=>$generation->label,'表示順'=>$generation->sort_order] as $key=>$value)<dt class="font-medium text-slate-600">{{ $key }}</dt><dd>{{ $value }}</dd>@endforeach
</dl></section>
@endsection
