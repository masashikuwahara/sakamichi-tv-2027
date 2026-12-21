@extends('media.layouts.app')
@section('title','入力の再確認')
@section('section','SC-02 / 出演候補')
@section('heading','候補を保存できませんでした')
@section('content')
<div role="alert" class="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-5">{{ $message }}</div>
@if($id)<a href="{{ route('media.candidates.review',$id) }}" class="mr-4 underline">審査画面を再読込</a>@endif
<a href="{{ route('media.candidates.index') }}" class="underline">候補一覧へ</a>
@endsection
