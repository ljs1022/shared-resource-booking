@extends('layouts.app')

@section('title', $resource->exists ? '編輯資源設定' : '新增資源')

@section('content')
    @php
        $submittedHours = old('opening_hours', old('name') !== null ? [] : $hours);
        $rows = is_array($submittedHours) ? array_values($submittedHours) : [];
        $name = old('name', $attributes['name'] ?? '');
        $maxDuration = old('max_duration_minutes', $attributes['max_duration_minutes'] ?? '');
        $weekdays = [1 => '星期一', '星期二', '星期三', '星期四', '星期五', '星期六', '星期日'];
    @endphp
    <h1>{{ $resource->exists ? '編輯資源設定' : '新增資源' }}</h1>
    @if ($errors->any())
        <ul class="message error" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    @if ($preview)
        <p class="message preview" role="status">
            開放時間變更影響 {{ $preview['affected'] }} 筆既有預約。既有預約會保留，新預約與改期將使用更新後的設定。
        </p>
    @endif
    <form method="post" action="{{ $resource->exists ? route('admin.resources.update', $resource) : route('admin.resources.store') }}"
        class="panel stack" id="resource-settings">
        @csrf
        @if ($resource->exists)
            @method('PATCH')
        @endif
        @if ($preview)
            <input type="hidden" name="confirmation" value="{{ $preview['confirmation'] }}">
        @endif
        <div class="filters">
            <label>資源名稱
                <input name="name" value="{{ is_string($name) ? $name : '' }}" maxlength="255" required>
            </label>
            <label>類型
                <select name="type" required>
                    @foreach (\App\Models\Resource::TYPES as $value => $label)
                        <option value="{{ $value }}" @selected(old('type', $attributes['type'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>單筆預約上限（分鐘）
                <input type="number" name="max_duration_minutes" value="{{ is_numeric($maxDuration) ? $maxDuration : '' }}"
                    min="30" max="1440" step="30" placeholder="留空表示無上限">
            </label>
        </div>

        <h2>每週開放時間</h2>
        <p class="muted">使用台北時間，每 30 分鐘一格。當天無設定即不開放，最後一格的結束時間可填 24:00。</p>
        <div class="stack" id="opening-hours" data-next-index="{{ count($rows) }}">
            @foreach ($rows as $index => $period)
                @include('admin.resources.opening-period', ['index' => $index, 'period' => is_array($period) ? $period : []])
            @endforeach
        </div>
        <template id="opening-period-template">
            @include('admin.resources.opening-period', ['index' => '__INDEX__', 'period' => []])
        </template>
        <div class="booking-actions">
            <button type="button" class="secondary" id="add-opening-period">新增時段</button>
        </div>
        <div class="booking-actions">
            <button type="submit">{{ $preview ? '確認儲存' : ($resource->exists ? '預覽影響' : '建立資源') }}</button>
            <a class="action-link" href="{{ route('admin.resources.index') }}">返回資源管理</a>
        </div>
    </form>
@endsection

@section('scripts')
    <script src="{{ asset('resource-settings.js') }}" defer></script>
@endsection
