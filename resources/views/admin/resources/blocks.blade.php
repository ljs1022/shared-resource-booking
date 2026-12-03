@extends('layouts.app')

@section('title', '臨時停用')

@section('content')
    <h1>臨時停用 · {{ $resource->name }}</h1>
    @if ($errors->any())
        <p class="message error" role="alert">{{ $errors->first() }}</p>
    @endif
    @if (session('status'))
        <p class="message success" role="status">{{ session('status') }}</p>
    @endif
    @if ($preview)
        <section class="panel stack block-preview">
            <h2>受影響的預約（{{ $preview['reservations']->count() }} 筆）</h2>
            <p>確認後，以下預約會取消，預約人會收到站內通知。時間以台北時間顯示。</p>
            @if ($preview['reservations']->isNotEmpty())
                <ul class="preview-reservations">
                    @foreach ($preview['reservations'] as $reservation)
                        <li>
                            {{ $reservation->user->name }} ·
                            {{ $reservation->starts_at->setTimezone(\App\Models\Resource::TIMEZONE)->format('Y-m-d H:i') }} –
                            {{ $reservation->ends_at->setTimezone(\App\Models\Resource::TIMEZONE)->format('Y-m-d H:i') }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    <form method="post" action="{{ route('admin.resources.blocks.store', $resource) }}" class="panel stack">
        @csrf
        @if ($preview)
            <input type="hidden" name="confirmation" value="{{ $preview['confirmation'] }}">
        @endif
        <p class="muted">以台北時間設定起訖，時間須對齊 30 分鐘。結束時間可填 24:00。</p>
        <div class="filters">
            @foreach (['start_date' => '開始日期', 'start_time' => '開始時間', 'end_date' => '結束日期', 'end_time' => '結束時間'] as $field => $label)
                @php($value = old($field, $fields[$field]))
                <label>{{ $label }}
                    @if (str_ends_with($field, 'date'))
                        <input type="date" name="{{ $field }}" value="{{ is_string($value) ? $value : '' }}" required>
                    @else
                        <input name="{{ $field }}" value="{{ is_string($value) ? $value : '' }}" maxlength="5" placeholder="09:00" required>
                    @endif
                </label>
            @endforeach
        </div>
        @php($reason = old('reason', $fields['reason']))
        <label>停用原因
            <textarea name="reason" rows="3" maxlength="500" required>{{ is_string($reason) ? $reason : '' }}</textarea>
        </label>
        <div class="booking-actions">
            <button type="submit">{{ $preview ? '確認停用' : '預覽受影響預約' }}</button>
            <a class="action-link" href="{{ route('admin.resources.index') }}">返回資源管理</a>
        </div>
    </form>

    <section class="block-list">
        <h2>目前及未來的臨時停用</h2>
        <ul class="reservation-list">
            @forelse ($blocks as $block)
                <li class="panel">
                    <p>{{ $block->starts_at->setTimezone(\App\Models\Resource::TIMEZONE)->format('Y-m-d H:i') }} –
                        {{ $block->ends_at->setTimezone(\App\Models\Resource::TIMEZONE)->format('Y-m-d H:i') }}</p>
                    <p class="muted">{{ $block->reason }}</p>
                </li>
            @empty
                <li class="panel">沒有臨時停用時段。</li>
            @endforelse
        </ul>
        @if ($blocks->hasPages())
            <nav class="day-nav" aria-label="停用時段頁碼">
                @if ($blocks->previousPageUrl())
                    <a href="{{ $blocks->previousPageUrl() }}">上一頁</a>
                @endif
                @if ($blocks->nextPageUrl())
                    <a href="{{ $blocks->nextPageUrl() }}">下一頁</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
