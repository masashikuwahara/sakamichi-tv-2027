@extends('media.layouts.app')
@section('title','出演候補の審査')
@section('section','SC-02 / 出演候補')
@section('heading','候補 #'.$c->id.' の審査')
@section('content')
@php
    $input='mt-1 block w-full rounded-md border border-slate-300 bg-white p-2';
    $card='space-y-3 rounded-xl border border-slate-200 bg-white p-5';
    $button='rounded-lg bg-[#2468a7] px-5 py-2 font-bold text-white';
    $labels=['new'=>'新規','awaiting_evidence'=>'根拠待ち','accepted_confirmed'=>'確認済み採用','accepted_provisional'=>'簡易採用','rejected'=>'除外','duplicate'=>'重複'];
    $state=$c->review_status->value;
@endphp
<div class="space-y-4 text-sm">
    <p class="rounded-lg border border-blue-200 bg-blue-50 p-4">保留・除外・重複判定では出演実績は変わりません。採用は根拠待ちの候補から行います。</p>
    <div class="grid gap-4 {{ $target?'lg:grid-cols-2':'' }}">
        @foreach(array_filter([$c,$target]) as $i=>$row)
            <section class="{{ $card }} break-all">
                <h2 class="font-bold">{{ $i?'重複先':'審査対象' }}　<a class="text-blue-700 underline" href="{{ route('media.candidates.show',$row->id) }}">#{{ $row->id }} 詳細</a>　{{ $labels[$row->review_status->value] }} ／ 確認版 {{ $row->review_revision }}</h2>
                <p>{{ $row->raw_member_text ?? 'メンバー記載なし' }}　{{ $row->raw_program_text ?? '番組記載なし' }}　{{ $row->raw_schedule_text }}</p>
                <p>本人ID {{ $row->member_id ?? '未特定' }} ／ 放送回ID {{ $row->episode_id ?? '未特定' }} ／ 実績ID {{ $row->appearance_id ?? '未連携' }}</p>
                @foreach($row->evidenceLinks as $link)
                    <p class="rounded bg-slate-50 p-3">根拠 #{{ $link->evidence_item_id }}　{{ $link->evidenceItem->url }}<br>{{ $link->evidenceItem->excerpt_or_note }}</p>
                @endforeach
            </section>
        @endforeach
    </div>
    @if($state==='awaiting_evidence' && !$target)
        <a class="inline-block {{ $button }}" href="{{ route('media.candidates.approval',$c->id) }}">本人・放送回を照合して採用へ</a>
    @endif
    @if($state!=='duplicate' && (!str_starts_with($state,'accepted_') || $c->requires_recheck_at))
        <form class="{{ $card }}" method="post" action="{{ route('media.candidates.hold',$c->id) }}">
            @csrf
            <input type="hidden" name="expected_revision" value="{{ $c->review_revision }}">
            <h2 class="font-bold">{{ $state==='rejected'?'新しい根拠で再審査':'保留・根拠の追加' }}</h2>
            <details @if($state==='rejected') open @endif>
                <summary class="mb-3 cursor-pointer text-blue-800">根拠を追加（{{ $state==='rejected'?'必須':'任意' }}）</summary>
                @include('media.candidates.proof',['required'=>$state==='rejected','values'=>[]])
            </details>
            <label class="block">保留・再審査の理由<input class="{{ $input }}" name="reason" required maxlength="2000"></label>
            <button class="{{ $button }}">根拠待ちで保存</button>
        </form>
    @endif
    @if($state==='awaiting_evidence')
        <div class="grid gap-4 lg:grid-cols-2">
            <form class="{{ $card }}" method="post" action="{{ route('media.candidates.reject',$c->id) }}">
                @csrf
                <input type="hidden" name="expected_revision" value="{{ $c->review_revision }}">
                <h2 class="font-bold">候補を除外</h2>
                <select class="{{ $input }}" name="reason_code" required aria-label="除外区分">
                    <option value="">除外区分を選択</option>
                    @foreach($reasons as $key=>$text)<option value="{{ $key }}">{{ $text }}</option>@endforeach
                </select>
                <label class="block">理由<input class="{{ $input }}" name="reason" required maxlength="2000"></label>
                <label class="block"><input type="checkbox" name="confirmed" required value="1"> 除外対象と根拠を確認しました</label>
                <button class="rounded-lg border border-red-700 px-4 py-2 font-bold text-red-800">除外を確定</button>
            </form>
            <section class="{{ $card }}">
                <h2 class="font-bold">重複として処理</h2>
                <form method="get" action="{{ route('media.candidates.review',$c->id) }}" class="flex flex-wrap items-end gap-3">
                    <label>重複先の候補ID<input class="{{ $input }}" name="target" inputmode="numeric" pattern="[1-9][0-9]*" required value="{{ $target?->id }}"></label>
                    <button class="{{ $button }}">比較する</button>
                </form>
                @if($target)
                    <form class="space-y-3" method="post" action="{{ route('media.candidates.duplicate',$c->id) }}">
                        @csrf
                        <input type="hidden" name="expected_revision" value="{{ $c->review_revision }}">
                        <input type="hidden" name="target" value="{{ $target->id }}">
                        <input type="hidden" name="target_revision" value="{{ $target->review_revision }}">
                        <label class="block">理由<input class="{{ $input }}" name="reason" required maxlength="2000"></label>
                        <label class="block"><input type="checkbox" required name="confirmed" value="1"> #{{ $c->id }} と #{{ $target->id }} は同じ出演候補です</label>
                        <button class="{{ $button }}">#{{ $target->id }} との重複を確定</button>
                    </form>
                @endif
            </section>
        </div>
    @endif
</div>
@endsection
