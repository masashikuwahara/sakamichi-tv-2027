@extends('media.layouts.app')
@section('title', '番組管理')
@section('heading', '番組管理')
@section('section', 'SC-05 / 番組・冠属性')
@section('content')
<div class="mb-4 flex flex-wrap items-center gap-3">
    <a class="text-blue-700 underline" href="{{ route('media.master.index') }}">マスタ管理ホーム</a>
    <a class="rounded-lg bg-[#2468a7] px-4 py-2 text-white" href="{{ route('media.programs.create') }}">番組新規登録</a>
</div>
<p class="mb-4 text-sm text-slate-600">正式番組名・別名の正規化部分一致検索です。同名でも別IDで管理します。検索結果は番組の同一性を確定するものではありません。冠未審査は非冠を意味しません。</p>
<form method="GET" action="{{ route('media.programs.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border bg-white p-4">
    <label class="text-sm">番組名・別名<input name="q" maxlength="255" value="{{ $q }}" class="mt-1 block w-full rounded border p-2" placeholder="検索語"></label>
    <label class="text-sm">標準ジャンル<select name="default_genre" class="mt-1 block rounded border p-2"><option value="">すべて</option>@foreach($genres as $k=>$label)<option value="{{ $k }}" @selected($genre===$k)>{{ $label }}</option>@endforeach</select></label>
    <label class="text-sm">冠審査状態<select name="crown_review_status" class="mt-1 block rounded border p-2"><option value="">すべて</option>@foreach($reviews as $k=>$label)<option value="{{ $k }}" @selected($review===$k)>{{ $label }}</option>@endforeach</select></label>
    <label class="text-sm">並び順<select name="sort" class="mt-1 block rounded border p-2">@foreach(['name'=>'番組名','genre'=>'ジャンル','review'=>'冠審査状態','id'=>'ID'] as $k=>$label)<option value="{{ $k }}" @selected($sort===$k)>{{ $label }}</option>@endforeach</select></label>
    <label class="text-sm">表示件数<select name="per_page" class="mt-1 block rounded border p-2">@foreach([20,50,100] as $n)<option value="{{ $n }}" @selected($perPage===$n)>{{ $n }}</option>@endforeach</select></label>
    <button class="rounded bg-[#2468a7] px-4 py-2 text-white">検索</button>
    <a class="text-blue-700 underline" href="{{ route('media.programs.index') }}">解除</a>
</form>
<p class="mb-2 text-sm">検索結果：{{ $programs->total() }}件</p>
<div class="overflow-x-auto rounded-xl border bg-white"><table class="w-full text-left text-sm"><thead class="bg-slate-50"><tr>@foreach(['ID','正式番組名','標準ジャンル','冠審査状態','別名数','放送回数','操作'] as $h)<th scope="col" class="p-3">{{ $h }}</th>@endforeach</tr></thead><tbody>
@forelse($programs as $program)
<tr class="border-t"><td class="p-3">{{ $program->id }}</td><td class="p-3"><a class="font-semibold text-blue-700 underline" href="{{ route('media.programs.show',$program) }}">{{ $program->canonical_name }}</a></td><td class="p-3">{{ $genres[$program->default_genre->value] }}</td><td class="p-3">{{ $reviews[$program->crown_review_status->value] }}</td><td class="p-3">{{ $program->aliases_count }}</td><td class="p-3">{{ $program->episodes_count }}</td><td class="p-3"><a class="text-blue-700 underline" href="{{ route('media.programs.edit',$program) }}">編集</a></td></tr>
@empty<tr><td colspan="7" class="p-5">該当する番組はありません。</td></tr>@endforelse
</tbody></table></div>
<p class="mt-2 text-xs text-slate-600">放送回数は登録済み内容回の件数であり、出演回数ではありません。</p>
<div class="mt-4">{{ $programs->links() }}</div>
@endsection
