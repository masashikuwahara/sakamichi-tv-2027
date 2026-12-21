@extends('media.layouts.app')
@section('title', $airing ? '局別放送の登録・編集' : '放送回の登録・編集')
@section('heading', ($airing ? '局別放送' : '放送回').(($airing ? $broadcast : $episode) ? 'を編集' : 'を登録'))
@section('section','SC-06 / 放送回・放送実績')
@section('content')
@php
    $row = $airing ? $broadcast : $episode;
    $back = $episode ? route('media.episodes.show',$episode->id) : route('media.episodes.index');
    $action = $airing
        ? ($row ? route('media.episodes.broadcasts.update',[$episode->id,$row->id]) : route('media.episodes.broadcasts.store',$episode->id))
        : ($row ? route('media.episodes.update',$episode->id) : route('media.episodes.store'));
    $retry = old('edit_target') === $target;
    $field = static fn($key,$default=null) => $retry ? old($key,'') : $default;
    $time = static fn($at) => $at?->setTimezone('Asia/Tokyo')->format('Y-m-d H:i:s.u');
    $input = 'mt-1 block w-full min-w-0 rounded-lg border border-slate-300 bg-white p-2.5 font-normal';
    $panel = 'space-y-4 rounded-xl border border-slate-200 bg-white p-5';
    $ready = $episode ? (!$airing || count($options['channels'])) : count($options['programs']);
