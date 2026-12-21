@php
    $op=$other?'統合':'分割';
    $count=$other ? count($source['rows']) : count(array_keys($choices,'move',true));
    $field='mt-1 block w-full rounded-md border border-slate-300 bg-white p-2';
@endphp
<section class="rounded-xl border border-blue-200 bg-white p-5">
    <h2 class="text-base font-bold">{{ $op }}の最終確認</h2>
    <p class="my-3">放送回 #{{ $origin->id }} から {{ $other ? '放送回 #'.$other['e']->id : '新しい放送回' }} へ明細 {{ $count }} 件を移します。
        {{ $other ? '元の回は統合済みとして保持し、一覧から除外します。' : '元の回の初回情報は変更しません。新しい回の初回根拠を指定してください。' }}
    </p>
    @if(!$other && (!$origin->first_tv_aired_at || !$origin->first_tv_evidence_item_id || $origin->first_tv_verification->value==='unknown'))
        <p class="rounded bg-amber-50 p-3">分割前に元の回の初回放送と根拠を確認してください。</p>
    @else
    <form method="post" class="space-y-4" action="{{ route($other?'media.episodes.confirm-merge':'media.episodes.confirm-split',$origin->id) }}"
          onsubmit="return window.confirm('放送回 #{{ $origin->id }} の{{ $op }}を確定しますか？ 移動する明細は {{ $count }} 件です。')">
        @csrf
        <input type="hidden" name="ticket" value="{{ $ticket }}">
        @unless($other)
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <label>新しい内容識別子（番組内で一意）<input class="{{ $field }}" name="new[identifier]" required></label>
                <label>放送回番号<input class="{{ $field }}" name="new[episode_no]" maxlength="64"></label>
                <label>タイトル<input class="{{ $field }}" name="new[title]" maxlength="255"></label>
                <label>内容区分<select class="{{ $field }}" name="new[content_variant]" required>
                    <option value="">選択してください</option><option value="standard">通常</option><option value="new_revision">再編集</option><option value="special">特番</option>
                </select></label>
                <label>ジャンル<select class="{{ $field }}" name="new[genre_override]">
                    <option value="">番組に従う</option>
                    @foreach(['variety'=>'バラエティ','news_info'=>'ニュース・情報','quiz'=>'クイズ','talk'=>'トーク','drama'=>'ドラマ','music'=>'音楽','documentary'=>'ドキュメンタリー','sports'=>'スポーツ','other'=>'その他','unknown'=>'不明'] as $value=>$label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select></label>
                <label>初回放送（JST）<input class="{{ $field }}" name="new[first_tv_aired_at]" required placeholder="YYYY-MM-DD HH:mm"></label>
                <label>初回確認<select class="{{ $field }}" name="new[first_tv_verification]" required>
                    <option value="">選択してください</option><option value="confirmed">確認済み</option><option value="provisional">簡易採用</option>
                </select></label>
                <label>既存の公式初回根拠ID<input class="{{ $field }}" name="new[evidence_id]" pattern="[1-9][0-9]*"></label>
            </div>
            <details class="rounded-lg bg-slate-50 p-3">
                <summary class="cursor-pointer">公式根拠を新規登録する場合（既存IDは空欄）</summary>
                <label>出典<select class="{{ $field }}" name="new[evidence_source]">
                    <option value="">選択してください</option>
                    @foreach(['group_official'=>'グループ公式','broadcaster'=>'放送局','program_official'=>'番組公式','official_sns'=>'公式SNS','official_video'=>'公式動画'] as $value=>$label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select></label>
                <label>出典URL<input class="{{ $field }}" type="url" name="new[evidence_url]" maxlength="2048"></label>
                <label>確認内容<textarea class="{{ $field }}" name="new[evidence_note]" maxlength="10000"></textarea></label>
            </details>
        @endunless
        <label class="block">{{ $op }}理由（必須）<textarea class="{{ $field }}" name="reason" required maxlength="2000"></textarea></label>
        <label class="block"><input type="checkbox" name="confirmed" value="1" required> 内容・初回日時と根拠、明細の移動先を確認しました</label>
        <button class="{{ $button }}">{{ $op }}を確定</button>
    </form>
    @endif
</section>
