@extends('media.layouts.app')
@section('title', '番組詳細')
@section('heading', '番組詳細')
@section('section', 'SC-05 / 番組・冠属性')
@section('content')
@php
    $jst = fn($date) => $date ? \App\Support\BroadcastDateTime::toJst($date)->format('Y-m-d H:i:s.u') : '終了日時なし';
@endphp
<div class="mb-4 flex flex-wrap items-center gap-3">
    <a class="text-blue-700 underline" href="{{ route('media.programs.index') }}">番組一覧</a>
    <a class="rounded-lg bg-[#2468a7] px-4 py-2 text-white" href="{{ route('media.programs.edit',$program) }}">番組編集</a>
    <a class="rounded-lg border bg-white px-4 py-2 text-blue-700" href="{{ route('media.programs.aliases.create',$program) }}">別名登録</a>
</div>
<section class="mb-4 rounded-xl border bg-white p-5">
    <h2 class="text-lg font-bold break-words">{{ $program->canonical_name }}</h2>
    <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
        <div><dt>固定ID</dt><dd>{{ $program->id }}</dd></div><div><dt>標準ジャンル</dt><dd>{{ $genres[$program->default_genre->value] }}</dd></div>
        <div><dt>冠審査状態</dt><dd>{{ $reviews[$program->crown_review_status->value] }}</dd></div><div><dt>冠審査根拠ID</dt><dd>{{ $program->crown_review_evidence_id ?? 'なし' }}</dd></div>
        <div><dt>放送回数</dt><dd>{{ $program->episodes_count }}</dd></div><div><dt>標準ジャンル継承回数</dt><dd>{{ $program->inherited_episodes_count }}</dd></div>
        <div><dt>更新バージョン</dt><dd>{{ $program->lock_version }}</dd></div><div><dt>更新日時（JST）</dt><dd>{{ $jst($program->updated_at) }}</dd></div>
    </dl>
    @if($program->inherited_episodes_count > 0)<p class="mt-2 text-sm text-amber-800">標準ジャンルを継承する放送回があるため変更できません。</p>@endif
    <h3 class="mt-4 text-sm font-semibold">備考</h3><p class="whitespace-pre-wrap break-words text-sm">{{ $program->notes ?? '未設定' }}</p>
    <p class="mt-2 text-xs text-slate-600">冠未審査は非冠ではありません。冠審査済みでも出演の採用・集計を確定しません。</p>
</section>
<section class="mb-4 rounded-xl border bg-white p-5">
    <h2 class="font-bold">別名一覧</h2><p class="text-xs text-slate-600">名称変更後も番組IDを維持します。旧名称の登録は手動です。</p>
    <div class="mt-3 overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50"><tr><th scope="col" class="p-2">別名</th><th scope="col" class="p-2">正規化別名</th><th scope="col" class="p-2">操作</th></tr></thead><tbody>
    @forelse($program->aliases as $alias)<tr class="border-t"><td class="p-2 break-words">{{ $alias->alias }}</td><td class="p-2 break-words">{{ $alias->normalized_alias }}</td><td class="p-2"><a class="text-blue-700 underline" href="{{ route('media.programs.aliases.edit',[$program,$alias]) }}">編集</a></td></tr>@empty<tr><td class="p-3" colspan="3">別名は未登録です。</td></tr>@endforelse
    </tbody></table></div>
</section>
<section class="mb-4 rounded-xl border bg-white p-5">
    <h2 class="font-bold">同名・別名衝突候補</h2><p class="text-xs text-slate-600">正規化後の完全一致のみ。番組の確定・統合・出演への紐付けは行いません。</p>
    @forelse($collisions as $collision)<div class="mt-3 rounded border border-amber-200 bg-amber-50 p-3 text-sm"><p>照合キー：{{ $collision['key'] }}</p><p>別の候補ID：@foreach($collision['ids'] as $id)<a class="mr-2 text-blue-700 underline" href="{{ route('media.programs.show',$id) }}">{{ $id }}</a>@endforeach</p></div>@empty<p class="mt-3 text-sm">完全一致する別番組候補はありません。</p>@endforelse
</section>
<section class="mb-4 rounded-xl border bg-white p-5">
    <h2 class="font-bold">冠番組属性</h2><p class="text-xs text-slate-600">冠属性の登録・訂正と番組全体の審査はプレビューを経て保存します。期間は開始を含み終了を含みません。</p>
    <div class="mt-2 flex flex-wrap gap-3 text-sm"><a class="text-blue-700 underline" href="{{ route('media.crown-roles.create',[$program,'crown_create']) }}">冠属性登録</a><a class="text-blue-700 underline" href="{{ route('media.crown-roles.create',[$program,'review']) }}">番組全体の冠審査</a><a class="text-blue-700 underline" href="{{ route('media.crown-roles.evidence','crown') }}">冠根拠登録・一覧</a></div>
    <div class="mt-3 overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50"><tr>@foreach(['対象','開始（JST）','終了（JST）','確認状態','根拠ID','操作'] as $h)<th scope="col" class="p-2">{{ $h }}</th>@endforeach</tr></thead><tbody>
    @forelse($program->crowns as $crown)<tr class="border-t"><td class="p-2">{{ $crown->group?->name ?? $crown->member?->canonical_name ?? '不明' }}</td><td class="p-2">{{ $jst($crown->starts_at) }}</td><td class="p-2">{{ $jst($crown->ends_at) }}</td><td class="p-2">{{ $crown->verification_status->value==='verified' ? '確認済み' : '未確認' }}</td><td class="p-2">{{ $crown->evidence_item_id ?? 'なし' }}</td><td class="p-2"><a class="text-blue-700 underline" href="{{ route('media.crown-roles.edit',[$program,'crown_update',$crown]) }}">訂正</a></td></tr>@empty<tr><td colspan="6" class="p-3">冠属性は未登録です。</td></tr>@endforelse
    </tbody></table></div>
</section>
<section class="rounded-xl border bg-white p-5">
    <h2 class="font-bold">レギュラー・役割情報</h2><p class="text-xs text-slate-600">役割情報から実出演は自動生成しません。登録・訂正はプレビューを経て保存します。</p>
    <div class="mt-2 flex flex-wrap gap-3 text-sm"><a class="text-blue-700 underline" href="{{ route('media.crown-roles.create',[$program,'role_create']) }}">役割登録</a><a class="text-blue-700 underline" href="{{ route('media.crown-roles.evidence','role') }}">役割根拠登録・一覧</a></div>
    <div class="mt-3 overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50"><tr>@foreach(['メンバー','役割','開始（JST）','終了（JST）','根拠ID','操作'] as $h)<th scope="col" class="p-2">{{ $h }}</th>@endforeach</tr></thead><tbody>
    @forelse($program->memberRoles as $role)<tr class="border-t"><td class="p-2">{{ $role->member->canonical_name }}</td><td class="p-2">{{ $role->role_kind->value }}</td><td class="p-2">{{ $jst($role->starts_at) }}</td><td class="p-2">{{ $jst($role->ends_at) }}</td><td class="p-2">{{ $role->evidence_item_id ?? 'なし' }}</td><td class="p-2"><a class="text-blue-700 underline" href="{{ route('media.crown-roles.edit',[$program,'role_update',$role]) }}">訂正</a></td></tr>@empty<tr><td colspan="6" class="p-3">役割情報は未登録です。</td></tr>@endforelse
    </tbody></table></div>
</section>
@endsection
