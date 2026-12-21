<div class="grid gap-4 md:grid-cols-3">
    <label>出典区分
        <select class="{{ $input }}" name="source_class" @required($required)>
            <option value="">選択してください</option>
            @foreach(['group_official'=>'グループ公式','broadcaster'=>'放送局','program_official'=>'番組公式','epg'=>'電子番組表','official_sns'=>'公式SNS','official_video'=>'公式動画','other'=>'その他'] as $key=>$name)
                <option value="{{ $key }}" @selected(($values['source_class']??'')===$key)>{{ $name }}</option>
            @endforeach
        </select>
    </label>
    <label class="md:col-span-2">出典URL（HTTP / HTTPS）
        <input type="url" class="{{ $input }}" name="url" maxlength="2048" @required($required) placeholder="https://" value="{{ $values['url']??'' }}">
    </label>
    <label class="md:col-span-3">出典の抜粋・確認内容
        <textarea class="{{ $input }}" name="excerpt_or_note" maxlength="10000" rows="3" @required($required)>{{ $values['excerpt_or_note']??'' }}</textarea>
    </label>
</div>
<p class="text-xs text-slate-600">登録時刻を確認日時として記録します。URLには認証情報や秘密情報を含めないでください。外部サイトには接続しません。</p>
