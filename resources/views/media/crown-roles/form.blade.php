@extends('media.layouts.app')
@section('title',$label)
@section('heading',$label)
@section('section','SC-05 / 番組・冠属性')
@section('content')
@php
    $field=function($key,$default='') { $v=old($key,$default); return is_scalar($v)?(string)$v:''; };
    $oldForm=session()->hasOldInput();
    $version=$oldForm?$field('expected_lock_version'):$program->lock_version;
    $rowVersion=$oldForm?$field('expected_row_lock_version'):$row?->lock_version;
    $jst=fn($dt)=>$dt?\App\Support\BroadcastDateTime::toJst($dt)->format('Y-m-d\TH:i:s.u'):'';
    $review=$operation==='review'; $isCrown=$kind==='crown';
    $groupValue=$field('group_id',$isCrown?$row?->group_id:null);
    $memberValue=$field('member_id',$row?->member_id);
    $evidenceField=$review?'crown_review_evidence_id':'evidence_item_id';
    $evidenceValue=$field($evidenceField,$review?$program->crown_review_evidence_id:$row?->evidence_item_id);
    $statusField=$review?'crown_review_status':'verification_status';
    $statusValue=$field($statusField,$review?$program->crown_review_status->value:($isCrown?($row?->verification_status->value??'pending'):''));
