@extends('media.layouts.app')
@section('title','放送回の詳細')
@section('heading',$episode->program->canonical_name)
@section('section','SC-06 / 放送回の詳細')
@section('content')
@php($time = static fn($at) => $at?->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s') ?? '未登録')
<a class="text-sm text-blue-700 underline" href="{{ route('media.episodes.index') }}">放送回一覧へ</a>
@if($episode->merged_into_episode_id)
    <p class="my-3 rounded bg-amber-50 p-3">統合済み　<a class="underline" href="{{ route('media.episodes.show',$episode->merged_into_episode_id) }}">統合先を確認</a></p>
@endif
@unless($episode->merged_into_episode_id)
    <div class="mt-3 flex flex-wrap gap-3 text-sm">
        <a class="rounded-lg border border-blue-700 px-4 py-2 text-blue-700" href="{{ route('media.episodes.edit',$episode->id) }}">放送回を編集</a>
        <a class="rounded-lg bg-[#2468a7] px-4 py-2 text-white" href="{{ route('media.episodes.broadcasts.create',$episode->id) }}">＋ 局別放送を登録</a>
        <a class="rounded-lg border px-4 py-2" href="{{ route('media.episodes.review',$episode->id) }}">統合・分割の影響を確認</a>
    </div>
@endunless
<section class="my-4 space-y-3 rounded-xl border border-slate-200 bg-white p-5 text-sm">
    <h2 class="break-all text-lg font-bold">{{ $episode->episode_no ?? 'ID '.$episode->id }}　{{ $episode->title }}</h2>
    <p class="break-all text-xs text-slate-600">内容キー　{{ $episode->logical_episode_key }}</p>
    <div class="flex flex-wrap gap-3 rounded-lg bg-slate-50 p-4">
        <strong>初回TV放送（JST）　{{ $time($episode->first_tv_aired_at) }}</strong>
        @include('media.episodes.quality')
    </div>
    @if($episode->firstTvEvidence)
        @include('media.episodes.evidence',['item'=>$episode->firstTvEvidence])
    @else
        <p>初回根拠なし。予定や最古の観測から初回を推定しません。</p>
    @endif
    <p>番組ジャンル　{{ $options['genres'][$episode->program->default_genre->value] }}　／　回別上書き　{{ $episode->genre_override ? $options['genres'][$episode->genre_override->value] : 'なし' }}　／　冠指定　{{ ['inherit'=>'番組に従う','include'=>'例外で含める','exclude'=>'例外で除外'][$episode->crown_override->value] }}</p>
    <p class="break-all">{{ $episode->notes }}</p>
</section>
<h2 class="mb-3 font-bold">局別放送　{{ $episode->broadcasts_count }} 件（JST）</h2>
<div class="grid gap-4 xl:grid-cols-2">
@forelse($episode->broadcasts as $b)
    <article class="min-w-0 space-y-3 rounded-xl border border-slate-200 bg-white p-5 text-sm">
        <header class="flex flex-wrap justify-between gap-2">
            <h3 class="font-bold">#{{ $b->id }}　{{ $b->channel->name }}　{{ $b->channel->region }}　{{ ['terrestrial'=>'地上波','bs'=>'BS','cs'=>'CS'][$b->channel->broadcast_type->value] }}</h3>
            <span class="text-blue-800">{{ $options['broadcast_kind'][$b->broadcast_kind->value] }} ／ {{ $options['air_status'][$b->air_status->value] }}</span>
        </header>
        <p class="break-all">番組表の原文　{{ $b->original_schedule_text ?? '未登録' }}</p>
        <p>予定開始　{{ $time($b->scheduled_start_at) }}</p>
        <p>実放送　{{ $time($b->actual_start_at) }} 〜 {{ $time($b->actual_end_at) }}</p>
        @if($b->rerun_of_broadcast_id)
            <p>再放送元 #{{ $b->rerun_of_broadcast_id }}</p>
        @endif
        @forelse($b->evidenceLinks as $link)
            <div>{{ $options['roles'][$link->evidence_role->value] }}
                @include('media.episodes.evidence',['item'=>$link->evidenceItem])
            </div>
        @empty
            <p class="text-slate-600">局別の根拠なし</p>
        @endforelse
        @unless($episode->merged_into_episode_id)
            <a class="inline-block text-blue-700 underline" href="{{ route('media.episodes.broadcasts.edit',[$episode->id,$b->id]) }}">局別放送を編集</a>
        @endunless
    </article>
@empty
    <p>局別放送は未登録です。</p>
@endforelse
</div>
@endsection
