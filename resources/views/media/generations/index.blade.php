@extends('media.layouts.app')
@section('title', '期別管理')
@section('heading', '期別管理')
@section('section', 'SC-04 / 基礎マスタ')
@section('content')
<div class="mb-4 flex flex-wrap items-center gap-3"><a class="text-blue-700 underline" href="{{ route('media.master.index') }}">マスタ管理ホーム</a><a class="text-blue-700 underline" href="{{ route('media.groups.index') }}">グループ管理</a><a class="rounded-lg bg-[#2468a7] px-4 py-2 text-white" href="{{ route('media.generations.create', ['group_id'=>$selected]) }}">期別登録</a></div>
<form method="GET" action="{{ route('media.generations.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border bg-white p-4">
<label class="text-sm">グループ<select name="group_id" class="ml-2 rounded border p-2"><option value="">全グループ</option>@foreach($groups as $group)<option value="{{ $group->id }}" @selected($selected===$group->id)>{{ $group->name }}</option>@endforeach</select></label>
<label class="text-sm">並び順<select name="sort" class="ml-2 rounded border p-2"><option value="sort_order" @selected($sort==='sort_order')>表示順</option><option value="label" @selected($sort==='label')>表示名</option></select></label>
<label class="text-sm">表示件数<select name="per_page" class="ml-2 rounded border p-2">@foreach([20,50,100] as $n)<option value="{{ $n }}" @selected($perPage===$n)>{{ $n }}</option>@endforeach</select></label><button class="rounded bg-[#2468a7] px-4 py-2 text-white">表示</button>
</form>
<div class="overflow-x-auto rounded-xl border bg-white"><table class="w-full text-left text-sm"><thead class="bg-slate-50"><tr>@foreach(['グループ','期別コード','表示名','表示順','操作'] as $h)<th scope="col" class="p-3">{{ $h }}</th>@endforeach</tr></thead><tbody>
@forelse($generations as $generation)
<tr class="border-t"><td class="p-3">{{ $generation->group->name }}</td><td class="p-3">{{ $generation->generation_code }}</td><td class="p-3"><a class="text-blue-700 underline" href="{{ route('media.generations.show', $generation) }}">{{ $generation->label }}</a></td><td class="p-3">{{ $generation->sort_order }}</td><td class="p-3"><a class="text-blue-700 underline" href="{{ route('media.generations.edit', $generation) }}">編集</a></td></tr>
@empty<tr><td class="p-5" colspan="5">該当する期別情報はありません。</td></tr>@endforelse
</tbody></table></div><div class="mt-4">{{ $generations->links() }}</div>
@endsection