@endphp
<div class="max-w-4xl space-y-4 text-sm">
    <a class="inline-block text-blue-700 underline" href="{{ $back }}">戻る</a>
    @if(!$ready)
        <p class="rounded-xl bg-amber-50 p-5">先に<a class="text-blue-800 underline" href="{{ route($airing?'media.channels.create':'media.programs.create') }}">{{ $airing?'放送局':'番組' }}を登録</a>してください。</p>
    @else
    @if($retry)
        <p class="rounded-lg bg-amber-50 p-3">新規根拠と確認チェックは再入力してください。古い画面の場合は詳細に戻って開き直してください。</p>
    @endif
    <form class="space-y-4" method="post" action="{{ $action }}" autocomplete="off">
        @csrf
        @if($row)
            @method('PATCH')
        @endif
        @if($episode)
            <input type="hidden" name="expected_lock_version" value="{{ $field('expected_lock_version',$episode->lock_version) }}">
            <div class="rounded-lg bg-blue-50 p-4 font-bold">{{ $episode->program->canonical_name }}　#{{ $episode->id }}　{{ $episode->title }}</div>
        @endif
        @if($broadcast)
            <input type="hidden" name="expected_row_lock_version" value="{{ $field('expected_row_lock_version',$broadcast->lock_version) }}">
        @endif
        <section class="{{ $panel }}">
            <h2 class="text-base font-bold">{{ $airing ? '放送局と種別' : '番組と放送内容' }}</h2>
            @if(!$episode)
                <label class="block">番組（必須）
                    <select class="{{ $input }}" name="program_id" required>
                        <option value="">選択してください</option>
                        @foreach($options['programs'] as $program)
                            <option value="{{ $program->id }}" @selected((string)$field('program_id')===(string)$program->id)>{{ $program->canonical_name }}（#{{ $program->id }}）</option>
                        @endforeach
                    </select>
                </label>
            @endif
            @if(!$row)
                <label class="block">{{ $airing ? '局別放送識別子（この回の中で一意）' : '内容識別子（この番組の中で一意）' }}（必須）
                    <input class="{{ $input }}" name="identifier" required value="{{ $field('identifier') }}" placeholder="{{ $airing ? '例　station-a-original-01' : '例　season2-episode015' }}">
                </label>
                <p class="text-xs text-slate-600">変更される予定時刻だけで識別しないでください。前後の空白を除き、大文字と小文字を区別します。登録後はハッシュだけを保存します。</p>
            @else
                <p class="break-all text-xs text-slate-600">識別キー（変更不可）　{{ $airing ? $row->broadcast_key : $row->logical_episode_key }}</p>
            @endif
            @if($airing)
                <label class="block">放送局（必須）
                    <select class="{{ $input }}" name="channel_id" required>
                        <option value="">選択してください</option>
                        @foreach($options['channels'] as $channel)
                            <option value="{{ $channel->id }}" @selected((string)$field('channel_id',$row?->channel_id)===(string)$channel->id)>{{ $channel->name }}　{{ $channel->region }}（#{{ $channel->id }}）</option>
                        @endforeach
                    </select>
                </label>
                @php($selects = ['broadcast_kind'=>['放送種別',$options['broadcast_kind']], 'air_status'=>['放送状況',$options['air_status']]])
            @else
                <div class="grid gap-4 sm:grid-cols-3">
                    <label>放送回番号<input class="{{ $input }}" name="episode_no" maxlength="64" value="{{ $field('episode_no',$row?->episode_no) }}"></label>
                    <label class="sm:col-span-2">タイトル<input class="{{ $input }}" name="title" maxlength="255" value="{{ $field('title',$row?->title) }}"></label>
                </div>
                @php($selects = ['content_variant'=>['内容区分',['standard'=>'通常','new_revision'=>'新規改訂','special'=>'特別編','unknown'=>'不明']], 'genre_override'=>['ジャンル',[''=>'番組に従う']+$options['genres']]])
            @endif
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach($selects as $key=>[$label,$choices])
                    <label>{{ $label }}
                        <select name="{{ $key }}" class="{{ $input }}">
                            @foreach($choices as $value=>$text)
                                <option value="{{ $value }}" @selected($field($key,$row?->{$key}?->value ?? ($key==='genre_override'?'':'unknown'))===$value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            </div>
            @if($airing)
                <label class="block">再放送元（再放送の場合のみ）
                    <select name="rerun_of_broadcast_id" class="{{ $input }}">
                        <option value="">指定なし</option>
                        @foreach($episode->broadcasts as $other)
                            @if($other->id!==$row?->id && $other->air_status->value==='aired')
                                <option value="{{ $other->id }}" @selected((string)$field('rerun_of_broadcast_id',$row?->rerun_of_broadcast_id)===(string)$other->id)>#{{ $other->id }}　{{ $other->channel->name }}　{{ $time($other->actual_start_at) }}</option>
                            @endif
                        @endforeach
                    </select>
                </label>
            @else
                <label class="block">備考<textarea class="{{ $input }}" name="notes" maxlength="10000">{{ $field('notes',$row?->notes) }}</textarea></label>
            @endif
        </section>
        <section class="{{ $panel }}">
            <h2 class="text-base font-bold">{{ $airing ? '予定と実放送' : '初回TV放送' }}（JST）</h2>
            <p>日付と時刻を入力してください。例　2026-12-31 25:30 → 2027-01-01 01:30</p>
            @if($airing)
                <p>放送済みの場合は実開始と実終了が必須です。予定は確定した初回日時に反映されません。</p>
                <label class="block">番組表の原文<input class="{{ $input }}" name="original_schedule_text" maxlength="255" value="{{ $field('original_schedule_text',$row?->original_schedule_text) }}"></label>
                @php($dates = ['scheduled_start_at'=>'予定開始','actual_start_at'=>'実開始','actual_end_at'=>'実終了'])
            @else
                <label class="block">初回の確認状況
                    <select name="first_tv_verification" class="{{ $input }}">
                        @foreach($options['first_tv_verification'] as $value=>$text)
                            <option value="{{ $value }}" @selected($field('first_tv_verification',$row?->first_tv_verification->value ?? 'unknown')===$value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </label>
                <p>未確認なら日時・根拠を空欄にします。確認済み・簡易採用には初回の実放送日時と公式根拠が必要です。</p>
                @php($dates = ['first_tv_aired_at'=>'初回実放送日時'])
            @endif
            <div class="grid gap-3 md:grid-cols-2">
                @foreach($dates as $name=>$label)
                    <label>{{ $label }}<input class="{{ $input }}" name="{{ $name }}" placeholder="YYYY-MM-DD HH:mm" value="{{ $field($name,$time($row?->{$name})) }}"></label>
                @endforeach
            </div>
        </section>
        @include('media.episodes.proof-form')
        <section class="{{ $panel }}">
            <label class="block">保存理由（必須・監査記録）<textarea class="{{ $input }}" name="reason" required maxlength="2000">{{ $field('reason') }}</textarea></label>
            <div class="flex items-center gap-5">
                <button class="rounded-lg bg-[#2468a7] px-6 py-3 font-bold text-white">{{ $row?'変更を保存':'登録する' }}</button>
                <a class="text-blue-700 underline" href="{{ $back }}">キャンセル</a>
            </div>
        </section>
    </form>
    @endif
</div>
@endsection
