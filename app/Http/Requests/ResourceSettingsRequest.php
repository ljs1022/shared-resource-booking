<?php

namespace App\Http\Requests;

use App\Models\Resource;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ResourceSettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(Resource::TYPES))],
            'max_duration_minutes' => ['nullable', 'integer', 'between:30,1440', 'multiple_of:30'],
            'opening_hours' => ['sometimes', 'array', 'max:336'],
            'opening_hours.*' => ['array:weekday,opens_at,closes_at'],
            'opening_hours.*.weekday' => ['required', 'integer', 'between:1,7'],
            'opening_hours.*.opens_at' => ['required', 'regex:/^([01][0-9]|2[0-3]):(00|30)$/D'],
            'opening_hours.*.closes_at' => ['required', 'regex:/^(([01][0-9]|2[0-3]):(00|30)|24:00)$/D'],
            'confirmation' => ['nullable', 'string', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.*' => '請輸入資源名稱，最多 255 字。',
            'type.*' => '請選擇有效的資源類型。',
            'max_duration_minutes.*' => '單筆上限須為 30 至 1440 分鐘，且是 30 的倍數。',
            'opening_hours.*' => '請輸入有效的開放時間。',
            'opening_hours.*.weekday.*' => '請選擇有效的星期。',
            'opening_hours.*.opens_at.*' => '開始時間須為 00:00 至 23:30，且對齊 30 分鐘。',
            'opening_hours.*.closes_at.*' => '結束時間須對齊 30 分鐘，可填 24:00。',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $hours = collect($validator->getData()['opening_hours'] ?? [])
                ->sortBy('opens_at')->groupBy('weekday', preserveKeys: true);

            foreach ($hours as $day) {
                $latestClose = '00:00';
                foreach ($day as $index => $period) {
                    if ($period['closes_at'] <= $period['opens_at']) {
                        $validator->errors()->add("opening_hours.{$index}.closes_at", '結束時間須晚於開始時間。');
                    } elseif ($period['opens_at'] < $latestClose) {
                        $validator->errors()->add("opening_hours.{$index}.opens_at", '同一天的開放時間不可重疊。');
                    }
                    $latestClose = max($latestClose, $period['closes_at']);
                }
            }
        }];
    }

    public function attributesForResource(): array
    {
        return $this->safe()->only(['name', 'type', 'max_duration_minutes']) + ['max_duration_minutes' => null];
    }

    public function openingHours(): array
    {
        return collect($this->validated('opening_hours', []))
            ->map(fn (array $period): array => [
                'weekday' => (int) $period['weekday'],
                'opens_at' => $period['opens_at'].':00',
                'closes_at' => $period['closes_at'].':00',
            ])
            ->sortBy(['weekday', 'opens_at'])
            ->values()
            ->all();
    }
}
