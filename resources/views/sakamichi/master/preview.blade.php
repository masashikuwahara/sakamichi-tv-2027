@extends('sakamichi.master.layouts.shell')

@section('title', 'マスタ管理ホーム（確認用）')
@section('heading', 'マスタ管理ホーム')

@section('content')
    <section class="mb-6 rounded-xl border border-slate-200 bg-white p-5" aria-labelledby="preview-summary">
        <p class="mb-2 text-xs font-semibold text-indigo-700">STEP 3-C-01 / 確認用</p>
        <h2 id="preview-summary" class="text-lg font-semibold">マスタ管理の共通画面基盤</h2>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">この画面は設計照合前の確認用です。マスタの登録・更新・削除や業務DBの参照は行いません。未実装の項目は操作できません。</p>
    </section>
    <section aria-labelledby="master-list-heading">
        <h2 id="master-list-heading" class="mb-3 text-base font-semibold">管理対象</h2>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach ($masterNavigation as $item)
                @continue($item['key'] === 'overview')
                <article class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="mb-2 text-xs font-medium text-slate-500">STEP {{ $item['phase'] }} / 未実装</p>
                    <h3 class="font-semibold">{{ $item['label'] }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $item['description'] }}</p>
                </article>
            @endforeach
        </div>
    </section>
@endsection
