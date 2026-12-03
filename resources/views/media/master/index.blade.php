@extends('media.layouts.app')
@section('title', 'マスタ管理ホーム')
@section('heading', 'マスタ管理ホーム')
@section('section', '基礎マスタ')
@section('content')
    <p class="mb-5 rounded-xl border border-[#d5e5f5] bg-[#eff6fd] p-4 text-sm text-[#365c85]">共通画面基盤です。マスタの登録・編集機能は工程ごとに有効化します。未実装・未接続は実績0件を意味しません。</p>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach (\App\Support\Media\Navigation::masters() as $item)
            <section class="rounded-xl border border-[#e2e8f2] bg-white p-5">
                <p class="text-xs font-medium text-[#63748c]">{{ $item['area'] }} / {{ $item['phase'] }}</p>
                <h2 class="mt-2 font-bold">{{ $item['label'] }}</h2>
                @if (\App\Support\Media\Navigation::masterEnabled($item))
                    <a href="{{ route($item['route']) }}" class="mt-4 inline-block rounded-lg bg-[#2468a7] px-3 py-2 text-sm font-medium text-white">管理画面へ</a>
                @else
                    <p aria-disabled="true" class="mt-4 text-sm text-[#63748c]">未実装</p>
                @endif
            </section>
        @endforeach
    </div>
@endsection
