<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'マスタ管理') | 坂道テレビ出演集計 2027</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:bg-white focus:p-3">本文へ移動</a>
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-5 sm:px-6">
            <div>
                <p class="text-xs font-semibold tracking-wide text-slate-500">SAKAMICHI TV / 2027</p>
                <p class="mt-1 text-lg font-semibold">坂道グループ テレビ出演集計システム</p>
            </div>
            <span class="rounded-full border border-slate-300 px-3 py-1 text-xs font-medium text-slate-700">ローカル管理用・プレビュー</span>
        </div>
    </header>
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:grid lg:grid-cols-4 lg:gap-6">
        <aside class="mb-6 rounded-xl border border-slate-200 bg-white p-4 lg:mb-0 lg:self-start">
            @include('sakamichi.master.partials.navigation', ['masterNavigation' => $masterNavigation, 'masterActiveKey' => $masterActiveKey ?? null])
        </aside>
        <main id="main-content" class="min-w-0 lg:col-span-3" tabindex="-1">
            <p class="text-sm font-medium text-slate-500">管理画面 / マスタ管理</p>
            <h1 class="mb-5 mt-2 text-2xl font-bold tracking-tight">@yield('heading', 'マスタ管理')</h1>
            @include('sakamichi.master.partials.messages')
            @yield('content')
        </main>
    </div>
    <footer class="mx-auto max-w-7xl px-4 py-5 text-xs text-slate-500 sm:px-6">STEP 3-C-01 / 共通画面基盤 / DB変更なし</footer>
</body>
</html>
