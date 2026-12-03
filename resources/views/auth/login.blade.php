@extends('layouts.app')

@section('title', '登入')

@section('content')
    <section class="panel login-panel">
        <h1>登入</h1>
        @if ($errors->any())
            <p class="message error" role="alert">{{ $errors->first() }}</p>
        @endif
        <form method="post" action="{{ route('login.store') }}" class="stack">
            @csrf
            <label>電子郵件
                <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required>
            </label>
            <label>密碼
                <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <button type="submit">登入</button>
        </form>
    </section>
@endsection
