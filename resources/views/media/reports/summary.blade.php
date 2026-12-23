@php($s=$run->summary_json)
<section class="space-y-3 rounded-xl border border-slate-200 bg-white p-5 text-sm">
<div class="flex flex-wrap items-center justify-between gap-2">
<h2 class="text-lg font-bold">{{ $s['from'] }} 以上 ～ {{ $s['until'] }} 未満（JST）</h2>
<span class="rounded-lg bg-blue-50 px-3 py-1 text-blue-900">集計 #{{ $run->id }}　{{ $s['rule'] }}</span>
</div>
<p class="text-slate-600">生成日時　{{ $run->generated_at->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s') }} JST　／　{{ \App\Services\Media\RankingContext::conditions($run->filters_json) }}</p>
<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
@foreach(['個人出演（人回）'=>$s['counts']['countable'],'グループ歌唱（回）'=>$s['music_counts']['countable'],'個人実績の要確認'=>$s['counts']['needs_review'],'新規・根拠待ち候補（全期間）'=>$s['pending_candidates_all']] as $name=>$n)
<div class="rounded-lg bg-slate-50 px-4 py-3"><p class="text-xs text-slate-600">{{ $name }}</p><strong class="text-2xl tabular-nums">{{ number_format($n) }}</strong></div>
@endforeach
</div>
@if(($run->filters_json['quality']??[])===['confirmed'])
<p>品質条件で対象外となった簡易採用　個人 {{ $s['counts']['filtered']??0 }} 人回　歌唱 {{ $s['music_counts']['filtered']??0 }} 回</p>
@endif
<details><summary class="cursor-pointer font-semibold text-blue-800">調査進捗　{{ count($s['complete_days']) }} 収集元 ／ 対象 {{ $s['period_days'] }} 日</summary>
@forelse($s['complete_days'] as $code=>$days)<p class="mt-2 break-all">{{ $code }}　完了 {{ $days }} / {{ $s['period_days'] }} 日</p>@empty<p>収集元未登録</p>@endforelse
<p>完了には該当なしを含みます。分母には期間内の未来日も含みます。</p></details>
<p class="text-xs text-slate-600">上記は集計時の全体件数です。未調査や対象実績なしは、実際の出演がゼロだったことを意味しません。</p>
</section>
