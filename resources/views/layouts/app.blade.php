<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | 共享資源預約</title>
    <link rel="stylesheet" href="{{ asset('reservation.css') }}">
</head>
<body>
    <header class="site-header">
        <div class="container header-inner">
            <a href="{{ route('login') }}">共享資源預約</a>
            @auth
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button class="secondary" type="submit">登出</button>
                </form>
            @endauth
        </div>
    </header>
    <main class="container">
        @yield('content')
    </main>
    @yield('scripts')
</body>
</html>
