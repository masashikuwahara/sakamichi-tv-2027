@extends('media.layouts.app')
@section('title', '情報収集元管理')
@section('heading', '情報収集元管理')
@section('section', '基礎マスタ')
@section('content')
<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm">設定のみを管理します。収集の実行・有効化はできません。</p>
    <a class="rounded-lg bg-[#2468a7] px-4 py-2 text-white" href="{{ route('media.source-definitions.create') }}">＋ 新規登録</a>
</div>
<form method="GET" action="{{ route('media.source-definitions.index') }}" class="mb-6 flex flex-wrap items-end gap-3 rounded-xl border bg-white p-4 text-sm">
    <label>コードの一部<input class="mt-1 block rounded border p-2" name="q" maxlength="64" value="{{ $filters['q'] ?? '' }}"></label>
    @foreach(['source_type'=>['種別',[''=>'すべて'] + $types], 'enabled'=>['状態',[''=>'すべて',0=>'無効',1=>'有効']], 'sort'=>['並び順',$sorts], 'per_page'=>['表示件数',[20=>20,50=>50,100=>100]]] as $name=>[$label,$options])
        <label>{{ $label }}
            <select class="mt-1 block rounded border p-2" name="{{ $name }}">
                @foreach($options as $value=>$text)
                    <option value="{{ $value }}" @selected((string)($filters[$name] ?? match($name) {'sort'=>$sort,'per_page'=>50,default=>''}) === (string)$value)>{{ $text }}</option>
                @endforeach
            </select>
        </label>
    @endforeach
    <button class="rounded bg-[#162b49] px-4 py-2 text-white">検索</button>
    <a class="p-2 text-blue-700 underline" href="{{ route('media.source-definitions.index') }}">条件をクリア</a>
</form>
<p class="mb-3 text-sm"><strong>該当 {{ number_format($sources->total()) }} 件</strong>　履歴の件数は出演回数を示すものではありません。</p>
<div class="mb-4 overflow-x-auto rounded-xl border bg-white">
    <table class="w-full whitespace-nowrap text-left text-sm">
        <thead class="bg-slate-100"><tr>
            @foreach(['収集元コード','種別','状態','収集履歴','取得レコード','カバレッジ日数','更新日時（JST）'] as $label)
                <th scope="col" class="p-3">{{ $label }}</th>
            @endforeach
        </tr></thead>
        <tbody>
        @forelse($sources as $row)
            <tr class="border-t hover:bg-blue-50">
                <th scope="row" class="p-3"><a class="text-blue-700 underline" href="{{ route('media.source-definitions.show',$row->id) }}">{{ $row->code }}</a></th>
                <td class="p-3">{{ $types[$row->source_type->value] }}</td>
                <td class="p-3">{{ $row->enabled ? '有効' : '無効' }}</td>
                <td class="p-3">{{ $row->collection_runs_count }}</td>
                <td class="p-3">{{ $row->source_records_count }}</td>
                <td class="p-3">{{ $row->coverage_days_count }}</td>
                <td class="p-3">{{ $row->updated_at->setTimezone('Asia/Tokyo')->format('Y/m/d H:i:s') }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="p-6 text-center">該当する収集元はありません。</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
{{ $sources->links() }}
@endsection
