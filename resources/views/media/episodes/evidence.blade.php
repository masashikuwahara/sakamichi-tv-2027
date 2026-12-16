<details class="mt-2 text-sm">
    <summary class="cursor-pointer text-blue-800">根拠 #{{ $item->id }} ／ {{ $options['sources'][$item->source_class->value] }} ／ {{ $options['evidence'][$item->evidence_kind->value] }}</summary>
    <div class="mt-2 break-all rounded bg-slate-50 p-3">
        <p>{{ $item->url }}</p>
        <p>{{ $item->excerpt_or_note }}</p>
        <p>確認日時　{{ $item->observed_at->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s') }} JST</p>
    </div>
</details>
