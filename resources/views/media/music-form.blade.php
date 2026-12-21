@extends('media.layouts.app')
@section('title','音楽歌唱別枠')
@section('heading','音楽歌唱別枠')
@section('section','SC-07 / 歌唱台帳')
@section('content')
@php
    $card='space-y-4 rounded-xl border border-slate-200 bg-white p-5';
    $input='mt-1 block w-full rounded-md border border-slate-300 bg-white p-2';
    $button='inline-block rounded-lg bg-[#2468a7] px-4 py-2 font-bold text-white';
    $link='text-blue-800 underline';
    $quality=\App\Services\Media\CandidateReviewService::QUALITY;
    $date=fn($e)=>$e->first_tv_aired_at?->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s')??'未確定';
@endphp
<div class="space-y-4 text-sm">
<a class="{{ $link }}" href="{{ route('media.music.index') }}">← 歌唱台帳</a>
@if(isset($message))
<p role="alert" class="{{ $card }}">{{ $message }}</p>
<a class="{{ $link }}" href="{{ $id?route('media.music.show',$id):route('media.music.create') }}">記録を確認し直す</a>
@elseif(isset($episodes))
<form class="{{ $card }}">
<h2 class="font-bold">歌唱した内容回を選択</h2>
<label class="block">初回放送（JST）・番組・内容回<select class="{{ $input }}" name="episode_id" required>
<option value="">放送回を選択</option>
@foreach($episodes as $e)<option value="{{ $e->id }}">#{{ $e->id }}　{{ $date($e) }} ／ {{ $e->program->canonical_name }} {{ $e->episode_no }} {{ $e->title }}</option>@endforeach
</select></label>
<p>再放送や遅れ放送は同じ内容回にまとめます。放送回がない場合は先にSC-06で登録してください。</p>
<button class="{{ $button }}">登録状況を確認</button>
</form>
@else
<div class="grid items-start gap-4 lg:grid-cols-2">
<section class="{{ $card }}">
<h2 class="text-lg font-bold">{{ $episode->program->canonical_name }}</h2>
<p>内容回 #{{ $episode->id }}　{{ $episode->episode_no }} {{ $episode->title }}<br>初回放送（JST） {{ $date($episode) }}</p>
@if($p)
<h3 class="font-bold">{{ $p->group->name }} ／ {{ $quality[$p->verification_status->value] }} ／ {{ $p->lifecycle_status->value==='active'?'有効':'取消済み' }}</h3>
<p>歌唱記録 #{{ $p->id }}　{{ $p->songs->count() }}曲</p>
<ol class="break-all">@foreach($p->songs as $song)<li>{{ $song->performance_order }}. {{ $song->song_title }}</li>@endforeach</ol>
<div class="break-all rounded-lg bg-slate-50 p-3">出典 #{{ $p->evidence_item_id }}　{{ \App\Services\Media\MusicPerformanceService::SOURCES[$p->evidenceItem->source_class->value]??$p->evidenceItem->source_class->value }}<br>{{ $p->evidenceItem->url }}<br>{{ $p->evidenceItem->excerpt_or_note }}</div>
<h3 class="font-bold">操作履歴（JST）</h3>
@foreach($history as $h)<p class="break-all">{{ $h->created_at->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s') }}　{{ ['create'=>'登録','append_songs'=>'楽曲追記'][$h->action]??$h->action }}<br>{{ $h->reason }}</p>@endforeach
@else
<h3 class="font-bold">この回の登録状況</h3>
@forelse($episode->groupPerformances as $existing)
<a class="{{ $link }} block" href="{{ route('media.music.show',$existing->id) }}">{{ $existing->group->name }} ／ #{{ $existing->id }} 詳細</a>
@empty<p>登録済みのグループはありません。</p>@endforelse
<a class="{{ $link }} block" href="{{ route('media.music.create') }}">放送回を選び直す</a>
@endif
<p class="rounded-lg bg-blue-50 p-3">歌唱は個人出演に加算しません。独立した個人企画の出演はSC-02で別途審査してください。</p>
</section>
@if($episode->merged_into_episode_id || ($p && ($p->lifecycle_status->value!=='active' || !\App\Services\Media\Rules\CrownExclusionPolicy::official($p->evidenceItem,'performance'))))
<p class="{{ $card }}">参照専用です。統合状態、有効性、歌唱の公式根拠をご確認ください。</p>
@else
<form class="{{ $card }}" method="post" action="{{ $p?route('media.music.append',$p->id):route('media.music.store') }}">
@csrf
<input type="hidden" name="episode_id" value="{{ $episode->id }}"><input type="hidden" name="revision" value="{{ $revision }}">
<h2 class="text-lg font-bold">{{ $p?'曲目の末尾に追記':'歌唱を登録' }}</h2>
@if(!$p)
<div class="grid gap-3 sm:grid-cols-2">
<label>グループ<select name="group_id" class="{{ $input }}" required><option value="">選択してください</option>
@foreach($groups as $g)<option value="{{ $g->id }}" @disabled($episode->groupPerformances->contains('group_id',$g->id))>{{ $g->name }}</option>@endforeach
</select></label>
<label>品質<select name="quality" class="{{ $input }}" required><option value="">選択してください</option>
@foreach($quality as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach
</select></label></div>
<label class="block">出典区分<select name="source_class" class="{{ $input }}" required><option value="">選択してください</option>
@foreach(\App\Services\Media\MusicPerformanceService::SOURCES as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach
</select></label>
<label class="block">公式出典URL<input type="url" required name="url" maxlength="2048" class="{{ $input }}"></label>
<label class="block">歌唱の確認内容<textarea name="excerpt_or_note" required maxlength="10000" class="{{ $input }}"></textarea></label>
@endif
<label class="block">曲名（歌唱順に1行1曲・各255文字以内）<textarea name="songs" rows="4" class="{{ $input }}" @required($p!==null)></textarea></label>
<label class="block">操作理由<textarea required name="reason" maxlength="2000" class="{{ $input }}"></textarea></label>
<label class="block"><input type="checkbox" required name="checked" value="1"> 放送後に当該回の歌唱・品質・入力した曲目を公式出典で確認しました。</label>
<button class="{{ $button }}">{{ $p?'曲目を追記':'歌唱1件を登録' }}</button>
</form>
@endif
</div>
@endif
</div>
@endsection
