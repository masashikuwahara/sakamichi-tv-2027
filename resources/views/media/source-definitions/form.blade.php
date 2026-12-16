@extends('media.layouts.app')
@section('title', $source ? '情報収集元の編集' : '情報収集元の登録')
@section('heading', $source ? '情報収集元の編集' : '情報収集元の登録')
@section('section', '基礎マスタ')
@section('content')
<div class="max-w-4xl space-y-4">
    <a class="inline-block text-blue-700 underline" href="{{ $source ? route('media.source-definitions.show',$source->id) : route('media.source-definitions.index') }}">戻る</a>
    @if($source)
        @include('media.source-definitions._summary')
    @endif
    @if($errors->any())
        <p class="rounded bg-amber-50 p-3 text-sm">入力内容は再表示しません。変更内容と理由を再入力してください。更新競合の場合は詳細から開き直してください。</p>
    @endif
    <form autocomplete="off" method="POST" action="{{ $source ? route('media.source-definitions.update',$source->id) : route('media.source-definitions.store') }}" class="space-y-5 rounded-xl border bg-white p-5 text-sm">
        @csrf
        @if($source)
            @method('PATCH')
            @php($token = old('source_id') === (string)$source->id ? old('expected_updated_at','') : $version)
            <input type="hidden" name="expected_updated_at" value="{{ is_string($token) ? $token : '' }}">
            @if($source->enabled)
                <label class="block rounded bg-amber-50 p-3"><input type="checkbox" name="disable" value="1" required> この収集元を無効化する（保存に必須）</label>
            @endif
        @else
            <label class="block font-semibold">収集元コード（必須）
                <input class="mt-1 block w-full rounded border p-2" name="code" required maxlength="64" pattern="[a-z0-9][a-z0-9_\-]*">
            </label>
            <p>半角小文字英数字、ハイフン、アンダースコアが使えます。先頭は英数字です。登録後は変更できません。</p>
        @endif
        <p>無効状態で保存します。収集は実行されません。</p>
        @unless($locked)
            <label class="block font-semibold">種別（必須）
                <select class="mt-1 block w-full rounded border p-2" name="source_type" required>
                    <option value="">選択してください</option>
                    @foreach($types as $key=>$label)
                        <option value="{{ $key }}" @selected($source?->source_type->value === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <section class="space-y-4 rounded-lg bg-slate-50 p-4">
                <h2 class="font-bold">収集設定（任意）</h2>
                <p>「置換」は項目全体を入れ替えます。数値設定の置換では空欄のキーは残りません。種別を変えると保持する設定も再検査されます。</p>
                @unless($profilesAvailable)
                    <p class="text-slate-600">許可登録がないため、URL・Collectorの新規指定はできません。</p>
                @endunless
                @foreach(['base_url'=>'URL','collector_class'=>'Collector','settings'=>'数値設定'] as $key=>$label)
                    @if($source || $profilesAvailable || $key === 'settings')
                        <fieldset class="space-y-2 border-t pt-3">
                            <legend class="font-semibold">{{ $label }}</legend>
                            <label>操作
                                <select class="ml-2 rounded border bg-white p-2" name="{{ $key }}_mode">
                                    <option value="keep">{{ $source ? '保持' : '未設定' }}</option>
                                    @if($profilesAvailable || $key === 'settings')
                                        <option value="set">置換</option>
                                    @endif
                                    @if($source)
                                        <option value="clear">消去</option>
                                    @endif
                                </select>
                            </label>
                            @if($key === 'settings')
                                <div class="grid gap-3 sm:grid-cols-3">
                                    @foreach(['timeout_seconds'=>['タイムアウト（秒）',60],'min_interval_seconds'=>['最小間隔（秒）',3600],'max_days_per_run'=>['1回の最大日数',31]] as $name=>[$text,$max])
                                        <label>{{ $text }}
                                            <input class="mt-1 block w-full rounded border bg-white p-2" type="number" name="settings[{{ $name }}]" min="1" max="{{ $max }}" step="1" placeholder="1〜{{ $max }}">
                                        </label>
                                    @endforeach
                                </div>
                            @elseif($profilesAvailable)
                                <label class="block">新しい{{ $label }}（許可済みのみ）<input class="mt-1 block w-full rounded border bg-white p-2" name="{{ $key }}" maxlength="{{ $key === 'base_url' ? 2048 : 255 }}"></label>
                            @endif
                        </fieldset>
                    @endif
                @endforeach
            </section>
        @endunless
        <p class="text-slate-600">備考と理由は監査に残ります。秘密情報や改行を含めないでください。</p>
        <label class="block">備考（空欄で消去）<input class="mt-1 block w-full rounded border p-2" name="notes" maxlength="10000" value="{{ $source?->notes }}"></label>
        <label class="block">保存理由（必須）<input class="mt-1 block w-full rounded border p-2" name="reason" required maxlength="2000"></label>
        <button class="rounded-lg bg-[#2468a7] px-5 py-2 text-white">{{ $source ? '保存' : '無効で登録' }}</button>
    </form>
</div>
@endsection
