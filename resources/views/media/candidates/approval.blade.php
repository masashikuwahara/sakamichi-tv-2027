@extends('media.layouts.app')
@section('title','出演候補の照合')
@section('section','SC-02 / 出演候補')
@section('heading','候補 #'.$c->id.' の採用準備')
@section('content')
@php
    $input='mt-1 block w-full rounded border border-slate-300 bg-white p-2';
    $card='space-y-3 rounded-xl border border-slate-200 bg-white p-5';
@endphp
<form class="max-w-5xl space-y-4 text-sm" method="post" action="{{ route('media.candidates.approval-preview',$c->id) }}">
    @csrf
@include('media.candidates.schedule-matches')
    <input type="hidden" name="expected_revision" value="{{ $c->review_revision }}">
    <div class="{{ $card }}">
        <h2 class="font-bold">原表記と照合</h2>
        <p class="break-all">{{ $c->raw_member_text }}　{{ $c->raw_program_text }}　{{ $c->raw_schedule_text }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach(['member'=>'本人','program'=>'番組'] as $key=>$label)
                @php($ids=$matches[$key]['candidates'])
                <section class="space-y-1 rounded-lg border border-slate-200 p-3">
                    <h3 class="font-bold">{{ $label }}の一致候補　{{ count($ids) }} 件</h3>
                    @if(count($ids)>1)
                        <p class="font-bold text-amber-900">複数一致。公式出典で特定できるまで根拠待ちにしてください。</p>
                    @endif
                    @forelse($ids as $matchId)
                        <a class="block break-all text-blue-800 underline" target="_blank" rel="noopener" href="{{ route($key==='member'?'media.members.show':'media.programs.show',$matchId) }}">#{{ $matchId }}　{{ $names[$key][$matchId]??'情報を再確認' }}</a>
                    @empty
                        <p>一致なし。原表記と出典を確認してください。</p>
                    @endforelse
                </section>
            @endforeach
        </div>
        <p>登録名・別名等の正規化後の完全一致を先頭に表示します。番組名の一致だけでは放送回を特定できません。</p>
        <label class="block">本人<select name="member_id" class="{{ $input }}" required>
            <option value="">本人を特定してください</option>
            @foreach($members as $m)
                <option value="{{ $m->id }}" @selected($c->member_id===$m->id)>{{ in_array($m->id,$matches['member']['candidates'],true)?'【氏名一致】':'' }}#{{ $m->id }}　{{ $m->canonical_name }}</option>
            @endforeach
        </select></label>
        <label class="block">放送回（初回日時 JST）<select name="episode_id" class="{{ $input }}" required>
            <option value="">同じ内容の放送回を選択してください</option>
            @foreach($episodes as $e)
                <option value="{{ $e->id }}" @selected($c->episode_id===$e->id)>@if(in_array($e->id,$suggestions['episodeIds']??[],true))【開始日時一致】@endif{{ in_array($e->program_id,$matches['program']['candidates'],true)?'【番組一致】':'' }}#{{ $e->id }}　{{ $e->program->canonical_name }}（番組 #{{ $e->program_id }}）　{{ $e->episode_no }} {{ $e->title }}　{{ $e->first_tv_aired_at?->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s') ?? '未確認' }}</option>
            @endforeach
        </select></label>
        <div class="grid gap-3 md:grid-cols-3">
            @foreach(['type'=>['出演形態',\App\Services\Media\CandidateReviewService::TYPES],'quality'=>['採用品質',\App\Services\Media\CandidateReviewService::QUALITY],'basis'=>['内容',\App\Services\Media\CandidateReviewService::BASIS]] as $key=>[$label,$choices])
                <label>{{ $label }}<select name="{{ $key }}" class="{{ $input }}" required>
                    <option value="">選択してください</option>
                    @foreach($choices as $value=>$text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                </select></label>
            @endforeach
        </div>
        <p>ドラマは話別、音楽番組は独立した個人企画を確認します。グループ歌唱は個人の出演に含めません。</p>
    </div>
    <section class="{{ $card }}">
        <h2 class="font-bold">本人と当該回を裏付ける根拠を選択</h2>
        @forelse($c->evidenceLinks as $link)
            @php($item=$link->evidenceItem)
            <label class="block break-all rounded-lg bg-slate-50 p-3">
                <input type="checkbox" name="evidence_ids[]" value="{{ $item->id }}" @disabled(!in_array($link->evidence_role->value,['primary','supporting'],true))>
                #{{ $item->id }} {{ \App\Services\Media\Rules\CrownExclusionPolicy::official($item,'appearance')?'公式の出演根拠':'補足情報' }}
                ／ {{ $link->evidence_role->value }}　{{ $item->url }}<br>{{ $item->excerpt_or_note }}
            </label>
        @empty <p>審査画面で根拠を追加してください。</p> @endforelse
    </section>
    <button class="mr-4 rounded-lg bg-[#2468a7] px-5 py-2 font-bold text-white">採用前の判定を確認</button>
    <a class="underline" href="{{ route('media.candidates.review',$c->id) }}">審査に戻る</a>
</form>
@endsection
