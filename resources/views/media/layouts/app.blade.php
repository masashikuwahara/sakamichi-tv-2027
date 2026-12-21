<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', '管理画面') | Sakamichi TV Analytics</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@if(request()->routeIs('media.aggregations.*','media.rankings.*'))
    @php
        $latest=\App\Models\AggregationRun::where('status','succeeded')->max('generated_at');
        $lastAggregationLabel=$latest ? (new DateTimeImmutable($latest,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Tokyo'))->format('Y/m/d H:i') : '未集計';
    @endphp
@endif
<body class="min-h-screen bg-[#f3f6fb] text-[#1c2b45] antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:bg-white focus:p-3">本文へ移動</a>
    <div class="min-h-screen lg:flex">
        <aside class="bg-[#162b49] p-4 text-white lg:sticky lg:top-0 lg:h-screen lg:w-64 lg:shrink-0 lg:overflow-y-auto">
            <div class="mb-5 px-2 pt-2">
                <p class="text-lg font-bold">Sakamichi TV Analytics</p>
                <p class="mt-1 text-xs text-[#b6c9e0]">テレビ出演収集・集計 / 2027</p>
            </div>
            @include('media.partials.navigation')
            <p class="mt-6 border-t border-[#335071] px-2 pt-4 text-xs text-[#b6c9e0]">LOCAL ONLY / JST</p>
        </aside>
        <main id="main-content" tabindex="-1" class="w-full min-w-0 max-w-[1600px] p-4 sm:p-6 lg:p-8">
            <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm text-[#63748c]">2027年 / @yield('section', '管理画面')</p>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight">@yield('heading', '管理画面')</h1>
                </div>
                <div class="text-right text-xs text-[#63748c]">
                    <span class="rounded-full bg-[#eaf3fc] px-3 py-1 font-bold text-[#2468a7]">LOCAL / JST</span>
                    <p class="mt-3">最終成功収集：{{ $lastCollectionLabel ?? '未接続' }}</p>
                    <p class="mt-1">最終集計：{{ $lastAggregationLabel ?? '未接続' }}</p>
                </div>
            </header>
            @include('media.partials.messages')
            @yield('content')
            <footer class="mt-8 text-right text-xs text-[#63748c]">Sakamichi TV Analytics · 2027</footer>
        </main>
    </div>
</body>
</html>
