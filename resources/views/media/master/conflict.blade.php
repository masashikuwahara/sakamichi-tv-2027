@extends('media.layouts.app')
@section('title', '更新競合')
@section('heading', '更新競合（409）')
@section('section', '基礎マスタ')
@section('content')
<section role="alert" class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-amber-900">
    <h2 class="font-bold">別の操作で更新されています。</h2>
    <p class="mt-2 text-sm">変更は保存されませんでした。最新の情報を読み直してから編集してください。</p>
    <a href="{{ $reloadUrl }}" class="mt-4 inline-block rounded-lg bg-[#2468a7] px-4 py-2 text-white">最新情報で編集し直す</a>
</section>
@endsection
