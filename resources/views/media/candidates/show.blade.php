@extends('media.layouts.app')
@section('title','出演候補の詳細')
@section('heading','出演候補 #'.$candidate->id)
@section('section','SC-02 / 候補詳細')
@section('content')
@php
    $c=$candidate;
    $e=$c->episode;
    $a=$c->appearance;
    $s=$c->sourceRecord;
    $date=static fn($at)=>$at?->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s') ?? '未記録';
    $card='min-w-0 space-y-3 rounded-xl border border-slate-200 bg-white p-5 break-all';
    $heading='border-b border-slate-200 pb-3 text-base font-bold';
@endphp
<a class="text-sm text-blue-700 underline" href="{{ route('media.candidates.index') }}">← 出演候補一覧</a>
<div class="my-4 flex flex-wrap items-center gap-3 rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm">
    <strong>{{ $options['review_status'][$c->review_status->value] }}</strong>
    <span>確認版 {{ $c->review_revision }}</span>
    <span>候補の根拠 {{ $c->evidence_links_count }} 件</span>
    @if($c->requires_recheck_at)<strong class="break-all text-amber-900">要再照合　{{ $date($c->requires_recheck_at) }}　{{ $c->recheck_reason }}</strong>@endif
    <span class="ml-auto">参照専用 ／ 日時はJST</span>
