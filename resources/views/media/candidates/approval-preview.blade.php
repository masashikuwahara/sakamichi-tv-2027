@extends('media.layouts.app')
@section('title','採用前の判定')
@section('section','SC-02 / 出演候補')
@section('heading','候補 #'.$c->id.' の採用確認')
@section('content')
<div class="max-w-5xl space-y-4 text-sm">
    <section class="space-y-3 rounded-xl border border-slate-200 bg-white p-5">
        <h2 class="break-all text-lg font-bold">{{ $member->canonical_name }}　{{ $e->program->canonical_name }}　{{ $e->episode_no }} {{ $e->title }}</h2>
        <p>{{ \App\Services\Media\CandidateReviewService::QUALITY[$input['quality']] }} ／ {{ \App\Services\Media\CandidateReviewService::TYPES[$input['type']] }} ／ {{ \App\Services\Media\CandidateReviewService::BASIS[$input['basis']] }}</p>
        <p class="break-all">原表記　{{ $c->raw_member_text }}　{{ $c->raw_program_text }}　{{ $c->raw_schedule_text }}</p>
        <p>選択した本人 #{{ $member->id }} ／ 番組 #{{ $e->program_id }} ／ 放送回 #{{ $e->id }}</p>
        @if($warnings)
            <div class="rounded-lg bg-amber-50 p-3 text-amber-900">
                @foreach($warnings as $warning)<p class="font-bold">{{ $warning }}</p>@endforeach
                <p>特定できない場合は審査に戻り、根拠待ちを維持してください。</p>
            </div>
        @endif
        @foreach($items as $item)
            <p class="break-all rounded bg-slate-50 p-3">根拠 #{{ $item->id }}　{{ $item->url }}<br>{{ $item->excerpt_or_note }}</p>
        @endforeach
        @foreach($e->broadcasts as $b)
            @if(in_array($b->id,$result['broadcast_ids'],true))
                <p>{{ $b->channel->name }}（{{ ['terrestrial'=>'地上波','bs'=>'BS','cs'=>'CS'][$b->channel->broadcast_type->value] }}）　{{ $b->actual_start_at->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s') }} 放送済み</p>
            @endif
        @endforeach
        <a class="mr-4 text-blue-700 underline" target="_blank" rel="noopener" href="{{ route('media.members.show',$member->id) }}">本人 #{{ $member->id }} の情報</a>
        <a class="text-blue-700 underline" target="_blank" rel="noopener" href="{{ route('media.episodes.show',$e->id) }}">放送回 #{{ $e->id }} と初回根拠を確認</a>
    </section>
    @include('media.candidates.eligibility')
    @if($ticket)
        <form method="post" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5" action="{{ route('media.candidates.approve',$c->id) }}">
            @csrf
            <input type="hidden" name="ticket" value="{{ $ticket }}">
            <label class="block"><input type="checkbox" name="checked" required value="1"> 放送後に本人・当該回・実放送と出典を照合し、出演内容と形態を確認しました。</label>
            <label class="block"><input type="checkbox" name="quality_checked" required value="1">
                {{ $input['quality']==='confirmed'?'公式の回別記録等で本人出演を確認しました。':'公式の具体的な本人出演日と放送実績が一致し、未視聴・推定部分を理由に記載します。' }}
            </label>
            @if($warnings)
                <label class="block"><input type="checkbox" name="resolved" value="1" required> 一致候補と公式出典を照合し、本人・番組・当該回を特定しました。</label>
            @endif
            @if($a)
                <label class="block font-bold"><input type="checkbox" name="existing" required value="1"> 既存実績 #{{ $a->id }} {{ $mode==='attach'?'に根拠を追加します。件数は増えません。':'を同じIDで再採用します。' }}</label>
            @endif
            @if($result['decision']==='excluded')
                <label class="block font-bold text-amber-900"><input type="checkbox" name="excluded" required value="1"> 2027年の集計対象外として履歴を保存します。</label>
            @endif
            <label class="block">採用理由（必須）<textarea class="mt-1 block w-full rounded border border-slate-300 p-2" required name="reason" maxlength="2000"></textarea></label>
            <button class="rounded-lg bg-[#2468a7] px-5 py-2 font-bold text-white">採用を確定</button>
        </form>
    @else
        <p class="rounded bg-amber-50 p-4">未確認事項があるため保存できません。候補は根拠待ちのままです。</p>
    @endif
    <div><a class="mr-4 underline" href="{{ route('media.candidates.approval',$c->id) }}">照合をやり直す</a><a class="underline" href="{{ route('media.candidates.review',$c->id) }}">審査に戻る</a></div>
</div>
@endsection
