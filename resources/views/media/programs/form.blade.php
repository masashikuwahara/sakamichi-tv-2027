@extends('media.layouts.app')
@section('title', $program ? '番組編集' : '番組新規登録')
@section('heading', $program ? '番組編集' : '番組新規登録')
@section('section', 'SC-05 / 番組・冠属性')
@section('content')
@php
    $field = function ($key, $default = '') { $v = old($key, $default); return is_scalar($v) ? (string) $v : ''; };
    $token = session()->hasOldInput() ? $field('expected_lock_version') : $version;
@endphp
<a class="mb-4 inline-block text-blue-700 underline" href="{{ $program ? route('media.programs.show',$program) : route('media.programs.index') }}">戻る</a>
<form method="POST" action="{{ $program ? route('media.programs.update',$program) : route('media.programs.store') }}" class="max-w-3xl space-y-4 rounded-xl border bg-white p-5">
    @csrf
    @if($program)
        @method('PATCH')
        <input type="hidden" name="expected_lock_version" value="{{ $token }}">
        <p class="text-sm">固定ID：{{ $program->id }}（変更不可） / 更新バージョン：{{ $token }}</p>
    @else
        <p class="text-sm text-slate-600">同名でも別番組として登録できます。登録前に既存番組を検索してください。</p>
    @endif
    <label class="block text-sm font-medium">正式番組名（必須）<input class="mt-1 block w-full rounded border p-2" name="canonical_name" maxlength="255" required value="{{ $field('canonical_name',$program?->canonical_name) }}"></label>
    @if($program && $program->inherited_episodes_count > 0)
        <p class="text-sm">標準ジャンル：{{ $genres[$program->default_genre->value] }}（継承する放送回があるため変更不可）</p>
        <input type="hidden" name="default_genre" value="{{ $program->default_genre->value }}">
    @else
        <label class="block text-sm font-medium">標準ジャンル（必須）<select name="default_genre" required class="mt-1 block w-full rounded border p-2"><option value="">選択してください</option>@foreach($genres as $key=>$label)<option value="{{ $key }}" @selected($field('default_genre',$program?->default_genre->value ?? 'unknown')===$key)>{{ $label }}</option>@endforeach</select></label>
    @endif
    <label class="block text-sm font-medium">備考<textarea class="mt-1 block w-full rounded border p-2" name="notes" rows="4" maxlength="10000">{{ $field('notes',$program?->notes) }}</textarea></label>
    <label class="block text-sm font-medium">変更理由（必須・監査ログに保存）<textarea class="mt-1 block w-full rounded border p-2" name="reason" required rows="3" maxlength="2000">{{ $field('reason') }}</textarea></label>
    <p class="text-xs text-slate-600">冠審査状態・根拠はここでは変更しません。旧番組名を残す場合は、別名として明示的に登録してください。</p>
    <button class="rounded-lg bg-[#2468a7] px-5 py-2 font-medium text-white">{{ $program ? '保存' : '登録する' }}</button>
</form>
@endsection