</div>
@include('media.candidates.schedule-matches')
<div class="grid items-start gap-4 text-sm xl:grid-cols-3">
    <section class="{{ $card }}">
        <h2 class="{{ $heading }}">取得情報と原表記</h2>
        @foreach(['raw_member_text'=>'メンバー','raw_program_text'=>'番組','raw_schedule_text'=>'放送日時'] as $key=>$label)
            <div><p class="text-xs text-slate-600">{{ $label }}</p><p class="whitespace-pre-wrap">{{ $c->$key ?? '未記録' }}</p></div>
        @endforeach
        <p class="text-xs text-slate-600">候補キー　{{ $c->candidate_key }}</p>
        <h3 class="border-t pt-3 font-bold">収集元と変更履歴</h3>
        @if($s)
            <p>{{ $s->sourceDefinition->code }} ／ レコード #{{ $s->id }}</p>
            <p>{{ $s->canonical_url }}</p>
            <p>初回取得　{{ $date($s->first_seen_at) }}<br>最終取得　{{ $date($s->last_seen_at) }}</p>
            @if($s->missing_since_at)<p>未検出開始　{{ $date($s->missing_since_at) }}</p>@endif
            @forelse($s->versions as $v)
                <details class="rounded bg-slate-50 p-3">
                    <summary class="cursor-pointer font-semibold text-blue-800">第{{ $v->version_no }}版　{{ $date($v->first_seen_at) }}</summary>
                    <p class="my-2 text-xs">版ID #{{ $v->id }}　{{ $v->content_hash }}</p>
                    <p class="text-xs">正規化済みの取得内容</p>
                    <pre class="mt-1 max-h-64 overflow-auto whitespace-pre-wrap text-xs">{{ json_encode($v->normalized_payload,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) }}</pre>
                </details>
            @empty <p>取得版なし</p> @endforelse
        @else <p>収集元レコードは紐づいていません。</p> @endif
    </section>
    <section class="{{ $card }}">
        <h2 class="{{ $heading }}">本人・番組・放送の照合</h2>
        @if($c->member)
            <a class="block font-bold text-blue-700 underline" href="{{ route('media.members.show',$c->member_id) }}">#{{ $c->member_id }} {{ $c->member->canonical_name }}</a>
            @foreach($c->member->memberships as $m)
                <p class="text-xs">{{ $m->group->name }}（{{ $m->verification_status->value==='verified'?'確認済み':'未確認' }}） {{ $date($m->started_at) }} 〜 {{ $m->ended_at?$date($m->ended_at):'終了未設定' }}</p>
            @endforeach
        @else <p>本人未特定</p> @endif
        @if($e)
            <a class="block font-bold text-blue-700 underline" href="{{ route('media.episodes.show',$e->id) }}">#{{ $e->id }} {{ $e->program->canonical_name }}　{{ $e->episode_no }} {{ $e->title }}</a>
            @if($e->merged_into_episode_id)<p>統合済み ／ 統合先 #{{ $e->merged_into_episode_id }}</p>@endif
            <p>初回放送　{{ $date($e->first_tv_aired_at) }}<br>{{ $options['quality'][$e->first_tv_verification->value]??'未確認' }}</p>
            @if($e->firstTvEvidence)<p>初回根拠 #{{ $e->firstTvEvidence->id }}　{{ $e->firstTvEvidence->url }}</p>@else <p>初回根拠なし</p> @endif
            @forelse($e->broadcasts as $b)
                <div class="rounded bg-slate-50 p-3">
                    <strong>{{ $b->channel->name }} ／ {{ $options['medium'][$b->channel->broadcast_type->value] }} ／ {{ $options['air'][$b->air_status->value] }}</strong>
                    <p>予定　{{ $date($b->scheduled_start_at) }}</p>
                    <p>実績　{{ $date($b->actual_start_at) }} 〜 {{ $date($b->actual_end_at) }}</p>
                    <p>放送根拠 {{ $b->evidenceLinks->count() }} 件</p>
                </div>
            @empty <p>局別放送なし</p> @endforelse
        @else <p>放送回未特定</p> @endif
        <h3 class="border-t pt-3 font-bold">候補に紐づく根拠</h3>
        @forelse($c->evidenceLinks as $link)
            @php($item=$link->evidenceItem)
            <div class="space-y-1 rounded bg-slate-50 p-3">
                <strong>#{{ $item->id }} {{ $options['sources'][$item->source_class->value] }}</strong>
                <p>種別 {{ $options['kind'][$item->evidence_kind->value] }} ／ {{ $options['role'][$link->evidence_role->value] }}</p>
                @if($item->sourceRecordVersion)<p>出典レコード #{{ $item->sourceRecordVersion->source_record_id }} 第{{ $item->sourceRecordVersion->version_no }}版</p>@endif
                <p>{{ $item->url }}</p><p class="whitespace-pre-wrap">{{ $item->excerpt_or_note }}</p>
                <p class="text-xs">掲載　{{ $date($item->published_at) }}<br>確認　{{ $date($item->observed_at) }}</p>
            </div>
        @empty <p>候補の根拠なし</p> @endforelse
    </section>
    <section class="{{ $card }}">
        <h2 class="{{ $heading }}">審査状況と出演実績</h2>
        <p>候補の内容　{{ $options['basis'][$c->content_basis->value] }}</p>
        <p>理由　{{ $c->reason_code }} {{ $c->reason ?? '未記録' }}</p>
        @if($a)
            @include('media.candidates.eligibility',['result'=>$eligibility])
            <div class="space-y-2 rounded bg-slate-50 p-3">
                <strong>出演実績 #{{ $a->id }} ／ {{ $a->lifecycle_status->value==='revoked'?'取消済み':'有効' }}</strong>
                <p>メンバー #{{ $a->member_id }} ／ 放送回 #{{ $a->episode_id }}</p>
                @if($a->episode_id!==$c->episode_id || $a->member_id!==$c->member_id)<p class="text-amber-900">候補と実績の紐付けを確認してください。</p>@endif
                <p>所属　{{ $a->memberMembership?->group?->name ?? '未記録' }}</p>
                <p>出演形態　{{ $options['type'][$a->appearance_type->value] }}</p>
                <p>採用品質　{{ $options['quality'][$a->verification_status->value] }}</p>
                <p>内容　{{ $options['basis'][$a->content_basis->value] }}</p>
                <p>承認　{{ $date($a->approved_at) }} ／ 実績の根拠 {{ $a->evidenceLinks->count() }} 件</p>
            </div>
        @else <p>出演実績は未連携です。</p> @endif
        @if($c->review_status->value!=="duplicate" && (!str_starts_with($c->review_status->value,"accepted_") || $c->requires_recheck_at))
        <a class="inline-block rounded-lg bg-[#2468a7] px-4 py-2 font-bold text-white" href="{{ route("media.candidates.review",$c->id) }}">候補を審査</a>
        @endif
        <p class="rounded bg-blue-50 p-3">集計結果の更新は別工程です。</p>
        <h3 class="font-bold">候補の操作履歴</h3>
        @forelse($history as $action)
            <div class="border-t pt-2"><p>{{ $date($action->created_at) }}　{{ $action->action }}</p><p>{{ $action->reason }}</p></div>
        @empty <p>操作履歴なし</p> @endforelse
    </section>
</div>
@endsection
