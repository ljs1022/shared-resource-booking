@extends('layouts.app')

@section('title', '資源管理')

@section('content')
    <div class="calendar-header">
        <h1>資源管理</h1>
        <a class="action-link" href="{{ route('admin.resources.create') }}">新增資源</a>
    </div>
    @if (session('status'))
        <p class="message success" role="status">{{ session('status') }}</p>
    @endif

    <ul class="reservation-list">
        @forelse ($resources as $resource)
            <li class="panel reservation-row">
                <div>
                    <h2>{{ $resource->name }}</h2>
                    <p class="muted">
                        {{ \App\Models\Resource::TYPES[$resource->type] ?? $resource->type }}
                        · {{ $resource->max_duration_minutes ? "單筆最多 {$resource->max_duration_minutes} 分鐘" : '單筆預約無時長上限' }}
                    </p>
                </div>
                <div class="booking-actions">
                    <a class="action-link" href="{{ route('admin.resources.edit', $resource) }}">編輯設定</a>
                    <a class="action-link" href="{{ route('admin.resources.blocks.create', $resource) }}">臨時停用</a>
                </div>
            </li>
        @empty
            <li class="panel">目前沒有資源。</li>
        @endforelse
    </ul>

    @if ($resources->hasPages())
        <nav class="day-nav" aria-label="資源列表頁碼">
            @if ($resources->previousPageUrl())
                <a href="{{ $resources->previousPageUrl() }}">上一頁</a>
            @endif
            @if ($resources->nextPageUrl())
                <a href="{{ $resources->nextPageUrl() }}">下一頁</a>
            @endif
        </nav>
    @endif
@endsection
