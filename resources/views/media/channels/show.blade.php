@extends('media.layouts.app')
@section('title', '放送局詳細')
@section('heading', '放送局詳細')
@section('section', 'SC-06 / 放送局管理')
@section('content')
<div class="mb-4 flex flex-wrap gap-4"><a class="text-blue-700 underline" href="{{ route('media.channels.index') }}">一覧へ</a><a class="text-blue-700 underline" href="{{ route('media.channels.edit',$channel) }}">編集</a></div>
<section class="rounded-xl border bg-white p-5"><h2 class="mb-4 text-xl font-bold">{{ $channel->name }}</h2>
<dl class="grid gap-3 text-sm sm:grid-cols-[12rem_1fr]">
@foreach(['固定ID'=>$channel->id,'放送局コード'=>$channel->code,'放送区分'=>$types[$channel->broadcast_type->value],'放送地域'=>$channel->region,'系列識別キー'=>$channel->network_key,'放送実績参照件数'=>$channel->broadcasts_count,'登録日時（JST）'=>\App\Support\BroadcastDateTime::toJst($channel->created_at)->format('Y-m-d H:i:s.u'),'更新日時（JST）'=>\App\Support\BroadcastDateTime::toJst($channel->updated_at)->format('Y-m-d H:i:s.u')] as $key=>$value)
<dt class="font-medium text-slate-600">{{ $key }}</dt><dd class="break-words">{{ $value ?? '未設定' }}</dd>
@endforeach
</dl>
<p class="mt-4 text-sm text-slate-600">放送局コードの変更・物理削除はできません。放送実績参照件数は全状態の放送行数であり、出演回数ではありません。</p>
@if($channel->broadcasts_count > 0)<p class="mt-3 rounded border border-amber-200 bg-amber-50 p-3 text-sm">放送実績から参照されているため、放送区分は変更できません。</p>@endif
</section>
@endsection
