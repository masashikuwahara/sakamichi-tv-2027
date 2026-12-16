<section class="space-y-3 rounded-xl border bg-white p-5 text-sm">
    <div class="flex flex-wrap items-center gap-3">
        <h2 class="break-all text-lg font-bold">{{ $source->code }}</h2>
        <span class="rounded-full bg-slate-100 px-3 py-1">{{ $source->enabled ? '有効' : '無効' }}</span>
        <span>{{ $types[$source->source_type->value] }}</span>
    </div>
    <p>更新日時　{{ $source->updated_at->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s') }} JST</p>
    <dl class="grid gap-3 sm:grid-cols-3">
        @foreach(['収集履歴'=>$source->collection_runs_count, '取得レコード'=>$source->source_records_count, 'カバレッジ日数'=>$source->coverage_days_count] as $name=>$count)
            <div class="rounded-lg bg-slate-50 p-3"><dt>{{ $name }}</dt><dd class="text-xl font-bold">{{ $count }}</dd></div>
        @endforeach
        @foreach(['URL'=>$source->has_url,'Collector'=>$source->has_collector,'数値設定'=>$source->has_settings] as $name=>$exists)
            <div><dt class="font-semibold">{{ $name }}</dt><dd>{{ $exists ? '設定あり（非表示）' : '未設定' }}</dd></div>
        @endforeach
    </dl>
    <p class="text-slate-600">履歴は参照件数です。出演回数や収集の成功件数を示しません。</p>
    @if($locked)
        <p class="rounded bg-amber-50 p-3 text-amber-900">履歴から参照されているため、備考の変更と無効化のみ可能です。</p>
    @endif
</section>
