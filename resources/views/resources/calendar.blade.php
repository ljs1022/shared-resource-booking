@extends('layouts.app')

@section('title', '資源日曆')

@section('content')
    @php
        $labels = ['available' => '可預約', 'booked' => '已預約', 'closed' => '未開放', 'past' => '已過時間'];
    @endphp
    <h1>資源日曆</h1>
    @if ($errors->any())
        <p class="message error" role="alert">{{ $errors->first() }}</p>
    @endif
    @if (session('status'))
        <p class="message success" role="status">{{ session('status') }}</p>
    @endif

    @if ($resource)
        <form method="get" action="{{ route('calendar') }}" class="filters">
            <label>資源
                <select name="resource_id">
                    @foreach ($resources as $item)
                        <option value="{{ $item->id }}" @selected($item->is($resource))>{{ $item->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>日期
                <input type="date" name="date" value="{{ $day->toDateString() }}" required>
            </label>
            <button class="secondary" type="submit">查看時段</button>
        </form>

        <div class="calendar-layout">
            <section class="panel">
                <div class="calendar-header">
                    <div>
                        <h2>{{ $resource->name }}</h2>
                        <p class="muted">{{ $day->toDateString() }} · 台北時間</p>
                    </div>
                    <nav class="day-nav" aria-label="切換日期">
                        @if ($day->toDateString() !== '1000-01-01')
                            <a href="{{ route('calendar', ['resource_id' => $resource->id, 'date' => $day->subDay()->toDateString()]) }}">前一天</a>
                        @endif
                        @if ($day->toDateString() !== '9999-12-30')
                            <a href="{{ route('calendar', ['resource_id' => $resource->id, 'date' => $day->addDay()->toDateString()]) }}">後一天</a>
                        @endif
                    </nav>
                </div>
                <div class="slot-grid" id="slots">
                    @foreach ($slots as $slot)
                        <button type="button" class="slot {{ $slot['status'] }}" aria-pressed="false"
                            data-index="{{ $slot['index'] }}" data-state="{{ $slot['status'] }}"
                            data-start="{{ $slot['start'] }}" data-end="{{ $slot['end'] }}">
                            <span>{{ $slot['start'] }}–{{ $slot['end'] }}</span>
                            <small>{{ $labels[$slot['status']] }}</small>
                        </button>
                    @endforeach
                </div>
            </section>

            <section class="panel booking-panel">
                <h2>預約時段</h2>
                <p class="muted">點一格選 30 分鐘，再點一格可選取連續時段。</p>
                @if ($resource->max_duration_minutes !== null)
                    <p class="muted">單次最多 {{ $resource->max_duration_minutes }} 分鐘</p>
                @endif
                <form id="reservation-form" method="post" action="{{ route('reservations.store', $resource) }}"
                    data-max-duration="{{ $resource->max_duration_minutes }}" class="stack">
                    @csrf
                    <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                    <input type="hidden" name="first_slot">
                    <input type="hidden" name="last_slot">
                    <p id="selection-summary" aria-live="polite">尚未選取時段</p>
                    <p id="selection-error" class="message error" role="alert" hidden></p>
                    <div class="booking-actions">
                        <button type="submit" disabled>確認預約</button>
                        <button type="button" id="clear-selection" class="secondary" disabled>清除</button>
                    </div>
                </form>
            </section>
        </div>
    @else
        <p>目前沒有可供查詢的資源。</p>
    @endif
@endsection

@section('scripts')
    @if ($resource)
        <script src="{{ asset('reservation.js') }}" defer></script>
    @endif
@endsection
