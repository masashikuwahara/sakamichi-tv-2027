@extends('media.layouts.app')
@section('title',$kind==='crown'?'冠根拠登録・一覧':'役割根拠登録・一覧')
@section('heading',$kind==='crown'?'冠根拠登録・一覧':'役割根拠登録・一覧')
@section('section','SC-05 / 番組・冠属性')
@section('content')
@php $field=function($key,$default='') { $v=old($key,$default); return is_scalar($v)?(string)$v:''; }; @endphp
<div class="mb-4 flex flex-wrap gap-3 text-sm"><a class="text-blue-700 underline" href="{{ route('media.crown-roles.index') }}">冠番組・レギュラー管理へ</a><a class="text-blue-700 underline" href="{{ route('media.crown-roles.evidence',$kind==='crown'?'role':'crown') }}">{{ $kind==='crown'?'役割根拠':'冠根拠' }}へ</a></div>
<p class="mb-4 text-sm">根拠の登録だけでは冠・役割情報や審査状態は変化しません。URLの取得や内容の自動確認は行いません。公式情報を管理者が確認してください。</p>
<form method="POST" action="{{ route('media.crown-roles.evidence.store',$kind) }}" class="mb-4 max-w-4xl space-y-4 rounded-xl border bg-white p-5">
@csrf
<label class="block text-sm">根拠URL（必須）<input name="url" type="url" required maxlength="2048" value="{{ $field('url') }}" class="mt-1 block w-full rounded border p-2"></label>
<label class="block text-sm">情報源分類（必須）<select name="source_class" required class="mt-1 block w-full rounded border p-2"><option value="">選択してください</option>@foreach($sources as $k=>$v)<option value="{{ $k }}" @selected($field('source_class')===$k)>{{ $v }}</option>@endforeach</select></label>
<label class="block text-sm">公開日時（JST・任意）<input name="published_at" maxlength="26" placeholder="2027-01-01T00:00" value="{{ $field('published_at') }}" class="mt-1 block w-full rounded border p-2"></label>
<label class="block text-sm">確認内容・対象番組・対象者・期間（必須）<textarea name="excerpt_or_note" required maxlength="10000" rows="4" class="mt-1 block w-full rounded border p-2">{{ $field('excerpt_or_note') }}</textarea></label>
<label class="block text-sm">登録理由（必須）<textarea name="reason" required maxlength="2000" rows="3" class="mt-1 block w-full rounded border p-2">{{ $field('reason') }}</textarea></label>
<button class="rounded bg-[#2468a7] px-5 py-2 text-white">根拠を登録</button>
</form>
<section class="rounded-xl border bg-white p-4"><h2 class="font-bold">登録済み根拠（{{ $evidences->total() }}件）</h2><p class="text-xs text-slate-600">URLは文字列表示です。</p>
@forelse($evidences as $e)<div class="mt-3 border-t pt-3 text-sm"><p class="font-medium">根拠ID：{{ $e->id }} / {{ $sources[$e->source_class->value] }}</p><p class="break-all">{{ $e->url }}</p><p class="whitespace-pre-wrap break-words">{{ $e->excerpt_or_note }}</p><p class="text-xs">公開（JST）：{{ $e->published_at?\App\Support\BroadcastDateTime::toJst($e->published_at)->format('Y-m-d H:i:s.u'):'不明' }}</p></div>@empty<p class="mt-3 text-sm">未登録です。</p>@endforelse
<div class="mt-4">{{ $evidences->links() }}</div></section>
@endsection
