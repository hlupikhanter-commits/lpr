@extends('layout')
@section('title', 'Вход')
@section('body')
    <section class="card login-card">
        <h1>Вход в админ-панель</h1>
        <form method="post" action="{{ route('login.submit') }}" class="fields">
            @csrf
            <label>Логин<input name="login" required autocomplete="username" maxlength="64" value="{{ old('login') }}"></label>
            @error('login')<small class="field-error" role="alert">{{ $message }}</small>@enderror
            <label>Пароль<input name="password" required type="password" autocomplete="current-password"></label>
            @error('password')<small class="field-error" role="alert">{{ $message }}</small>@enderror
            <button class="button">Войти</button>
        </form>
    </section>
@endsection
