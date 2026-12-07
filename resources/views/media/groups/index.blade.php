@extends('media.layouts.app')
@section('title', 'グループ管理')
@section('heading', 'グループ管理')
@section('section', 'SC-04 / 基礎マスタ')
@section('content')
<div class="mb-4 flex flex-wrap items-center gap-3">
    <a class="text-blue-700 underline" href="{{ route('media.master.index') }}">マスタ管理ホーム</a>
    <a class="text-blue-700 underline" href="{{ route('media.generations.index') }}">期別管理</a>
    @if (count($missing))
        <a class="rounded-lg bg-[#2468a7] px-4 py-2 text-white" href="{{ route('media.groups.create') }}">欠損グループの復元</a>
    @endif
</div>
<p class="mb-4 text-sm text-slate-600">対象は既定の4グループです。グループコードの変更・物理削除はできません。</p>
<form method="GET" action="{{ route('media.groups.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border bg-white p-4">
    <label class="text-sm">並び順<select class="ml-2 rounded border p-2" name="sort"><option value="code" @selected($sort==='code')>コード</option><option value="name" @selected($sort==='name')>名称</option></select></label>
    <label class="text-sm">表示件数<select class="ml-2 rounded border p-2" name="per_page">@foreach ([20,50,100] as $n)<option value="{{ $n }}" @selected($perPage===$n)>{{ $n }}</option>@endforeach</select></label>
    <button class="rounded bg-[#2468a7] px-4 py-2 text-white">表示</button>
</form>
<div class="overflow-x-auto rounded-xl border bg-white">
<table class="w-full text-left text-sm"><thead class="bg-slate-50"><tr>@foreach (['コード','グループ名','カラー','期別件数','操作'] as $h)<th scope="col" class="p-3">{{ $h }}</th>@endforeach</tr></thead><tbody>
@forelse ($groups as $group)
<tr class="border-t"><td class="p-3">{{ $group->code }}</td><td class="p-3 font-semibold"><a class="text-blue-700 underline" href="{{ route('media.groups.show', $group) }}">{{ $group->name }}</a></td><td class="p-3">{{ $group->color ?? '未設定' }}</td><td class="p-3">{{ $group->generations_count }}</td><td class="p-3"><div class="flex flex-wrap gap-3"><a class="text-blue-700 underline" href="{{ route('media.groups.edit', $group) }}">編集</a><a class="text-blue-700 underline" href="{{ route('media.generations.index', ['group_id'=>$group->id]) }}">期別</a></div></td></tr>
@empty
<tr><td colspan="5" class="p-5">登録された対象グループがありません。</td></tr>
@endforelse
</tbody></table></div>
<div class="mt-4">{{ $groups->links() }}</div>
@endsection
