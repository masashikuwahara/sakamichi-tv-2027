@extends('media.layouts.app')
@section('heading','出演実績 #'.$a->id)
@section('title','実績詳細')
@section('section','SC-03 / 詳細・訂正')
@section('content')
@php
    $active=$a->lifecycle_status->value==='active';
    $type=\App\Services\Media\CandidateReviewService::TYPES;
    $quality=\App\Services\Media\CandidateReviewService::QUALITY;
    $card='space-y-3 rounded-xl border border-slate-200 bg-white p-5';
    $input='block w-full rounded-md border border-slate-300 p-2';
    $actions=['correct'=>'形態・品質を訂正','revoke'=>'出演を取り消す','reactivate'=>'同じIDで再採用','attach'=>'公式根拠を追加'];
    $events=['detach'=>'出典リンクを解除','reconnect'=>'出典リンクを再接続']+$actions;
    $url=route('media.appearances.show',$a->id);
@endphp
<div class="space-y-4 text-sm">
<a class="text-blue-800 underline" href="{{ route('media.appearances.index') }}">← 出演実績一覧</a>
<div class="grid gap-4 xl:grid-cols-2">
<section class="{{ $card }}">
<h2 class="text-lg font-bold">{{ $a->member->canonical_name }}　{{ $active?'有効':'取消済み' }}</h2>
<p>記録された所属　{{ $a->memberMembership->group->name }} {{ $a->memberMembership->generation?->label }}</p>
<p>{{ $a->episode->program->canonical_name }} ／ 放送回 #{{ $a->episode_id }} {{ $a->episode->episode_no }} {{ $a->episode->title }}</p>
<p>{{ $type[$a->appearance_type->value] }} ／ {{ $quality[$a->verification_status->value] }} ／ {{ \App\Services\Media\CandidateReviewService::BASIS[$a->content_basis->value]??$a->content_basis->value }}</p>
@foreach($a->candidates as $c)<a class="mr-2 text-blue-800 underline" href="{{ route('media.candidates.show',$c->id) }}">候補 #{{ $c->id }}</a>@endforeach
</section>
@include('media.candidates.eligibility')
</div>
<section class="{{ $card }}">
<h2 class="font-bold">出演根拠　{{ $a->evidenceLinks->count() }} 件</h2>
@foreach(['detach'=>$a->evidenceLinks,'reconnect'=>$detached] as $operation=>$links)
@if($operation==='reconnect' && $links->isNotEmpty())
<h3 class="border-t pt-3 font-bold">解除済み　{{ $links->count() }} 件</h3>
<p>解除中の出典は根拠数と集計適格性の判定から外れます。再接続しても出演の取消状態は変わりません。</p>
@endif
@foreach($links as $l)
<p class="break-all">#{{ $l->evidence_item_id }} ／ {{ $l->evidence_role->value }} ／ {{ $l->evidenceItem->source_class->value }}　{{ $l->evidenceItem->url }}<br>{{ $l->evidenceItem->excerpt_or_note }}</p>
@if($operation==='detach' && $active && $proofs->count()===1 && $proofs->contains('id',$l->id))
<p class="text-xs text-slate-600">最後の公式出演根拠です。解除するには別の公式根拠を追加するか、先に出演を取り消してください。</p>
@else
<details class="rounded-lg border border-slate-200 p-3">
<summary class="cursor-pointer font-bold text-blue-800">{{ $events[$operation] }}　出典 #{{ $l->evidence_item_id }}</summary>
<form class="mt-3 space-y-3" method="post" action="{{ $url }}">
@csrf
<input type="hidden" name="revision" value="{{ $a->lock_version }}">
<input type="hidden" name="action" value="{{ $operation }}">
<input type="hidden" name="proof" value="{{ $l->evidence_item_id }}">
<p>対象は出演実績 #{{ $a->id }} の出典リンク1件です。出典本体や他の出演・候補のリンクは保持します。</p>
<label class="block">操作理由<textarea class="{{ $input }}" name="reason" required maxlength="2000"></textarea></label>
<label class="block"><input type="checkbox" name="confirm" required value="1"> 当該回と出典を照合し、{{ $operation==='detach'?'解除':'再接続' }}の影響を確認しました。</label>
<button class="rounded-lg bg-[#2468a7] px-4 py-2 font-bold text-white">{{ $events[$operation] }}</button>
</form>
</details>
@endif
@endforeach
@endforeach
<form action="{{ $url }}" class="flex flex-wrap items-end gap-2"><label>追加する登録済みの出典ID<input class="{{ $input }}" name="lookup" type="number" min="1" required value="{{ request('lookup') }}"></label>
<button class="rounded-lg bg-slate-800 px-4 py-2 text-white">出典を照合</button></form>
@if(request()->filled('lookup'))
@if(\App\Services\Media\Rules\CrownExclusionPolicy::official($lookup,'appearance'))
<p class="break-all bg-blue-50 p-3">追加候補 #{{ $lookup->id }}　{{ $lookup->source_class->value }}　{{ $lookup->url }}<br>{{ $lookup->excerpt_or_note }}</p>
@else<p>公式の出演根拠が見つかりません。</p>@endif
@endif
</section>
<div class="grid items-start gap-4 xl:grid-cols-2">
<section class="{{ $card }}">
<h2 class="font-bold">実績を管理　確認版 {{ $a->lock_version }}</h2>
<p>対象はこの出演1件です。候補の状態と過去の集計は変わりません。取消後は次回集計から除外されます。</p>
@foreach($actions as $action=>$label)
@continue(($action==='attach' && !\App\Services\Media\Rules\CrownExclusionPolicy::official($lookup,'appearance')) || ($action==='reactivate' && $active) || (in_array($action,['correct','revoke']) && !$active))
<details class="border-t border-slate-200 pt-3" @if($action==='attach') open @endif>
<summary class="cursor-pointer font-bold">{{ $label }}</summary>
<form method="post" action="{{ $url }}" class="mt-3 space-y-3" @if($action==='revoke') onsubmit="return confirm('実績 #{{ $a->id }} を1件取り消します。次回集計から除外します。よろしいですか？')" @endif>
@csrf
<input type="hidden" name="revision" value="{{ $a->lock_version }}"><input type="hidden" name="action" value="{{ $action }}">
@if($action==='correct')
@foreach(['type'=>['形態',$type,$a->appearance_type->value],'quality'=>['品質',$quality,$a->verification_status->value]] as $key=>[$title,$options,$current])
<label class="block">{{ $title }}<select name="{{ $key }}" class="{{ $input }}">
@foreach($options as $v=>$name)<option value="{{ $v }}" @selected($v===$current)>{{ $name }}</option>@endforeach
</select></label>
@endforeach
@endif
@if($action==='attach')
<input type="hidden" name="proof" value="{{ $lookup->id }}">
@elseif($action!=='revoke')
<label>公式の出演根拠<select name="proof" required class="{{ $input }}"><option value="">選択してください</option>
@foreach($proofs as $l)<option value="{{ $l->evidence_item_id }}">#{{ $l->evidence_item_id }} {{ \Illuminate\Support\Str::limit($l->evidenceItem->excerpt_or_note,50) }}</option>@endforeach
</select></label>
@if(array_diff($result['reason_codes'],['APPEARANCE_REVOKED']) && $result['decision']==='excluded')
<label class="block"><input type="checkbox" name="excluded" value="1"> 集計対象外の場合も履歴を保存します。</label>
@endif
@endif
<label class="block">操作理由<textarea name="reason" required maxlength="2000" class="{{ $input }}"></textarea></label>
<label class="block"><input type="checkbox" name="confirm" value="1" required> {{ $action==='revoke'?'対象と取消の影響を確認しました。':'本人・当該回・出演内容と品質を公式出典で照合しました。' }}</label>
<button class="rounded-lg bg-[#2468a7] px-4 py-2 font-bold text-white">{{ $label }}</button>
</form></details>
@endforeach
</section>
<section class="{{ $card }}"><h2 class="font-bold">操作履歴（JST）</h2>
@forelse($history as $h)
<div class="break-words border-t border-slate-200 pt-2"><strong>{{ $events[$h->action]??$h->action }}</strong>　{{ $h->created_at->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s') }} ／ {{ $h->actor }}
<p>{{ $h->reason }}</p>
@foreach(['appearance_type'=>$type,'verification_status'=>$quality,'lifecycle_status'=>['active'=>'有効','revoked'=>'取消済み']] as $key=>$labels)
@if(isset($h->new_values[$key]) && ($h->old_values[$key]??null)!==$h->new_values[$key])
<p>{{ $labels[$h->old_values[$key]??'']??'未登録' }} → {{ $labels[$h->new_values[$key]]??'不明' }}</p>
@endif
@endforeach
@if(isset($h->new_values['review_evidence_id']))<p>出典 #{{ $h->new_values['review_evidence_id'] }}</p>@endif
</div>
@empty<p>操作履歴はありません。</p>@endforelse</section>
</div></div>
@endsection
