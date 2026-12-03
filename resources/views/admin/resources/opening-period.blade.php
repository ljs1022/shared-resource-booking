<fieldset class="opening-period" data-opening-period aria-label="開放時段">
    <label>星期
        <select name="opening_hours[{{ $index }}][weekday]" required>
            @foreach ($weekdays as $value => $label)
                <option value="{{ $value }}" @selected((int) ($period['weekday'] ?? 1) === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label>開始時間
        <input name="opening_hours[{{ $index }}][opens_at]" value="{{ is_string($period['opens_at'] ?? null) ? substr($period['opens_at'], 0, 5) : '09:00' }}"
            placeholder="09:00" maxlength="5" required>
    </label>
    <label>結束時間
        <input name="opening_hours[{{ $index }}][closes_at]" value="{{ is_string($period['closes_at'] ?? null) ? substr($period['closes_at'], 0, 5) : '18:00' }}"
            placeholder="18:00" maxlength="5" required>
    </label>
    <button type="button" class="secondary" data-remove-opening-period>移除時段</button>
</fieldset>
