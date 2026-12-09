@extends('media.layouts.app')
@section('title', '所属履歴管理')
@section('heading', '所属履歴管理')
@section('section', 'SC-04 / メンバー・所属')
@section('content')
<div class="mb-4 flex flex-wrap items-center gap-3">
    <a class="text-blue-700 underline" href="{{ route('media.master.index') }}">マスタ管理ホーム</a>
    <a class="text-blue-700 underline" href="{{ route('media.members.index') }}">メンバー一覧（登録する人物を選択）</a>
    <a class="rounded-lg border bg-white px-4 py-2 text-blue-700" href="{{ route('media.memberships.evidence.create') }}">所属根拠登録・一覧</a>
    @if($selectedMember)<a class="rounded-lg bg-[#2468a7] px-4 py-2 text-white" href="{{ route('media.memberships.create',$selectedMember) }}">所属履歴登録</a>@endif
</div>
<p class="mb-4 text-sm text-slate-600">開始を含み終了を含まない期間です。未確認の区間や空白は、卒業・未所属を確定するものではありません。所属判定は出演の集計可否とは別です。</p>
<form method="GET" action="{{ route('media.memberships.index') }}" class="mb-4 grid gap-3 rounded-xl border bg-white p-4 sm:grid-cols-2 lg:grid-cols-4">
    <label class="block text-sm">メンバーID（任意）<input name="member_id" inputmode="numeric" maxlength="19" class="mt-1 block w-full rounded border p-2" value="{{ $memberId }}"></label>
    <label class="block text-sm">グループ<select name="group_id" class="mt-1 block w-full rounded border p-2"><option value="">すべて</option>@foreach($groups as $g)<option value="{{ $g->id }}" @selected($group===(string)$g->id)>{{ $g->name }}</option>@endforeach</select></label>
    <label class="block text-sm">確認状態<select name="verification_status" class="mt-1 block w-full rounded border p-2"><option value="">すべて</option><option value="verified" @selected($status==='verified')>確認済み</option><option value="pending" @selected($status==='pending')>未確認</option></select></label>
    <label class="block text-sm">所属判定日時（JST・任意）<input name="at" maxlength="26" class="mt-1 block w-full rounded border p-2" placeholder="2027-07-01T00:00" value="{{ $at }}"><span class="text-xs text-slate-600">メンバーIDと併用。全所属履歴から判定。</span></label>
    <div class="flex items-center gap-3"><button class="rounded bg-[#2468a7] px-4 py-2 text-white">表示・日時判定</button><a class="text-blue-700 underline" href="{{ route('media.memberships.index') }}">解除</a></div>
</form>
@if($selectedMember)<p class="mb-3 text-sm">対象：<a class="text-blue-700 underline" href="{{ route('media.members.show',$selectedMember) }}">{{ $selectedMember->canonical_name }}（ID {{ $selectedMember->id }}）</a></p>@endif
@if($resolution!==null)
<section class="mb-4 rounded-xl border bg-white p-4">
    <h2 class="font-bold">日時指定の所属判定</h2><p class="mt-2 text-sm">{{ $at }}（JST）</p>
    @if($resolution['status']==='one_verified_membership')<p class="mt-2 text-sm">確認済み所属1件：{{ $resolution['membership']->group->name }}（所属ID {{ $resolution['membership']->id }}）</p>
    @elseif($resolution['status']==='ambiguous')<p role="alert" class="mt-2 text-amber-800">複数の確認済み所属が該当します。候補ID：{{ implode(', ', $resolution['candidate_ids']) }}</p>
    @else<p class="mt-2 text-sm">有効な確認済み所属なし（未所属確定ではありません）</p>@endif
    <p class="mt-2 text-xs text-slate-600">この結果だけで出演の採用やランキング加算は行いません。</p>
</section>
@endif
<div class="overflow-x-auto rounded-xl border bg-white"><table class="w-full text-left text-sm"><thead class="bg-slate-50"><tr>@foreach(['ID / メンバー','グループ / 期','開始（JST）','終了（JST）','確認状態 / 根拠','操作'] as $h)<th class="p-3" scope="col">{{ $h }}</th>@endforeach</tr></thead><tbody>
@forelse($rows as $row)
<tr class="border-t"><td class="p-3"><p>#{{ $row->id }}</p><a class="text-blue-700 underline" href="{{ route('media.members.show',$row->member) }}">{{ $row->member->canonical_name }}（ID {{ $row->member_id }}）</a></td><td class="p-3">{{ $row->group->name }} / {{ $row->generation?->label ?? '未設定' }}</td><td class="whitespace-nowrap p-3">{{ \App\Support\BroadcastDateTime::toJst($row->started_at)->format('Y-m-d H:i:s.u') }}</td><td class="whitespace-nowrap p-3">{{ $row->ended_at ? \App\Support\BroadcastDateTime::toJst($row->ended_at)->format('Y-m-d H:i:s.u') : '終了日時なし' }}</td><td class="p-3">{{ $row->verification_status->value==='verified' ? '確認済み' : '未確認' }}<p class="text-xs">根拠ID：{{ $row->evidence_item_id ?? 'なし' }}</p></td><td class="p-3"><a class="text-blue-700 underline" href="{{ route('media.memberships.form',[$row->member_id,$row->id,'update']) }}">訂正</a>@if($row->verification_status->value==='verified' && $row->ended_at===null) <a class="text-blue-700 underline" href="{{ route('media.memberships.form',[$row->member_id,$row->id,'transfer']) }}">移籍</a> <a class="text-blue-700 underline" href="{{ route('media.memberships.form',[$row->member_id,$row->id,'graduate']) }}">卒業</a>@endif</td></tr>
@empty<tr><td colspan="6" class="p-5">該当する所属履歴はありません。</td></tr>@endforelse
</tbody></table></div><div class="mt-4">{{ $rows->links() }}</div>
@endsection
