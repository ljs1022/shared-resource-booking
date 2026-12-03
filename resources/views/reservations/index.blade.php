@extends('layouts.app')

@section('title', '我的預約')

@section('content')
    <h1>我的預約</h1>
    @if ($errors->any())
        <p class="message error" role="alert">{{ $errors->first() }}</p>
    @endif
    @if (session('status'))
        <p class="message success" role="status">{{ session('status') }}</p>
    @endif

    <ul class="reservation-list">
        @forelse ($reservations as $reservation)
            @php
                $start = $reservation->starts_at->setTimezone(\App\Models\Resource::TIMEZONE);
                $end = $reservation->ends_at->setTimezone(\App\Models\Resource::TIMEZONE);
                $endTime = $end->isSameDay($start) ? $end->format('H:i') : '24:00';
                $label = match (true) {
                    $reservation->status === \App\Models\Reservation::STATUS_CANCELLED => '已取消',
                    $reservation->ends_at <= $now => '已結束',
                    $reservation->starts_at <= $now => '使用中',
                    default => '已預約',
                };
            @endphp
            <li class="panel reservation-row">
                <div>
                    <h2>{{ $reservation->resource->name }}</h2>
                    <p class="muted">{{ $start->format('Y-m-d H:i') }}–{{ $endTime }} · 台北時間</p>
                    <p>{{ $label }}</p>
                </div>
                @if ($reservation->canBeChanged($now))
                    <div class="booking-actions">
                        <a class="secondary action-link" href="{{ route('reservations.edit', $reservation) }}"
                            aria-label="改期 {{ $reservation->resource->name }} {{ $start->format('Y-m-d H:i') }} 的預約">
                            改期
                        </a>
                        <form method="post" action="{{ route('reservations.cancel', $reservation) }}">
                            @csrf
                            @method('PATCH')
                            <button class="secondary" type="submit"
                                aria-label="取消 {{ $reservation->resource->name }} {{ $start->format('Y-m-d H:i') }} 的預約">
                                取消預約
                            </button>
                        </form>
                    </div>
                @endif
            </li>
        @empty
            <li class="panel">這一頁沒有預約。<a href="{{ route('calendar') }}">前往資源日曆</a></li>
        @endforelse
    </ul>

    @if ($reservations->hasPages())
        <nav class="day-nav" aria-label="預約列表頁碼">
            @if ($reservations->previousPageUrl())
                <a href="{{ $reservations->previousPageUrl() }}">上一頁</a>
            @endif
            @if ($reservations->nextPageUrl())
                <a href="{{ $reservations->nextPageUrl() }}">下一頁</a>
            @endif
        </nav>
    @endif
@endsection
