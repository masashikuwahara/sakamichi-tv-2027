@extends('media.layouts.app')
@section('title', $generation ? '期別編集' : '期別登録')
@section('heading', $generation ? '期別編集' : '期別登録')
@section('section', 'SC-04 / 期別管理')
@section('content')
@php
    $field = function ($key, $default = '') { $v = old($key, $default); return is_scalar($v) ? (string) $v : ''; };
    $token = session()->hasOldInput() ? $field('expected_updated_at') : $version;
@endphp
<a class="mb-4 inline-block text-blue-700 underline" href="{{ route('media.generations.index', ['group_id'=>$selected]) }}">一覧へ</a>
@if (!$generation && $groups->isEmpty())
<p class="rounded-xl border bg-white p-5">グループを先に復元してください。<a class="text-blue-700 underline" href="{{ route('media.groups.create') }}">グループ復元</a></p>
@else
<form method="POST" action="{{ $generation ? route('media.generations.update', $generation) : route('media.generations.store') }}" class="max-w-3xl space-y-4 rounded-xl border bg-white p-5">
@csrf
@if($generation)
    @method('PATCH')
    <input type="hidden" name="expected_updated_at" value="{{ $token }}">
    <p class="text-sm">所属グループ：<strong>{{ $generation->group->name }}</strong>（変更不可）</p>
    <p class="text-sm">期別コード：<strong>{{ $generation->generation_code }}</strong>（変更不可）</p>
@else
    <label class="block text-sm font-medium">所属グループ（必須）<select name="group_id" required class="mt-1 block w-full rounded border p-2"><option value="">選択してください</option>@foreach($groups as $group)<option value="{{ $group->id }}" @selected($field('group_id',$selected)===(string)$group->id)>{{ $group->name }}</option>@endforeach</select></label>
    <label class="block text-sm font-medium">期別コード（必須）<input name="generation_code" required maxlength="32" pattern="[a-z0-9][a-z0-9_\-]*" placeholder="gen1" class="mt-1 block w-full rounded border p-2" value="{{ $field('generation_code') }}"></label>
    <p class="text-xs text-slate-600">半角小文字・数字・アンダースコア・ハイフン。登録後変更不可。</p>
@endif
<label class="block text-sm font-medium">表示名（必須）<input name="label" required maxlength="100" placeholder="1期生" class="mt-1 block w-full rounded border p-2" value="{{ $field('label',$generation?->label) }}"></label>
<label class="block text-sm font-medium">表示順（必須）<input name="sort_order" required type="number" min="0" max="65535" step="1" class="mt-1 block w-full rounded border p-2" value="{{ $field('sort_order',$generation?->sort_order ?? 0) }}"></label>
<label class="block text-sm font-medium">変更理由（必須・監査ログに保存）<textarea name="reason" required maxlength="2000" rows="3" class="mt-1 block w-full rounded border p-2">{{ $field('reason') }}</textarea></label>
<button class="rounded-lg bg-[#2468a7] px-5 py-2 font-medium text-white">{{ $generation ? '保存' : '登録' }}</button>
</form>
@endif
@endsection
