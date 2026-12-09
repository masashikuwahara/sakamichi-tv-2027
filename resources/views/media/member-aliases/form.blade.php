@extends('media.layouts.app')
@section('title', $alias ? '別名編集' : '別名登録')
@section('heading', $alias ? '別名編集' : '別名登録')
@section('section', 'SC-04 / メンバー・別名')
@section('content')
@php
    $field = function ($key, $default = '') { $v = old($key, $default); return is_scalar($v) ? (string) $v : ''; };
    $token = session()->hasOldInput() ? $field('expected_lock_version') : $version;
    $selected = $field('group_hint_id',$alias?->group_hint_id);
@endphp
<a class="mb-4 inline-block text-blue-700 underline" href="{{ route('media.members.show',$member) }}">メンバー詳細へ</a>
<form method="POST" action="{{ $alias ? route('media.members.aliases.update',[$member,$alias]) : route('media.members.aliases.store',$member) }}" class="max-w-3xl space-y-4 rounded-xl border bg-white p-5">
    @csrf
    @if($alias) @method('PATCH') @endif
    <input type="hidden" name="expected_lock_version" value="{{ $token }}">
    <p class="text-sm">対象：{{ $member->canonical_name }}（ID {{ $member->id }}・変更不可） / 更新バージョン：{{ $token }}</p>
    <label class="block text-sm font-medium">別名（必須）<input class="mt-1 block w-full rounded border p-2" name="alias" maxlength="100" required value="{{ $field('alias',$alias?->alias) }}"></label>
    @if($alias)<p class="text-sm">保存済み正規化別名：{{ $alias->normalized_alias }}</p>@endif
    <p class="text-xs text-slate-600">正規化別名は保存時に生成します。異体字は自動統合しません。</p>
    <label class="block text-sm font-medium">グループヒント（任意）<select class="mt-1 block w-full rounded border p-2" name="group_hint_id"><option value="">なし</option>@if($selected!=='' && !$groups->contains(fn($g)=>(string)$g->id===$selected))<option value="" selected disabled>選択肢にない値：再選択してください</option>@endif @foreach($groups as $group)<option value="{{ $group->id }}" @selected($selected===(string)$group->id)>{{ $group->name }}</option>@endforeach</select></label>
    @if($selected!=='' && !$groups->contains(fn($g)=>(string)$g->id===$selected))<p role="alert" class="text-sm text-amber-800">保存済みまたは入力済みのグループヒントが選択肢にありません。再選択してください。</p>@endif
    <p class="text-xs text-slate-600">ヒントは所属履歴の変更を伴いません。同じ別名を持つ別人物がいても、自動統合しません。</p>
    <label class="block text-sm font-medium">変更理由（必須・監査ログに保存）<textarea class="mt-1 block w-full rounded border p-2" name="reason" required maxlength="2000" rows="3">{{ $field('reason') }}</textarea></label>
    <button class="rounded-lg bg-[#2468a7] px-5 py-2 font-medium text-white">{{ $alias ? '保存' : '登録する' }}</button>
</form>
@endsection
