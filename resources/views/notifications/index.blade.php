@extends('layouts.app')

@section('title', '通知')

@section('content')
    <h1>通知</h1>
    <ul class="reservation-list">
        @forelse ($notifications as $notification)
            <li class="panel stack">
                <h2>預約因資源臨時停用而取消</h2>
                <p>{{ $notification->data['resource'] }} · {{ $notification->data['starts_at'] }} – {{ $notification->data['ends_at'] }}</p>
                <p>原因：{{ $notification->data['reason'] }}</p>
                <p class="muted">通知時間 {{ $notification->created_at->setTimezone(\App\Models\Resource::TIMEZONE)->format('Y-m-d H:i') }}</p>
            </li>
        @empty
            <li class="panel">目前沒有通知。</li>
        @endforelse
    </ul>
    @if ($notifications->hasPages())
        <nav class="day-nav" aria-label="通知頁碼">
            @if ($notifications->previousPageUrl())
                <a href="{{ $notifications->previousPageUrl() }}">上一頁</a>
            @endif
            @if ($notifications->nextPageUrl())
                <a href="{{ $notifications->nextPageUrl() }}">下一頁</a>
            @endif
        </nav>
    @endif
@endsection
