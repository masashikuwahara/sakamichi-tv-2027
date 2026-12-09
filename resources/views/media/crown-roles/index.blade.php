@extends('media.layouts.app')
@section('title','冠番組・レギュラー管理')
@section('heading','冠番組・レギュラー管理')
@section('section','SC-05 / 番組・冠属性')
@section('content')
<div class="mb-4 flex flex-wrap gap-4 text-sm"><a class="text-blue-700 underline" href="{{ route('media.programs.index') }}">番組一覧</a><a class="text-blue-700 underline" href="{{ route('media.crown-roles.evidence','crown') }}">冠根拠登録・一覧</a><a class="text-blue-700 underline" href="{{ route('media.crown-roles.evidence','role') }}">役割根拠登録・一覧</a></div>
<p class="mb-4 text-sm">未審査は非冠を意味しません。役割情報から実出演は自動生成しません。番組詳細から冠期間・審査・役割を編集できます。</p>
<form method="GET" action="{{ route('media.crown-roles.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border bg-white p-4">
<label class="text-sm">正式番組名<input name="q" maxlength="255" value="{{ $q }}" class="mt-1 block rounded border p-2"></label>
<label class="text-sm">冠審査状態<select name="status" class="mt-1 block rounded border p-2"><option value="">すべて</option><option value="pending" @selected($status==='pending')>未審査</option><option value="reviewed" @selected($status==='reviewed')>審査済み</option></select></label>
<label class="text-sm">表示件数<select name="per_page" class="mt-1 block rounded border p-2">@foreach([20,50,100] as $n)<option value="{{ $n }}" @selected($perPage===$n)>{{ $n }}件</option>@endforeach</select></label><button class="rounded bg-[#2468a7] px-4 py-2 text-white">検索</button><a class="text-blue-700 underline" href="{{ route('media.crown-roles.index') }}">解除</a></form>
<p class="mb-2 text-sm">検索結果：{{ $programs->total() }}件</p>
<div class="overflow-x-auto rounded-xl border bg-white p-4"><table class="w-full text-left text-sm"><thead class="bg-slate-50"><tr>@foreach(['番組ID','正式番組名','冠審査状態','冠期間件数','役割件数','操作'] as $h)<th scope="col" class="p-2">{{ $h }}</th>@endforeach</tr></thead><tbody>
@forelse($programs as $p)<tr class="border-t"><td class="p-2">{{ $p->id }}</td><td class="p-2 break-words"><a class="text-blue-700 underline" href="{{ route('media.programs.show',$p) }}">{{ $p->canonical_name }}</a></td><td class="p-2">{{ $p->crown_review_status->value==='reviewed'?'審査済み':'未審査' }}</td><td class="p-2">{{ $p->crowns_count }}</td><td class="p-2">{{ $p->member_roles_count }}</td><td class="p-2"><a class="text-blue-700 underline" href="{{ route('media.crown-roles.create',[$p,'review']) }}">冠審査</a></td></tr>@empty<tr><td colspan="6" class="p-3">該当番組はありません。</td></tr>@endforelse
</tbody></table><div class="mt-4">{{ $programs->links() }}</div></div>
@endsection
