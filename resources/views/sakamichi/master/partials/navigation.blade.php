<nav aria-label="マスタ管理ナビゲーション">
    <p class="mb-3 px-2 text-xs font-semibold tracking-wide text-slate-500">MASTER DATA</p>
    <ul class="space-y-1">
        @foreach ($masterNavigation as $item)
            <li>
                @if ($item['route'] !== null && \Illuminate\Support\Facades\Route::has($item['route']))
                    <a href="{{ route($item['route']) }}"
                       @if ($masterActiveKey === $item['key']) aria-current="page" @endif
                       class="block rounded-lg px-3 py-2 text-sm font-medium {{ $masterActiveKey === $item['key'] ? 'bg-indigo-50 text-indigo-800' : 'text-slate-700 hover:bg-slate-50' }}">
                        {{ $item['label'] }}
                    </a>
                @else
                    <span aria-disabled="true" class="block rounded-lg px-3 py-2 text-sm text-slate-500">
                        {{ $item['label'] }}
                        <span class="mt-1 block text-xs text-slate-500">{{ $item['phase'] }}・未実装</span>
                    </span>
                @endif
            </li>
        @endforeach
    </ul>
</nav>
