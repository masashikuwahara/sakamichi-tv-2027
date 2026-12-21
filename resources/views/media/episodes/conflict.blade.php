@extends('media.layouts.app')
@section('title','放送回の再確認')
@section('heading','変更を保存できませんでした')
@section('section','SC-06 / 放送回・放送実績')
@section('content')
<p class="mb-5 rounded-lg bg-amber-50 p-4" role="alert">{{ $message }}</p>
<a class="underline" href="{{ route('media.episodes.index') }}">放送回一覧から再確認</a>
@endsection
