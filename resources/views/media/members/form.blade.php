@extends('media.layouts.app')
@section('title', $member ? 'メンバー編集' : 'メンバー新規登録')
@section('heading', $member ? 'メンバー編集' : 'メンバー新規登録')
@section('section', 'SC-04 / メンバー・所属')
@section('content')
@php
    $field = function ($key, $default = '') { $v = old($key, $default); return is_scalar($v) ? (string) $v : ''; };
    $token = session()->hasOldInput() ? $field('expected_lock_version') : $version;
@endphp
<a class="mb-4 inline-block text-blue-700 underline" href="{{ $member ? route('media.members.show',$member) : route('media.members.index') }}">戻る</a>
<form method="POST" action="{{ $member ? route('media.members.update',$member) : route('media.members.store') }}" class="max-w-3xl space-y-4 rounded-xl border bg-white p-5">
    @csrf
    @if($member)
        @method('PATCH')
        <input type="hidden" name="expected_lock_version" value="{{ $token }}">
        <p class="text-sm">固定ID：{{ $member->id }}（変更不可） / 更新バージョン：{{ $token }}</p>
    @else
        <p class="text-sm text-slate-600">同名でも別人物として登録できます。登録前に既存メンバーを検索してください。</p>
    @endif
    <label class="block text-sm font-medium">正式氏名（必須）<input class="mt-1 block w-full rounded border p-2" name="canonical_name" maxlength="100" required value="{{ $field('canonical_name',$member?->canonical_name) }}"></label>
    <label class="block text-sm font-medium">ふりがな（任意）<input class="mt-1 block w-full rounded border p-2" name="name_kana" maxlength="100" value="{{ $field('name_kana',$member?->name_kana) }}"></label>
    <label class="block text-sm font-medium">備考<textarea class="mt-1 block w-full rounded border p-2" name="notes" rows="4" maxlength="10000">{{ $field('notes',$member?->notes) }}</textarea></label>
    <label class="block text-sm font-medium">変更理由（必須・監査ログに保存）<textarea class="mt-1 block w-full rounded border p-2" name="reason" required rows="3" maxlength="2000">{{ $field('reason') }}</textarea></label>
    <p class="text-xs text-slate-600">所属グループや期別は所属履歴で管理します。ここでは変更しません。</p>
    <button class="rounded-lg bg-[#2468a7] px-5 py-2 font-medium text-white">{{ $member ? '保存' : '登録する' }}</button>
</form>
@endsection
