@extends('media.layouts.app')
@section('heading','出演実績')
@section('title','出演実績')
@section('section','SC-03 / 実績一覧')
@section('content')
<p class="mb-4 text-sm">出演者と放送回の組み合わせごとに表示します。取消済み・集計対象外も含みます。</p>
<form class="grid gap-3 rounded-xl border border-slate-200 bg-white p-5 text-sm sm:grid-cols-2 xl:grid-cols-4">
@php($input='mt-1 block w-full rounded-md border border-slate-300 p-2')
@foreach(['from'=>'初回日・開始以上（JST）','to'=>'初回日・終了未満（JST）'] as $key=>$label)
<label>{{ $label }}<input type="date" name="{{ $key }}" value="{{ $f[$key]??'' }}" class="{{ $input }}"></label>
@endforeach
@foreach($fields as $key=>[$label,$choices])
<label class="min-w-0">{{ $label }}<select name="{{ $key }}" class="{{ $input }}"><option value="">すべて</option>
@foreach($choices as $value=>$name)
<option value="{{ $value }}" @selected((string)$value===($f[$key]??''))>{{ $name }}</option>
@endforeach
</select></label>
@endforeach
<div class="flex items-end gap-4"><button class="rounded-lg bg-[#2468a7] px-5 py-2 font-bold text-white">検索</button>
<a class="py-2 text-blue-800 underline" href="{{ route('media.appearances.index') }}">条件をクリア</a></div>
</form>
<h2 class="my-4 font-bold">出演実績　{{ number_format($rows->total()) }} 件</h2>
<div class="mb-4 overflow-x-auto rounded-xl border border-slate-200 bg-white">
<table class="w-full text-left text-sm">
<thead class="bg-slate-100"><tr>
@foreach(['ID ／ 初回（JST）','番組・放送回','出演者・当時所属','形態・品質','2027年の判定','根拠','更新（JST）'] as $col)
<th class="p-3">{{ $col }}</th>
@endforeach
</tr></thead><tbody>
@forelse($rows as $a)
@php($r=$results[$a->id])
<tr class="border-t border-slate-200 align-top">
<td class="p-3"><a class="font-bold text-blue-800 underline" href="{{ route('media.appearances.show',$a->id) }}">#{{ $a->id }} 詳細</a><br>{{ $r['first_tv_aired_at_jst']??'未確定' }}</td>
<td class="p-3">{{ $a->episode->program->canonical_name }}<br>#{{ $a->episode_id }} {{ $a->episode->episode_no }} {{ $a->episode->title }}</td>
<td class="p-3">{{ $a->member->canonical_name }}<br>{{ $a->memberMembership->group->name }} {{ $a->memberMembership->generation?->label }}</td>
<td class="p-3">{{ $fields['type'][1][$a->appearance_type->value] }} ／ {{ $fields['quality'][1][$a->verification_status->value] }}<br><strong>{{ $fields['status'][1][$a->lifecycle_status->value] }}</strong></td>
<td class="max-w-xs p-3"><strong>{{ $fields['decision'][1][$r['decision']] }}</strong>
@foreach($r['reason_codes'] as $code)<p class="text-xs">{{ \App\Services\Media\AppearanceEligibilityService::REASONS[$code] }}</p>@endforeach</td>
<td class="p-3">{{ $a->evidence_links_count }}</td>
<td class="p-3">{{ $a->updated_at->setTimezone('Asia/Tokyo')->format('Y/m/d H:i') }}</td></tr>
@empty
<tr><td colspan="7" class="p-8 text-center">該当する出演実績はありません。</td></tr>
@endforelse
</tbody></table></div>
{{ $rows->links() }}
@endsection
