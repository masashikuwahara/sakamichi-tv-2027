@extends('media.layouts.app')
@section('title', '放送局管理')
@section('heading', '放送局管理')
@section('section', 'SC-06 / 放送局管理')
@section('content')
<div class="mb-4 flex flex-wrap items-center gap-3">
    <a class="text-blue-700 underline" href="{{ route('media.master.index') }}">マスタ管理ホーム</a>
    <a class="rounded-lg bg-[#2468a7] px-4 py-2 text-white" href="{{ route('media.channels.create') }}">放送局新規登録</a>
</div>
<div class="mb-4 grid gap-3 sm:grid-cols-3">
@foreach ($types as $key=>$label)
    <section class="rounded-xl border bg-white p-4"><h2 class="text-sm font-medium">{{ $label }}</h2><p class="mt-2 text-2xl font-bold">{{ $counts[$key] }}<span class="ml-1 text-sm font-normal">局</span></p><p class="text-xs text-slate-600">全登録局数（絞り込み前）</p></section>
@endforeach
</div>
<form method="GET" action="{{ route('media.channels.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border bg-white p-4">
    <label class="text-sm">局名・コード・地域・系列<input name="q" maxlength="150" value="{{ $q }}" class="mt-1 block rounded border p-2" placeholder="検索語"></label>
    <label class="text-sm">放送区分<select name="broadcast_type" class="mt-1 block rounded border p-2"><option value="">すべて</option>@foreach($types as $key=>$label)<option value="{{ $key }}" @selected($type===$key)>{{ $label }}</option>@endforeach</select></label>
    <label class="text-sm">並び順<select name="sort" class="mt-1 block rounded border p-2">@foreach(['code'=>'コード','name'=>'局名','type'=>'放送区分','region'=>'地域','network'=>'系列','id'=>'ID'] as $key=>$label)<option value="{{ $key }}" @selected($sort===$key)>{{ $label }}</option>@endforeach</select></label>
    <label class="text-sm">表示件数<select name="per_page" class="mt-1 block rounded border p-2">@foreach([20,50,100] as $n)<option value="{{ $n }}" @selected($perPage===$n)>{{ $n }}</option>@endforeach</select></label>
    <button class="rounded bg-[#2468a7] px-4 py-2 text-white">検索</button><a class="p-2 text-blue-700 underline" href="{{ route('media.channels.index') }}">解除</a>
</form>
<p class="mb-2 text-sm text-slate-600">検索結果：{{ $channels->total() }}件。放送実績参照件数は全状態の放送行数であり、出演回数ではありません。</p>
<div class="overflow-x-auto rounded-xl border bg-white"><table class="w-full text-left text-sm"><thead class="bg-slate-50"><tr>@foreach(['局名','コード','放送区分','地域','系列','放送実績参照件数','操作'] as $h)<th scope="col" class="p-3">{{ $h }}</th>@endforeach</tr></thead><tbody>
@forelse($channels as $channel)
<tr class="border-t"><td class="p-3 font-semibold"><a class="text-blue-700 underline" href="{{ route('media.channels.show',$channel) }}">{{ $channel->name }}</a></td><td class="p-3">{{ $channel->code }}</td><td class="p-3">{{ $types[$channel->broadcast_type->value] }}</td><td class="p-3">{{ $channel->region ?? '未設定' }}</td><td class="p-3">{{ $channel->network_key ?? '未設定' }}</td><td class="p-3">{{ $channel->broadcasts_count }}</td><td class="p-3"><a class="text-blue-700 underline" href="{{ route('media.channels.edit',$channel) }}">編集</a></td></tr>
@empty
<tr><td colspan="7" class="p-5">該当する放送局はありません。</td></tr>
@endforelse
</tbody></table></div><div class="mt-4">{{ $channels->links() }}</div>
@endsection
