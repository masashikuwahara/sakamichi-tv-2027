@extends('media.layouts.app')
@section('title', '所属変更前プレビュー')
@section('heading', '所属変更前プレビュー')
@section('section', 'SC-04 / メンバー・所属')
@section('content')
@php
    $jst=fn($s)=>$s===null?'終了日時なし':(new \DateTimeImmutable($s,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Asia/Tokyo'))->format('Y-m-d H:i:s.u');
@endphp
<p class="mb-4 text-sm font-medium">{{ $label }}：{{ $person->canonical_name }}（ID {{ $person->id }}）</p>
<div class="mb-4 rounded-xl border bg-white p-4"><h2 class="font-bold">変更理由</h2><p class="mt-2 whitespace-pre-wrap break-words text-sm">{{ $reason }}</p></div>
@foreach(['before'=>'変更前','after'=>'変更後（予定）'] as $key=>$heading)
<section class="mb-4 overflow-x-auto rounded-xl border bg-white p-4"><h2 class="font-bold">{{ $heading }}</h2>
<table class="mt-3 w-full text-left text-sm"><thead class="bg-slate-50"><tr>@foreach(['所属ID','グループ / 期','開始（JST）','終了（JST）','状態','根拠ID'] as $h)<th scope="col" class="p-2">{{ $h }}</th>@endforeach</tr></thead><tbody>
@forelse($report[$key] as $row)<tr class="border-t"><td class="p-2">{{ $row['id']===0 ? '新規（未採番）' : $row['id'] }}</td><td class="p-2">{{ $groupNames[$row['group_id']] ?? ('ID '.$row['group_id']) }} / {{ $row['generation_id']===null?'未設定':($generationNames[$row['generation_id']] ?? ('ID '.$row['generation_id'])) }}</td><td class="p-2 whitespace-nowrap">{{ $jst($row['started_at']) }}</td><td class="p-2 whitespace-nowrap">{{ $jst($row['ended_at']) }}</td><td class="p-2">{{ $row['verification_status']==='verified'?'確認済み':'未確認' }}</td><td class="p-2">{{ $row['evidence_item_id'] ?? 'なし' }}</td></tr>@empty<tr><td colspan="6" class="p-3">所属履歴なし</td></tr>@endforelse
</tbody></table></section>
@endforeach
<section class="mb-4 rounded-xl border bg-white p-4"><h2 class="font-bold">変更後の確認済み所属の空白期間（区間間）</h2><ul class="mt-2 space-y-1 text-sm">@forelse($report['verified_gaps'] as $gap)<li>{{ $jst($gap['from_utc']) }} ～ {{ $jst($gap['to_utc']) }}（JST）</li>@empty<li>内部空白期間なし</li>@endforelse</ul><p class="mt-2 text-xs text-slate-600">前後の確認済み区間の間のみ表示します。開始前・終了後や未確認区間の在籍有無を確定するものではありません。</p></section>
<section class="mb-4 rounded-xl border bg-white p-4"><h2 class="font-bold">既存有効出演への影響</h2><p class="mt-2 text-lg font-bold">{{ $report['affected_appearance_count'] }}件</p>
@if(!$report['can_save'])<p role="alert" class="mt-2 text-red-800">保存不可：既存の有効出演の再審査が必要です。</p><p class="mt-2 break-words text-sm">影響する出演ID：{{ implode(', ', $report['affected_appearance_ids']) }}</p>@else<p class="mt-2 text-sm">現時点の検査では既存有効出演への帰属変更は検出されませんでした。</p>@endif
<p class="mt-2 text-xs text-slate-600">保存直前にServiceで再検証します。出演の付け替えや過去集計の更新は行いません。</p></section>
<form method="POST" action="{{ route('media.memberships.confirm',$person) }}" class="flex flex-wrap items-center gap-3 rounded-xl border bg-white p-4">
    @csrf
    <input type="hidden" name="preview_token" value="{{ $token }}">
    <button name="intent" value="edit" class="rounded border bg-white px-4 py-2 text-blue-700">入力を修正する</button>
    @if($report['can_save'])<button name="intent" value="save" class="rounded bg-[#2468a7] px-5 py-2 font-medium text-white">変更を確定して保存</button>@endif
    <a class="text-blue-700 underline" href="{{ route('media.members.show',$person) }}">詳細へ戻る（保存しない）</a>
    <p class="w-full text-xs text-slate-600">確認は15分以内に実行してください。別のプレビューを作ると前の確認は無効になります。</p>
</form>
@endsection
