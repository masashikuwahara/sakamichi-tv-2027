@extends('media.layouts.app')
@section('title', '情報収集元の詳細')
@section('heading', '情報収集元の詳細')
@section('section', '基礎マスタ')
@section('content')
<div class="max-w-4xl space-y-4">
    <a class="inline-block text-blue-700 underline" href="{{ route('media.source-definitions.index') }}">収集元一覧へ</a>
    @include('media.source-definitions._summary')
    <section class="rounded-xl border bg-white p-5"><h2 class="font-bold">備考</h2><p class="mt-2 break-all">{{ $source->notes ?? '未記入' }}</p></section>
    <a class="inline-block rounded-lg bg-[#2468a7] px-4 py-2 text-white" href="{{ route('media.source-definitions.edit',$source->id) }}">{{ $source->enabled ? '編集・無効化' : '編集' }}</a>
</div>
@endsection
