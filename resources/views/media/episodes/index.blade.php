@extends('media.layouts.app')
@section('title','放送回・放送実績')
@section('heading','放送回・放送実績')
@section('section','SC-06 / 内容回一覧')
@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
<a class="order-last rounded-lg bg-[#2468a7] px-4 py-2 text-sm font-bold text-white" href="{{ route('media.episodes.create') }}">＋ 放送回を登録</a>
<p class="text-sm text-slate-600">同じ内容の放送を1行にまとめています。局別の予定、再放送、遅れ放送は詳細で確認できます。</p>
</div>
<form action="{{ route('media.episodes.index') }}" method="get" class="mb-6 space-y-4 rounded-xl border border-slate-200 bg-white p-5 text-sm">
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach(['program_id'=>'番組','first_tv_verification'=>'初回の確認状況','channel_id'=>'放送局','broadcast_kind'=>'放送種別','air_status'=>'放送状況','sort'=>'並び順','per_page'=>'表示件数'] as $key=>$label)
            <label class="min-w-0">{{ $label }}
                <select class="mt-1 block w-full rounded-md border border-slate-300 p-2" name="{{ $key }}">
                    @if(!in_array($key,['sort','per_page'],true))
                        <option value="">すべて</option>
                    @endif
                    @foreach($options[$key] as $value=>$text)
                        <option value="{{ $value }}" @selected((string)($filters[$key] ?? ($key==='per_page' ? 50 : '')) === (string)$value)>{{ $text }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        <label>放送回番号（完全一致）<input class="mt-1 block w-full rounded-md border border-slate-300 p-2" name="episode_no" maxlength="64" value="{{ $filters['episode_no'] ?? '' }}"></label>
    </div>
    <div class="flex flex-wrap items-end gap-4">
        @foreach(['from'=>'初回日時・開始以上','until'=>'初回日時・終了未満'] as $key=>$label)
            <label>{{ $label }}（JST）<input type="datetime-local" name="{{ $key }}" value="{{ $filters[$key] ?? '' }}" class="mt-1 block max-w-full rounded-md border border-slate-300 p-2"></label>
        @endforeach
        <button class="rounded-lg bg-[#2468a7] px-6 py-2 font-semibold text-white">検索</button>
        <a class="p-2 text-blue-700 underline" href="{{ route('media.episodes.index') }}">条件をクリア</a>
    </div>
</form>
<div class="mb-3 flex flex-wrap items-center justify-between gap-2">
    <h2 class="font-bold">放送回　{{ number_format($episodes->total()) }} 件</h2>
    <span class="text-xs text-slate-600">統合元を除く。人数は取消を除いた登録人数で、集計結果とは異なります。</span>
</div>
<div class="mb-4 overflow-x-auto rounded-xl border border-slate-200 bg-white">
<table class="w-full text-left text-sm">
    <thead class="whitespace-nowrap bg-slate-100"><tr>
        @foreach(['番組・放送回','初回TV放送（JST）','初回確認','局別放送','登録人数'] as $label)
            <th class="p-3" scope="col">{{ $label }}</th>
        @endforeach
    </tr></thead>
    <tbody>
    @forelse($episodes as $episode)
        <tr class="border-t border-slate-200 hover:bg-blue-50">
            <td class="min-w-48 p-3">
                <a class="font-bold text-blue-700 underline" href="{{ route('media.episodes.show',$episode->id) }}">{{ $episode->program->canonical_name }}　{{ $episode->episode_no ?? 'ID '.$episode->id }}</a>
                <div class="break-all">{{ $episode->title }}</div>
                <details class="mt-1 text-xs text-slate-500"><summary class="cursor-pointer">内容キー</summary><code class="break-all">{{ $episode->logical_episode_key }}</code></details>
            </td>
            <td class="whitespace-nowrap p-3">{{ $episode->first_tv_aired_at?->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s') ?? '未登録' }}</td>
            <td class="whitespace-nowrap p-3">@include('media.episodes.quality')</td>
            <td class="p-3">{{ $episode->broadcasts_count }}</td>
            <td class="p-3">{{ $episode->active_people_count }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="p-8 text-center text-slate-600">{{ $filters ? '条件に合う放送回はありません。' : '表示できる放送回はまだありません。' }}</td></tr>
    @endforelse
    </tbody>
</table>
</div>
{{ $episodes->links() }}
@endsection