@endphp
<div class="mb-4 flex flex-wrap gap-3 text-sm"><a class="text-blue-700 underline" href="{{ route('media.programs.show',$program) }}">番組詳細へ</a><a class="text-blue-700 underline" href="{{ route('media.crown-roles.evidence',$kind) }}" target="_blank" rel="noopener noreferrer">根拠を別画面で登録</a></div>
<p class="mb-4 text-sm">根拠は対象番組・所有者または人物・対象期間を裏付けるものを指定してください。根拠を追加した場合は選択肢更新のため再読込が必要です（未送信入力は失われることがあります）。</p>
<form method="POST" action="{{ $row?route('media.crown-roles.preview-edit',[$program,$operation,$row]):route('media.crown-roles.preview-create',[$program,$operation]) }}" class="max-w-4xl space-y-4 rounded-xl border bg-white p-5">
@csrf
<input type="hidden" name="expected_lock_version" value="{{ $version }}">
@if($row)<input type="hidden" name="expected_row_lock_version" value="{{ $rowVersion }}">@endif
<p class="font-medium text-sm">対象：{{ $program->canonical_name }}（ID {{ $program->id }}） / 番組更新番号：{{ $version }}</p>
@if($row)<p class="text-sm">対象行ID：{{ $row->id }} / 行更新番号：{{ $rowVersion }}</p>@endif
@if($review)
<p class="rounded border bg-amber-50 p-3 text-sm">冠審査は番組全体の期間を対象にします。未確認の冠期間が残っている場合は審査済みにできません。未審査は非冠ではありません。</p>
<label class="block text-sm">冠審査状態<select name="crown_review_status" required class="mt-1 block w-full rounded border p-2"><option value="">選択してください</option>@foreach(['pending'=>'未審査','reviewed'=>'審査済み'] as $k=>$v)<option value="{{ $k }}" @selected($statusValue===$k)>{{ $v }}</option>@endforeach</select></label>
@else
@if($row)
@if($isCrown)<input type="hidden" name="group_id" value="{{ $row->group_id }}"><p class="text-sm">所有グループ：{{ $row->group?->name ?? 'なし' }} / ID {{ $row->group_id ?? 'なし' }}（変更不可）</p>@endif
<input type="hidden" name="member_id" value="{{ $row->member_id }}"><p class="text-sm">メンバー：{{ $row->member?->canonical_name ?? 'なし' }} / ID {{ $row->member_id ?? 'なし' }}（変更不可）</p>
@else
@if($isCrown)<label class="block text-sm">冠所有グループ（個人冠の場合は未設定）<select name="group_id" class="mt-1 block w-full rounded border p-2"><option value="">未設定</option>@if($groupValue!=='' && !$groups->contains(fn($g)=>(string)$g->id===$groupValue))<option value="" selected disabled>再選択してください</option>@endif @foreach($groups as $g)<option value="{{ $g->id }}" @selected($groupValue===(string)$g->id)>{{ $g->name }}（ID {{ $g->id }}）</option>@endforeach</select></label>@endif
<label class="block text-sm">{{ $isCrown?'個人冠の所有メンバー（グループ冠の場合は未設定）':'役割対象メンバー（必須）' }}<select name="member_id" @if(!$isCrown) required @endif class="mt-1 block w-full rounded border p-2"><option value="">未設定 / 選択してください</option>@if($memberValue!=='' && !$members->contains(fn($m)=>(string)$m->id===$memberValue))<option value="" selected disabled>再選択してください</option>@endif @foreach($members as $m)<option value="{{ $m->id }}" @selected($memberValue===(string)$m->id)>{{ $m->canonical_name }}（ID {{ $m->id }}）</option>@endforeach</select></label>
@endif
@if($isCrown)
<p class="text-sm">グループと個人のいずれか一方を指定してください。冠属性の変更により番組全体の冠審査は未審査に戻ります。</p>
<label class="block text-sm">確認状態<select name="verification_status" required class="mt-1 block w-full rounded border p-2"><option value="">選択してください</option>@foreach(['pending'=>'未確認','verified'=>'確認済み'] as $k=>$v)<option value="{{ $k }}" @selected($statusValue===$k)>{{ $v }}</option>@endforeach</select></label>
@else
<label class="block text-sm">役割<select name="role_kind" required class="mt-1 block w-full rounded border p-2"><option value="">選択してください</option>@foreach($roles as $k=>$v)<option value="{{ $k }}" @selected($field('role_kind',$row?->role_kind->value??'')===$k)>{{ $v }}</option>@endforeach</select></label>
<p class="text-sm">任命情報のみを管理します。実出演の生成・取消・分類変更は行いません。</p>
@endif
<label class="block text-sm">開始日時（JST・必須）<input name="starts_at" required maxlength="26" placeholder="2027-01-01T00:00" value="{{ $field('starts_at',$jst($row?->starts_at)) }}" class="mt-1 block w-full rounded border p-2"></label>
<label class="block text-sm">終了日時（JST・任意）<input name="ends_at" maxlength="26" placeholder="2027-07-01T00:00" value="{{ $field('ends_at',$jst($row?->ends_at)) }}" class="mt-1 block w-full rounded border p-2"></label>
<p class="text-xs text-slate-600">YYYY-MM-DDTHH:mm[:ss[.ffffff]]、00〜23時。開始を含み終了を含みません。終了未入力は終了日時なしです。</p>
@endif
<label class="block text-sm">{{ $review?'冠審査根拠':($isCrown?'冠属性根拠':'役割根拠') }}（審査済み・確認済み・役割登録は公式根拠必須）<select name="{{ $evidenceField }}" @if(!$isCrown) required @endif class="mt-1 block w-full rounded border p-2"><option value="">なし / 選択してください</option>@if($evidenceValue!=='' && !$evidences->contains(fn($e)=>(string)$e->id===$evidenceValue))<option value="" selected disabled>再選択してください</option>@endif @foreach($evidences as $e)<option value="{{ $e->id }}" @selected($evidenceValue===(string)$e->id)>#{{ $e->id }} / {{ $sources[$e->source_class->value] }} / {{ \Illuminate\Support\Str::limit($e->excerpt_or_note??'',80) }} / {{ \Illuminate\Support\Str::limit($e->url,100) }}</option>@endforeach</select></label>
<label class="block text-sm">変更理由（必須）<textarea name="reason" required maxlength="2000" rows="4" class="mt-1 block w-full rounded border p-2">{{ $field('reason') }}</textarea></label>
<button class="rounded bg-[#2468a7] px-5 py-2 font-medium text-white">変更前プレビュー</button><p class="text-xs text-slate-600">ここではまだ保存されません。</p>
</form>
@endsection
