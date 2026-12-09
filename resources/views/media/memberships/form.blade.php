@extends('media.layouts.app')
@section('title', $label)
@section('heading', $label)
@section('section', 'SC-04 / メンバー・所属')
@section('content')
@php
    $field = function ($key,$default='') { $v=old($key,$default); return is_scalar($v) ? (string)$v : ''; };
    $oldForm = session()->hasOldInput();
    $parentVersion = $oldForm ? $field('expected_lock_version') : $member->lock_version;
    $rowVersion = $oldForm ? $field('expected_membership_lock_version') : $membership?->lock_version;
    $normal = in_array($operation,['create','update'],true);
    $groupNeeded = $normal || $operation==='transfer';
    $jst = fn($dt) => $dt ? \App\Support\BroadcastDateTime::toJst($dt)->format('Y-m-d\TH:i:s.u') : '';
    $groupValue = $field('group_id',$normal ? $membership?->group_id : null);
    $generationValue = $field('generation_id',$normal ? $membership?->generation_id : null);
    $evidenceValue = $field('evidence_item_id',$normal ? $membership?->evidence_item_id : null);
    $endingValue = $field('ending_evidence_item_id');
    $statusValue = $field('verification_status',$membership?->verification_status->value ?? 'pending');
@endphp
<div class="mb-4 flex flex-wrap items-center gap-3"><a class="text-blue-700 underline" href="{{ route('media.members.show',$member) }}">メンバー詳細へ</a><a class="text-blue-700 underline" href="{{ route('media.memberships.evidence.create') }}" target="_blank" rel="noopener noreferrer">所属根拠を別画面で登録</a></div>
<p class="mb-4 text-sm">根拠を新しく登録した後は、このフォームを再読込して選択肢を更新してください（未送信の入力は失われる場合があります）。根拠は実際に対象人物・所属期間を裏付けるものを選んでください。</p>
<form method="POST" action="{{ $operation==='create' ? route('media.memberships.preview-create',$member) : route('media.memberships.preview-existing',[$member,$membership,$operation]) }}" class="max-w-4xl space-y-4 rounded-xl border bg-white p-5">
    @csrf
    <input type="hidden" name="expected_lock_version" value="{{ $parentVersion }}">
    @if($membership)<input type="hidden" name="expected_membership_lock_version" value="{{ $rowVersion }}">@endif
    <p class="text-sm font-medium">対象：{{ $member->canonical_name }}（ID {{ $member->id }}） / メンバー更新番号：{{ $parentVersion }}</p>
    @if($membership)<div class="rounded border bg-slate-50 p-3 text-sm">所属ID {{ $membership->id }} / {{ $membership->group->name }} / {{ $membership->generation?->label ?? '期未設定' }} / 所属更新番号：{{ $rowVersion }}<p class="mt-1">{{ $jst($membership->started_at) }} ～ {{ $jst($membership->ended_at) ?: '終了日時なし' }}（JST）</p><p>現在の根拠ID：{{ $membership->evidence_item_id ?? 'なし' }}</p></div>@endif
    @if($groupNeeded)
    <label class="block text-sm font-medium">{{ $operation==='transfer' ? '移籍先グループ' : '所属グループ' }}（必須）<select class="mt-1 block w-full rounded border p-2" name="group_id" required><option value="">選択してください</option>@if($groupValue!=='' && !$groups->contains(fn($g)=>(string)$g->id===$groupValue))<option value="" selected disabled>選択肢にない値：再選択</option>@endif @foreach($groups as $g)<option value="{{ $g->id }}" @selected($groupValue===(string)$g->id)>{{ $g->name }}</option>@endforeach</select></label>
    <label class="block text-sm font-medium">期別（任意）<select class="mt-1 block w-full rounded border p-2" name="generation_id"><option value="">未設定</option>@if($generationValue!=='' && !$generations->contains(fn($g)=>(string)$g->id===$generationValue))<option value="" selected disabled>選択肢にない値：再選択</option>@endif @foreach($generations as $g)<option value="{{ $g->id }}" @selected($generationValue===(string)$g->id)>{{ $g->group->name }} / {{ $g->label }}（ID {{ $g->id }}）</option>@endforeach</select></label><p class="text-xs text-slate-600">期は選択したグループに属するものを指定してください。</p>
    @endif
    @if($normal)
    <label class="block text-sm font-medium">開始日時（JST・必須）<input name="started_at" maxlength="26" required class="mt-1 block w-full rounded border p-2" placeholder="2027-01-01T00:00" value="{{ $field('started_at',$jst($membership?->started_at)) }}"></label>
    <label class="block text-sm font-medium">終了日時（JST・任意）<input name="ended_at" maxlength="26" class="mt-1 block w-full rounded border p-2" placeholder="2027-07-01T00:00" value="{{ $field('ended_at',$jst($membership?->ended_at)) }}"></label>
    <label class="block text-sm font-medium">確認状態<select name="verification_status" class="mt-1 block w-full rounded border p-2" required>@if(!in_array($statusValue,['pending','verified'],true))<option value="" selected disabled>選択してください</option>@endif<option value="pending" @selected($statusValue==='pending')>未確認（pending）</option><option value="verified" @selected($statusValue==='verified')>確認済み（verified）</option></select></label>
    @else
    <label class="block text-sm font-medium">{{ $operation==='transfer' ? '移籍日時' : '卒業・所属終了日時' }}（JST・必須）<input name="effective_at" required maxlength="26" class="mt-1 block w-full rounded border p-2" placeholder="2027-07-01T00:00" value="{{ $field('effective_at') }}"></label>
    <label class="block text-sm font-medium">旧所属の開始・終了を裏付ける根拠（必須）<select name="ending_evidence_item_id" required class="mt-1 block w-full rounded border p-2"><option value="">選択してください</option>@foreach($evidences as $e)<option value="{{ $e->id }}" @selected($endingValue===(string)$e->id)>#{{ $e->id }} / {{ $sources[$e->source_class->value] ?? $e->source_class->value }} / {{ \Illuminate\Support\Str::limit($e->excerpt_or_note ?? '',80) }} / {{ \Illuminate\Support\Str::limit($e->url,80) }}</option>@endforeach</select></label>
    <p class="text-xs text-slate-600">旧所属の根拠IDも更新されます。従前の根拠は監査ログに残ります。</p>
    @endif
    <p class="rounded border bg-slate-50 p-3 text-xs">日時形式：YYYY-MM-DDTHH:mm[:ss[.ffffff]]（JST、00〜23時）。開始は含み、終了は含みません。終了未入力は終了日時なしです。移籍の瞬間から新所属となります。</p>
    @if($groupNeeded)
    <label class="block text-sm font-medium">{{ $operation==='transfer' ? '新所属の根拠（必須）' : '所属根拠（確認済みの場合は公式根拠が必須）' }}<select name="evidence_item_id" @if($operation==='transfer') required @endif class="mt-1 block w-full rounded border p-2"><option value="">なし / 選択してください</option>@if($evidenceValue!=='' && !$evidences->contains(fn($e)=>(string)$e->id===$evidenceValue))<option value="" selected disabled>選択肢にない値：再選択</option>@endif @foreach($evidences as $e)<option value="{{ $e->id }}" @selected($evidenceValue===(string)$e->id)>#{{ $e->id }} / {{ $sources[$e->source_class->value] ?? $e->source_class->value }} / {{ \Illuminate\Support\Str::limit($e->excerpt_or_note ?? '',80) }} / {{ \Illuminate\Support\Str::limit($e->url,80) }}</option>@endforeach</select></label>
    @endif
    <label class="block text-sm font-medium">変更理由（必須）<textarea name="reason" required maxlength="2000" rows="4" class="mt-1 block w-full rounded border p-2">{{ $field('reason') }}</textarea></label>
    <button class="rounded-lg bg-[#2468a7] px-5 py-2 font-medium text-white">変更前プレビュー</button><p class="text-xs text-slate-600">ここではまだ保存されません。</p>
</form>
@endsection
