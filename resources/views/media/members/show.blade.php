@extends('media.layouts.app')
@section('title', 'メンバー詳細')
@section('heading', 'メンバー詳細')
@section('section', 'SC-04 / メンバー・所属')
@section('content')
<div class="mb-4 flex flex-wrap items-center gap-3">
    <a class="text-blue-700 underline" href="{{ route('media.members.index') }}">メンバー一覧</a>
    <a class="rounded-lg bg-[#2468a7] px-4 py-2 text-white" href="{{ route('media.members.edit',$member) }}">メンバー編集</a>
    <a class="rounded-lg border bg-white px-4 py-2 text-blue-700" href="{{ route('media.members.aliases.create',$member) }}">別名登録</a>
</div>
<section class="mb-4 rounded-xl border bg-white p-5">
    <h2 class="text-lg font-bold">{{ $member->canonical_name }}</h2>
    <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2"><div><dt class="text-slate-600">固定ID</dt><dd>{{ $member->id }}</dd></div><div><dt class="text-slate-600">ふりがな</dt><dd>{{ $member->name_kana ?? '未設定' }}</dd></div><div><dt class="text-slate-600">更新バージョン</dt><dd>{{ $member->lock_version }}</dd></div><div><dt class="text-slate-600">更新日時（JST）</dt><dd>{{ \App\Support\BroadcastDateTime::toJst($member->updated_at)->format('Y-m-d H:i:s.u') }}</dd></div></dl>
    <h3 class="mt-4 text-sm font-semibold">備考</h3><p class="whitespace-pre-wrap break-words text-sm">{{ $member->notes ?? '未設定' }}</p>
</section>
<section class="mb-4 rounded-xl border bg-white p-5">
    <h2 class="font-bold">別名一覧</h2><p class="mt-1 text-xs text-slate-600">グループヒントは人物照合の補助情報であり、所属情報ではありません。</p>
    <div class="mt-3 overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50"><tr>@foreach(['別名','正規化別名','グループヒント','操作'] as $h)<th scope="col" class="p-2">{{ $h }}</th>@endforeach</tr></thead><tbody>
    @forelse($member->aliases as $alias)<tr class="border-t"><td class="p-2">{{ $alias->alias }}</td><td class="p-2">{{ $alias->normalized_alias }}</td><td class="p-2">{{ $alias->groupHint?->name ?? 'なし' }}</td><td class="p-2"><a class="text-blue-700 underline" href="{{ route('media.members.aliases.edit',[$member,$alias]) }}">編集</a></td></tr>@empty<tr><td class="p-3" colspan="4">別名は未登録です。</td></tr>@endforelse
    </tbody></table></div>
</section>
<section class="mb-4 rounded-xl border bg-white p-5">
    <h2 class="font-bold">同名・別名衝突候補</h2><p class="mt-1 text-xs text-slate-600">正規化後の完全一致を表示します。本人確定・統合・出演への紐付けは行いません。</p>
    @forelse($collisions as $collision)<div class="mt-3 rounded border border-amber-200 bg-amber-50 p-3 text-sm"><p class="font-semibold">照合キー：{{ $collision['key'] }}</p><p class="mt-1">別の候補ID：@foreach($collision['ids'] as $id)<a class="mr-2 text-blue-700 underline" href="{{ route('media.members.show',$id) }}">ID {{ $id }}</a>@endforeach</p></div>@empty<p class="mt-3 text-sm">完全一致する別人物候補はありません。</p>@endforelse
</section>
<section class="rounded-xl border bg-white p-5">
    <h2 class="font-bold">所属履歴</h2><p class="mt-1 text-xs text-slate-600">開始を含み終了を含まない期間です。未確認の履歴も表示し、在籍や集計対象の確定は行いません。所属の登録・訂正・移籍・卒業は確認画面を経由します。</p>
    <div class="mt-3 flex flex-wrap gap-3"><a class="rounded-lg bg-[#2468a7] px-4 py-2 text-sm text-white" href="{{ route('media.memberships.create',$member) }}">所属履歴登録</a><a class="text-blue-700 underline" href="{{ route('media.memberships.index',['member_id'=>$member->id]) }}">所属履歴管理・日時判定</a></div>
    <div class="mt-3 overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50"><tr>@foreach(['グループ','期別','開始（JST）','終了（JST）','確認状態','出典ID','操作'] as $h)<th scope="col" class="p-2">{{ $h }}</th>@endforeach</tr></thead><tbody>
    @forelse($member->memberships as $membership)<tr class="border-t"><td class="p-2">{{ $membership->group->name }}</td><td class="p-2">{{ $membership->generation?->label ?? '未設定' }}</td><td class="p-2 whitespace-nowrap">{{ \App\Support\BroadcastDateTime::toJst($membership->started_at)->format('Y-m-d H:i:s.u') }}</td><td class="p-2 whitespace-nowrap">{{ $membership->ended_at ? \App\Support\BroadcastDateTime::toJst($membership->ended_at)->format('Y-m-d H:i:s.u') : '終了日時なし' }}</td><td class="p-2">{{ $membership->verification_status->value === 'verified' ? '確認済み' : '未確認' }}</td><td class="p-2">{{ $membership->evidence_item_id ?? 'なし' }}</td><td class="p-2"><a class="text-blue-700 underline" href="{{ route('media.memberships.form',[$member,$membership,'update']) }}">訂正</a> @if($membership->verification_status->value==='verified' && $membership->ended_at===null)<a class="text-blue-700 underline" href="{{ route('media.memberships.form',[$member,$membership,'transfer']) }}">移籍</a> <a class="text-blue-700 underline" href="{{ route('media.memberships.form',[$member,$membership,'graduate']) }}">卒業</a>@endif</td></tr>@empty<tr><td colspan="7" class="p-3">所属履歴は未登録です。</td></tr>@endforelse
    </tbody></table></div>
</section>
@endsection
