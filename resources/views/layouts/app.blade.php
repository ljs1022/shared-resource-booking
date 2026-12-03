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
                <nav class="header-nav" aria-label="主要導覽">
                    <a href="{{ route('calendar') }}" @if (request()->routeIs('calendar')) aria-current="page" @endif>資源日曆</a>
                    <a href="{{ route('reservations.index') }}" @if (request()->routeIs('reservations.index')) aria-current="page" @endif>我的預約</a>
                    <a href="{{ route('notifications.index') }}" @if (request()->routeIs('notifications.index')) aria-current="page" @endif>通知</a>
                    @can('manage-resources')
                        <a href="{{ route('admin.resources.index') }}" @if (request()->routeIs('admin.resources.*')) aria-current="page" @endif>資源管理</a>
                    @endcan
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <button class="secondary" type="submit">登出</button>
                    </form>
                </nav>
            @endauth
        </div>
    </header>
    <main class="container">
        @yield('content')
    </main>
    @yield('scripts')
</body>
</html>
