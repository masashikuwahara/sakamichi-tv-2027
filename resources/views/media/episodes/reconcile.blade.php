@extends('media.layouts.app')
@section('title','統合・分割の影響確認')
@section('heading','統合・分割の影響確認')
@section('section','SC-06 / 放送回・放送実績')
@section('content')
@php
    $origin=$source['e'];
    $date=static fn($e)=>$e->first_tv_aired_at?->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s') ?? '未登録';
    $button='rounded-lg bg-[#2468a7] px-4 py-2 font-bold text-white';
@endphp
<div class="space-y-4 text-sm">
    @if($errors->any())<div role="alert" class="rounded bg-red-50 p-4 text-red-900">{{ $errors->first() }}　再度プレビューしてください。</div>@endif
    <a class="underline" href="{{ route('media.episodes.show',$origin->id) }}">← {{ $origin->program->canonical_name }}　放送回 #{{ $origin->id }} に戻る</a>
    <p class="rounded-lg border border-blue-200 bg-blue-50 p-4">プレビューでは変更されません。理由を入力し、確定すると保存されます。初回放送と内容の同一性は根拠を開いて確認してください。</p>
    @if(!$ticket)
    <form class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-5" method="post" action="{{ route('media.episodes.merge-preview',$origin->id) }}">
        @csrf
        <input type="hidden" name="version" value="{{ $origin->lock_version }}">
        <label class="min-w-0 flex-1 font-bold">統合先の候補（同じ番組の未統合回）
            <select class="mt-2 block w-full rounded border p-2 font-normal" name="target_episode_id" required>
                <option value="">{{ count($targets) ? '比較する回を選択' : '比較できる回がありません' }}</option>
                @foreach($targets as $t)
                    <option value="{{ $t->id }}" @selected($other && $other['e']->id===$t->id)>#{{ $t->id }}　{{ $t->episode_no }} {{ $t->title }}　{{ $date($t) }}</option>
                @endforeach
            </select>
        </label>
        <button class="{{ $button }} disabled:opacity-50" @disabled(!count($targets))>統合の影響を確認</button>
    </form>
    @endif
    @if($other || $choices!==null)
        <section class="rounded-xl border border-amber-300 bg-amber-50 p-4" role="status">
            <h2 class="font-bold">{{ $other ? '統合' : '分割' }}プレビュー　要確認 {{ count($issues) }} 件</h2>
            @if($choices!==null)
                <p>元の回 {{ count(array_keys($choices,'keep',true)) }} 件 ／ 新しい回 {{ count(array_keys($choices,'move',true)) }} 件</p>
            @endif
            @forelse($issues as $issue)
                <p class="mt-1 break-all">・{{ $issue }}</p>
            @empty
                <p>検査した範囲で矛盾は見つかりませんでした。内容の照合と審査は別途必要です。</p>
            @endforelse
        </section>
    @endif
    <form method="post" action="{{ route('media.episodes.split-preview',$origin->id) }}">
        @csrf
        <input type="hidden" name="version" value="{{ $origin->lock_version }}">
        <div class="grid gap-4 {{ $other ? 'xl:grid-cols-2' : '' }}">
        @foreach(array_filter([$source,$other]) as $i=>$side)
            @php($e=$side['e'])
            <section class="min-w-0 rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="break-all text-base font-bold">{{ $i ? '統合先' : '元の回' }}　<a class="underline" href="{{ route('media.episodes.show',$e->id) }}">#{{ $e->id }} {{ $e->episode_no }} {{ $e->title }}</a></h2>
                <p class="my-2">初回（JST） {{ $date($e) }}　初回根拠 {{ $e->first_tv_evidence_item_id ?? 'なし' }} ／ 冠根拠 {{ $e->crown_override_evidence_item_id ?? 'なし' }}</p>
                <p class="mb-3 text-slate-600">関連明細 {{ count($side['rows']) }} 件（取消済みを含む）{{ !$other ? '　分割する場合は各明細の割当先を選択してください。' : '' }}</p>
                @foreach($side['rows'] as $key=>$row)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 py-3">
                        <div class="min-w-0 break-all">{{ $row['label'] }}
                            <p class="text-xs text-slate-600">根拠ID　{{ implode('、',$row['proofs']) ?: 'なし' }}</p>
                        </div>
                        @if(!$other && $ticket)
                            <strong>{{ $choices[$key]==='move'?'新しい回へ移す':'元の回に残す' }}</strong>
                        @elseif(!$other)
                            <select class="rounded border p-2" aria-label="{{ $row['label'] }}" name="choices[{{ $key }}]">
                                <option value="">未割当</option>
                                <option value="keep" @selected(($choices[$key]??null)==='keep')>元の回に残す</option>
                                <option value="move" @selected(($choices[$key]??null)==='move')>新しい回へ移す</option>
                            </select>
                        @endif
                    </div>
                @endforeach
            </section>
        @endforeach
        </div>
        @if($other || $ticket)
            <a class="mt-4 inline-block underline" href="{{ route('media.episodes.review',$origin->id) }}">統合先・分割の割り当てを選び直す</a>
        @elseif($source['rows'])
            <button class="mt-4 {{ $button }}">分割の影響を確認</button>
        @endif
    </form>
    @if($ticket)
        @include('media.episodes.confirm')
    @endif
</div>
@endsection
