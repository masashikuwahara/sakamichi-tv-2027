@extends('media.layouts.app')
@section('title', 'メンバー管理')
@section('heading', 'メンバー管理')
@section('section', 'SC-04 / メンバー・所属')
@section('content')
<div class="mb-4 flex flex-wrap items-center gap-3">
    <a class="text-blue-700 underline" href="{{ route('media.master.index') }}">マスタ管理ホーム</a>
    <a class="rounded-lg bg-[#2468a7] px-4 py-2 text-white" href="{{ route('media.members.create') }}">メンバー新規登録</a>
</div>
<p class="mb-4 text-sm text-slate-600">同名の人物も別IDで管理します。検索は正規化した氏名・ふりがな・別名の部分一致です。検索結果は本人確認を意味しません。所属期間の状態は閲覧時点（JST）の日時比較であり、未確認の履歴も表示します。</p>
<form method="GET" action="{{ route('media.members.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border bg-white p-4">
    <label class="text-sm">氏名・ふりがな・別名<input name="q" maxlength="100" value="{{ $q }}" class="mt-1 block w-full rounded border p-2" placeholder="検索語"></label>
    <label class="text-sm">所属履歴（過去・未確認を含む）<select name="group_id" class="mt-1 block rounded border p-2"><option value="">すべて</option>@foreach($groups as $group)<option value="{{ $group->id }}" @selected($selected===$group->id)>{{ $group->name }}</option>@endforeach</select></label>
    <label class="text-sm">並び順<select name="sort" class="mt-1 block rounded border p-2">@foreach(['name'=>'氏名','kana'=>'ふりがな','id'=>'ID'] as $k=>$label)<option value="{{ $k }}" @selected($sort===$k)>{{ $label }}</option>@endforeach</select></label>
    <label class="text-sm">表示件数<select name="per_page" class="mt-1 block rounded border p-2">@foreach([20,50,100] as $n)<option value="{{ $n }}" @selected($perPage===$n)>{{ $n }}</option>@endforeach</select></label>
    <button class="rounded bg-[#2468a7] px-4 py-2 text-white">検索</button>
    <a class="text-blue-700 underline" href="{{ route('media.members.index') }}">解除</a>
</form>
<p class="mb-2 text-sm">{{ $members->total() }}件</p>
<div class="overflow-x-auto rounded-xl border bg-white">
<table class="w-full text-left text-sm"><thead class="bg-slate-50"><tr>@foreach(['ID','正式氏名 / ふりがな','所属履歴（全期間）','別名数','操作'] as $h)<th scope="col" class="p-3">{{ $h }}</th>@endforeach</tr></thead><tbody>
@forelse($members as $member)
<tr class="border-t align-top"><td class="p-3">{{ $member->id }}</td><td class="p-3"><a class="font-semibold text-blue-700 underline" href="{{ route('media.members.show',$member) }}">{{ $member->canonical_name }}</a><p class="text-xs text-slate-600">{{ $member->name_kana ?? '未設定' }}</p></td>
<td class="p-3">@forelse($member->memberships as $membership)<p>{{ $membership->group->name }} / {{ $membership->generation?->label ?? '期未設定' }} <span class="text-xs text-slate-600">{{ $membership->verification_status->value === 'verified' ? '確認済み' : '未確認' }} / {{ $membership->started_at > $asOf ? '開始前' : ($membership->ended_at && $membership->ended_at <= $asOf ? '期間終了' : '期間内') }}</span></p><p class="mb-2 text-xs text-slate-600">{{ \App\Support\BroadcastDateTime::toJst($membership->started_at)->format('Y-m-d H:i:s') }} ～ {{ $membership->ended_at ? \App\Support\BroadcastDateTime::toJst($membership->ended_at)->format('Y-m-d H:i:s') : '終了日時なし' }}（JST）</p>@empty<span class="text-slate-500">所属履歴未登録</span>@endforelse</td>
<td class="p-3">{{ $member->aliases_count }}</td><td class="p-3"><a class="text-blue-700 underline" href="{{ route('media.members.edit',$member) }}">編集</a></td></tr>
@empty<tr><td colspan="5" class="p-5">該当するメンバーはありません。</td></tr>@endforelse
</tbody></table></div>
<div class="mt-4">{{ $members->links() }}</div>
@endsection
