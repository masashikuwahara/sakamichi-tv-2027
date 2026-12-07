@extends('media.layouts.app')
@section('title', $group ? 'グループ編集' : 'グループ復元')
@section('heading', $group ? 'グループ編集' : 'グループ復元')
@section('section', 'SC-04 / グループ管理')
@section('content')
@php
    $field = function ($key, $default = '') { $v = old($key, $default); return is_scalar($v) ? (string) $v : ''; };
    $token = session()->hasOldInput() ? $field('expected_updated_at') : $version;
@endphp
<a class="mb-4 inline-block text-blue-700 underline" href="{{ route('media.groups.index') }}">一覧へ</a>
@if (!$group && !count($missing))
    <p class="rounded-xl border bg-white p-5">既定の4グループはすべて登録済みです。復元対象はありません。</p>
@else
<form method="POST" action="{{ $group ? route('media.groups.update', $group) : route('media.groups.store') }}" class="max-w-3xl space-y-4 rounded-xl border bg-white p-5">
    @csrf
    @if ($group)
        @method('PATCH')
        <input type="hidden" name="expected_updated_at" value="{{ $token }}">
        <p class="text-sm">グループコード：<strong>{{ $group->code }}</strong>（変更不可）</p>
    @else
        <label class="block text-sm font-medium">復元対象コード（必須）<select name="code" required class="mt-1 block w-full rounded border p-2"><option value="">選択してください</option>@foreach($missing as $code)<option value="{{ $code }}" @selected($field('code')===$code)>{{ $code }}</option>@endforeach</select></label>
    @endif
    <label class="block text-sm font-medium">グループ名（必須）<input class="mt-1 block w-full rounded border p-2" name="name" maxlength="100" required value="{{ $field('name',$group?->name) }}"></label>
    <label class="block text-sm font-medium">カラー（任意）<input class="mt-1 block w-full rounded border p-2" name="color" maxlength="7" pattern="#[0-9a-fA-F]{6}" placeholder="#812990" value="{{ $field('color',$group?->color) }}"></label>
    <p class="text-xs text-slate-600">日時は日本時間で入力。例：2027-01-01T00:00:00.123456。空欄は未設定。小数秒は省略可、終了日時は期間に含みません。</p>
    <label class="block text-sm font-medium">活動開始（JST）<input class="mt-1 block w-full rounded border p-2 font-mono" name="active_from" maxlength="26" value="{{ $field('active_from',$from) }}" placeholder="2027-01-01T00:00"></label>
    <label class="block text-sm font-medium">活動終了（JST）<input class="mt-1 block w-full rounded border p-2 font-mono" name="active_to" maxlength="26" value="{{ $field('active_to',$to) }}" placeholder="2028-01-01T00:00"></label>
    <label class="block text-sm font-medium">備考<textarea class="mt-1 block w-full rounded border p-2" name="notes" rows="4" maxlength="10000">{{ $field('notes',$group?->notes) }}</textarea></label>
    <label class="block text-sm font-medium">変更理由（必須・監査ログに保存）<textarea class="mt-1 block w-full rounded border p-2" name="reason" rows="3" required maxlength="2000">{{ $field('reason') }}</textarea></label>
    <button class="rounded-lg bg-[#2468a7] px-5 py-2 font-medium text-white">{{ $group ? '保存' : '復元する' }}</button>
</form>
@endif
@endsection
