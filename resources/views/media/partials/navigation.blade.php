@php($areas = \App\Support\Media\Navigation::areas())
<nav aria-label="メインメニュー" class="grid gap-1 sm:grid-cols-2 lg:grid-cols-1">
    @foreach ($areas as $area)
        @if (\Illuminate\Support\Facades\Route::has($area['route']))
            <a href="{{ route($area['route']) }}" @if(request()->routeIs($area['route'])) aria-current="page" @endif class="rounded-lg px-3 py-2 text-sm text-white hover:bg-[#284c76] @if(request()->routeIs($area['route'])) bg-[#284c76] @endif">
                <span class="mr-2 text-xs text-[#b6c9e0]">{{ $area['id'] }}</span>{{ $area['label'] }}
            </a>
        @else
            <span aria-disabled="true" class="rounded-lg px-3 py-2 text-sm text-[#b6c9e0]">
                <span class="mr-2 text-xs">{{ $area['id'] }}</span>{{ $area['label'] }} <span class="text-xs">未実装</span>
            </span>
        @endif
    @endforeach
</nav>
<div class="mt-4 border-t border-[#335071] pt-3">
    <a href="{{ route(\App\Support\Media\Navigation::MASTER_ROUTE) }}" @if(request()->routeIs(\App\Support\Media\Navigation::MASTER_ROUTE)) aria-current="page" @endif class="block rounded-lg px-3 py-2 text-sm font-medium text-white hover:bg-[#284c76] @if(request()->routeIs(\App\Support\Media\Navigation::MASTER_ROUTE)) bg-[#284c76] @endif">マスタ管理ホーム</a>
</div>
