@extends('media.layouts.app')
@section('title', $channel ? '放送局編集' : '放送局新規登録')
@section('heading', $channel ? '放送局編集' : '放送局新規登録')
@section('section', 'SC-06 / 放送局管理')
@section('content')
@php
    $field = function ($key, $default = '') { $v = old($key, $default); return is_scalar($v) ? (string) $v : ''; };
    $token = session()->hasOldInput() ? $field('expected_updated_at') : $version;
    $protected = $channel && $channel->broadcasts_count > 0;
@endphp
<a class="mb-4 inline-block text-blue-700 underline" href="{{ $channel ? route('media.channels.show',$channel) : route('media.channels.index') }}">戻る</a>
<form method="POST" action="{{ $channel ? route('media.channels.update',$channel) : route('media.channels.store') }}" class="max-w-3xl space-y-4 rounded-xl border bg-white p-5">
    @csrf
    @if($channel)
        @method('PATCH')
        <input type="hidden" name="expected_updated_at" value="{{ $token }}">
        <p class="text-sm">放送局コード：<strong>{{ $channel->code }}</strong>（変更不可）</p>
    @else
        <label class="block text-sm font-medium">放送局コード（必須）<input name="code" maxlength="64" required pattern="[a-z0-9][a-z0-9_\-]*" value="{{ $field('code') }}" class="mt-1 block w-full rounded border p-2" placeholder="例：ntv"></label>
        <p class="text-xs text-slate-600">半角小文字英数字・ハイフン・アンダースコア。先頭は英数字。登録後は変更できません。</p>
    @endif
    <label class="block text-sm font-medium">放送局名（必須）<input name="name" maxlength="150" required value="{{ $field('name',$channel?->name) }}" class="mt-1 block w-full rounded border p-2"></label>
    @if($protected)
        <p class="text-sm">放送区分：<strong>{{ $types[$channel->broadcast_type->value] }}</strong>（放送実績から参照されているため変更不可）</p>
        <input type="hidden" name="broadcast_type" value="{{ $channel->broadcast_type->value }}">
    @else
        <label class="block text-sm font-medium">放送区分（必須）<select name="broadcast_type" required class="mt-1 block w-full rounded border p-2"><option value="">選択してください</option>@foreach($types as $key=>$label)<option value="{{ $key }}" @selected($field('broadcast_type',$channel?->broadcast_type->value)===$key)>{{ $label }}</option>@endforeach</select></label>
    @endif
    <label class="block text-sm font-medium">放送地域（任意）<input name="region" maxlength="100" value="{{ $field('region',$channel?->region) }}" class="mt-1 block w-full rounded border p-2"></label>
    <label class="block text-sm font-medium">系列識別キー（任意）<input name="network_key" maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9_\-]*" value="{{ $field('network_key',$channel?->network_key) }}" class="mt-1 block w-full rounded border p-2"></label>
    <p class="text-xs text-slate-600">空欄は未設定。系列識別キーは半角英数字・ハイフン・アンダースコア。</p>
    <label class="block text-sm font-medium">変更理由（必須・監査ログに保存）<textarea name="reason" required maxlength="2000" rows="2" class="mt-1 block w-full rounded border p-2">{{ $field('reason') }}</textarea></label>
    <p class="text-xs text-slate-600">改行を含まない変更理由を入力してください。</p>
    <button class="rounded-lg bg-[#2468a7] px-5 py-2 text-white">{{ $channel ? '保存' : '登録' }}</button>
</form>
@endsection
