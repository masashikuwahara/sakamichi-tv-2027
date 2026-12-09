@extends('media.layouts.app')
@section('title', $alias ? '別名編集' : '別名登録')
@section('heading', $alias ? '別名編集' : '別名登録')
@section('section', 'SC-05 / 番組・冠属性')
@section('content')
@php
    $field = function ($key, $default = '') { $v = old($key, $default); return is_scalar($v) ? (string) $v : ''; };
    $token = session()->hasOldInput() ? $field('expected_lock_version') : $version;
@endphp
<a class="mb-4 inline-block text-blue-700 underline" href="{{ route('media.programs.show',$program) }}">番組詳細へ</a>
<form method="POST" action="{{ $alias ? route('media.programs.aliases.update',[$program,$alias]) : route('media.programs.aliases.store',$program) }}" class="max-w-3xl space-y-4 rounded-xl border bg-white p-5">
    @csrf
    @if($alias) @method('PATCH') @endif
    <input type="hidden" name="expected_lock_version" value="{{ $token }}">
    <p class="text-sm">対象：{{ $program->canonical_name }}（ID {{ $program->id }}・変更不可） / 更新バージョン：{{ $token }}</p>
    <label class="block text-sm font-medium">別名（必須）<input class="mt-1 block w-full rounded border p-2" name="alias" maxlength="255" required value="{{ $field('alias',$alias?->alias) }}"></label>
    @if($alias)<p class="text-sm">保存済み正規化別名：{{ $alias->normalized_alias }}</p>@endif
    <p class="text-xs text-slate-600">正規化別名は保存時に生成します。特番表記・回番号を削除せず、別番組を自動統合しません。</p>
    <label class="block text-sm font-medium">変更理由（必須・監査ログに保存）<textarea class="mt-1 block w-full rounded border p-2" name="reason" required maxlength="2000" rows="3">{{ $field('reason') }}</textarea></label>
    <button class="rounded-lg bg-[#2468a7] px-5 py-2 font-medium text-white">{{ $alias ? '保存' : '登録する' }}</button>
</form>
@endsection
