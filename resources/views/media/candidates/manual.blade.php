@extends('media.layouts.app')
@section('title','出演候補の手動登録')
@section('section','SC-02 / 出演候補')
@section('heading','出演候補の手動登録')
@section('content')
@php($input='mt-1 block w-full rounded-md border border-slate-300 bg-white p-2')
<form method="post" action="{{ route('media.candidates.store-manual') }}" class="max-w-5xl space-y-4 text-sm">
    @csrf
    <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
        <h2 class="font-bold">元情報（1項目以上）</h2>
        <p>1件につき1人分を原表記のまま入力します。本人・番組の自動確定や出演回数への加算は行いません。</p>
        <div class="grid gap-4 md:grid-cols-3">
            @foreach(['raw_member_text'=>'メンバー','raw_program_text'=>'番組名','raw_schedule_text'=>'放送日時'] as $key=>$label)
                <label>{{ $label }}<input class="{{ $input }}" name="{{ $key }}" maxlength="10000" value="{{ $values[$key]??'' }}"></label>
            @endforeach
        </div>
    </section>
    <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
        <h2 class="font-bold">出演の根拠（必須）</h2>
        @include('media.candidates.proof',['required'=>true])
        <label class="block">登録理由（必須）<textarea class="{{ $input }}" required name="reason" maxlength="2000">{{ $values['reason']??'' }}</textarea></label>
    </section>
    <button class="mr-4 rounded-lg bg-[#2468a7] px-5 py-2 font-bold text-white">候補を登録</button>
    <a href="{{ route('media.candidates.index') }}" class="underline">一覧に戻る</a>
</form>
@endsection
