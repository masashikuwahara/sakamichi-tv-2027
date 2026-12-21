<section class="{{ $panel }}">
    <h2 class="text-base font-bold">{{ $airing ? '局別放送の根拠' : '初回放送の公式根拠' }}</h2>
    <p>{{ $airing ? '放送済みの登録・実績変更には根拠が必要です。既存のリンクは残ります。' : '変更するときは既存の根拠IDを差し替えるか、IDを消して新規入力してください。' }}</p>
    @if($broadcast && $broadcast->evidenceLinks->isNotEmpty())
        <p>リンク済み
            @foreach($broadcast->evidenceLinks as $link)
                <span class="mr-2">#{{ $link->evidence_item_id }}</span>
            @endforeach
        </p>
    @endif
    <label class="block">既存の根拠ID（候補は最新50件）
        <input name="evidence_id" list="proofs" inputmode="numeric" pattern="[1-9][0-9]*" class="{{ $input }}" value="{{ $field('evidence_id',$airing?null:$episode?->first_tv_evidence_item_id) }}">
    </label>
    <datalist id="proofs">
        @foreach($proofs as $proof)
            <option value="{{ $proof->id }}">{{ $options['evidence'][$proof->evidence_kind->value] }} ／ {{ $options['sources'][$proof->source_class->value] }} ／ {{ mb_substr($proof->excerpt_or_note ?? '',0,70) }}</option>
        @endforeach
    </datalist>
    <details class="rounded-lg bg-slate-50 p-4">
        <summary class="cursor-pointer font-semibold text-blue-800">新規根拠を一緒に登録</summary>
        <div class="mt-4 space-y-3">
            <p>既存IDは空欄にしてください。URLに認証情報や秘密情報を含めないでください。</p>
            <label class="block">出典区分
                <select name="evidence_source" class="{{ $input }}">
                    <option value="">選択してください</option>
                    @foreach($options['sources'] as $key=>$text)
                        @if($airing || in_array($key,\App\Services\Media\EpisodeWriteService::OFFICIAL,true))
                            <option value="{{ $key }}">{{ $text }}</option>
                        @endif
                    @endforeach
                </select>
            </label>
            <label class="block">出典URL<input name="evidence_url" class="{{ $input }}" type="url" maxlength="2048"></label>
            <label class="block">確認した内容・日時<textarea name="evidence_note" class="{{ $input }}" maxlength="10000"></textarea></label>
        </div>
    </details>
    <label class="block"><input type="checkbox" name="checked" value="1"> 根拠を指定する場合、出典と入力した放送内容・日時の一致を確認しました</label>
</section>
