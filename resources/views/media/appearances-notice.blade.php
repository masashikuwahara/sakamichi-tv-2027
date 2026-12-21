@extends('media.layouts.app')
@section('heading','保存できませんでした')
@section('title','出演実績')
@section('section','SC-03 / 操作確認')
@section('content')
<p role="alert">{{ $message }}</p>
<a class="text-blue-800 underline" href="{{ route('media.appearances.show',$id) }}">最新の実績を確認</a>
@endsection
