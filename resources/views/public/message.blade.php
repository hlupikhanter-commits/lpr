@extends('layout')
@section('title', $message)
@section('body')
    <section class="card message-card"><h1>{{ $message }}</h1></section>
@endsection
