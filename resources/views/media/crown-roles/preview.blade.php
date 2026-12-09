@extends('media.layouts.app')
@section('title','冠・役割変更前プレビュー')
@section('heading','冠・役割変更前プレビュー')
@section('section','SC-05 / 番組・冠属性')
@section('content')
@php
$jst=fn($s)=>$s===null?'終了日時なし':(new \DateTimeImmutable($s,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Asia/Tokyo'))->format('Y-m-d H:i:s.u');
$isRole=str_starts_with($report['operation'],'role_');
$owner=fn($r)=>isset($r['group_id'])?($groups[$r['group_id']]??'不明').'（グループID '.$r['group_id'].'）':($members[$r['member_id']]??'不明').'（メンバーID '.$r['member_id'].'）';
@endphp
<p class="mb-4 text-sm font-medium">{{ $label }}：{{ $program->canonical_name }}（ID {{ $program->id }}）</p>
<div class="mb-4 rounded-xl border bg-white p-4"><h2 class="font-bold">変更理由</h2><p class="mt-2 whitespace-pre-wrap break-words text-sm">{{ $reason }}</p>@if(!$report['changed'])<p class="text-sm">変更なし（監査・更新なし）</p>@endif</div>
@foreach(['before'=>'変更前','after'=>'変更後（予定）'] as $k=>$heading)
<section class="mb-4 overflow-x-auto rounded-xl border bg-white p-4"><h2 class="font-bold">{{ $heading }}</h2>
<p class="mt-2 text-sm">冠審査状態：{{ $report['review_'.$k]['status']==='reviewed'?'審査済み':'未審査' }} / 根拠ID：{{ $report['review_'.$k]['evidence_id']??'なし' }}</p>
@if($isRole)
@php $r=$report['row_'.$k]; @endphp
@if($r)<p class="mt-2 text-sm">役割ID：{{ $r['id']?:'新規（未採番）' }} / {{ $owner($r) }} / {{ $roles[$r['role_kind']] }} / {{ $jst($r['starts_at']) }} ～ {{ $jst($r['ends_at']) }}（JST） / 根拠ID：{{ $r['evidence_item_id'] }}</p>@else<p class="mt-2 text-sm">対象役割なし</p>@endif
@else
<table class="mt-3 w-full text-left text-sm"><thead class="bg-slate-50"><tr>@foreach(['冠ID','所有者','開始（JST）','終了（JST）','確認状態','根拠ID'] as $h)<th scope="col" class="p-2">{{ $h }}</th>@endforeach</tr></thead><tbody>
@forelse($report[$k] as $r)<tr class="border-t"><td class="p-2">{{ $r['id']?:'新規（未採番）' }}</td><td class="p-2">{{ $owner($r) }}</td><td class="p-2 whitespace-nowrap">{{ $jst($r['starts_at']) }}</td><td class="p-2 whitespace-nowrap">{{ $jst($r['ends_at']) }}</td><td class="p-2">{{ $r['verification_status']==='verified'?'確認済み':'未確認' }}</td><td class="p-2">{{ $r['evidence_item_id']??'なし' }}</td></tr>@empty<tr><td colspan="6" class="p-3">冠期間なし</td></tr>@endforelse
</tbody></table>
@endif
</section>
@endforeach
<section class="mb-4 rounded-xl border bg-white p-4"><h2 class="font-bold">既存有効出演への影響{{ $isRole?'候補':'' }}</h2><p class="mt-2 text-lg font-bold">{{ $report['affected_count'] }}件</p>
@if($report['affected_count']>0)<p class="break-words text-sm">影響する出演ID：{{ implode(', ',$report['affected_appearance_ids']) }}</p>@endif
@if(!$report['can_save'])<p role="alert" class="mt-2 text-red-800">保存不可：既存の有効出演の再審査が必要です。</p>@elseif($isRole)<p class="mt-2 text-sm">役割の変更は保存可能です。出演実績は変更しません。</p>@else<p class="mt-2 text-sm">現時点の検査では冠判定変更による影響は検出されませんでした。</p>@endif
<p class="mt-2 text-xs text-slate-600">保存時に再検証します。過去の集計結果は変更しません。</p></section>
<form method="POST" action="{{ route('media.crown-roles.confirm',$program) }}" class="flex flex-wrap items-center gap-3 rounded-xl border bg-white p-4">
@csrf
<input type="hidden" name="preview_token" value="{{ $token }}">
<button name="intent" value="edit" class="rounded border px-4 py-2 text-blue-700">入力を修正する</button>
@if($report['can_save'])<button name="intent" value="save" class="rounded bg-[#2468a7] px-5 py-2 text-white">変更を確定して保存</button>@endif
<a class="text-blue-700 underline" href="{{ route('media.programs.show',$program) }}">詳細へ戻る（保存しない）</a><p class="w-full text-xs text-slate-600">有効期限15分。他の冠・役割プレビューを作ると前の確認は無効になります。</p>
</form>
@endsection
