@extends('media.layouts.app')
@section('title', '所属根拠登録')
@section('heading', '所属根拠登録・一覧')
@section('section', 'SC-04 / メンバー・所属')
@section('content')
@php
    $field = function($key,$default=''){ $v=old($key,$default); return is_scalar($v)?(string)$v:''; };
@endphp
<div class="mb-4 flex flex-wrap gap-3"><a class="text-blue-700 underline" href="{{ route('media.memberships.index') }}">所属履歴管理</a><a class="text-blue-700 underline" href="{{ route('media.members.index') }}">メンバー一覧</a></div>
<p class="mb-4 rounded border bg-white p-4 text-sm">URLの自動取得・真偽判定は行いません。公式分類・対象人物・開始／終了日時を人が確認してください。根拠の登録だけでは所属履歴は変更されません。登録後の根拠IDを所属フォームで選択します。</p>
<form method="POST" action="{{ route('media.memberships.evidence.store') }}" class="mb-4 max-w-4xl space-y-4 rounded-xl border bg-white p-5">
    @csrf
    <label class="block text-sm font-medium">根拠URL（HTTP/HTTPS・必須）<input name="url" type="url" required maxlength="2048" class="mt-1 block w-full rounded border p-2" value="{{ $field('url') }}"></label>
    <label class="block text-sm font-medium">情報源分類（必須）<select name="source_class" required class="mt-1 block w-full rounded border p-2"><option value="">選択してください</option>@foreach($sources as $k=>$v)<option value="{{ $k }}" @selected($field('source_class')===$k)>{{ $v }}</option>@endforeach</select></label>
    <label class="block text-sm font-medium">公開日時（JST・任意）<input name="published_at" maxlength="26" class="mt-1 block w-full rounded border p-2" placeholder="2027-01-01T00:00" value="{{ $field('published_at') }}"></label>
    <label class="block text-sm font-medium">確認内容・対象人物・該当期間（必須）<textarea name="excerpt_or_note" required maxlength="10000" rows="4" class="mt-1 block w-full rounded border p-2">{{ $field('excerpt_or_note') }}</textarea></label>
    <label class="block text-sm font-medium">登録理由（必須）<textarea name="reason" required maxlength="2000" rows="3" class="mt-1 block w-full rounded border p-2">{{ $field('reason') }}</textarea></label>
    <button class="rounded-lg bg-[#2468a7] px-5 py-2 text-white">所属根拠を登録</button>
</form>
<div class="rounded-xl border bg-white p-4"><h2 class="font-bold">登録済み所属根拠</h2><div class="mt-3 overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50"><tr>@foreach(['根拠ID','分類','URL・確認内容','公開日時（JST）'] as $h)<th class="p-2" scope="col">{{ $h }}</th>@endforeach</tr></thead><tbody>
@forelse($evidences as $e)<tr class="border-t"><td class="p-2">{{ $e->id }}</td><td class="p-2">{{ $sources[$e->source_class->value] ?? $e->source_class->value }}</td><td class="p-2 break-all"><p>{{ $e->url }}</p><p class="mt-1 whitespace-pre-wrap">{{ $e->excerpt_or_note }}</p></td><td class="p-2 whitespace-nowrap">{{ $e->published_at ? \App\Support\BroadcastDateTime::toJst($e->published_at)->format('Y-m-d H:i:s.u') : '不明' }}</td></tr>@empty<tr><td colspan="4" class="p-3">所属根拠は未登録です。</td></tr>@endforelse
</tbody></table></div><div class="mt-4">{{ $evidences->links() }}</div></div>
@endsection
