<?php

namespace App\Http\Requests;

use App\Models\Resource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class StoreResourceBlockRequest extends FormRequest
{
    public function rules(): array
    {
        $date = ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-30'];

        return [
            'start_date' => $date,
            'end_date' => $date,
            'start_time' => ['required', 'regex:/^([01][0-9]|2[0-3]):(00|30)$/D'],
            'end_time' => ['required', 'regex:/^(([01][0-9]|2[0-3]):(00|30)|24:00)$/D'],
            'reason' => ['required', 'string', 'max:500'],
            'confirmation' => ['nullable', 'string', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'start_date.*' => '請選擇有效的開始日期。',
            'end_date.*' => '請選擇有效的結束日期。',
            'start_time.*' => '開始時間須為 00:00 至 23:30，且對齊 30 分鐘。',
            'end_time.*' => '結束時間須對齊 30 分鐘，可填 24:00。',
            'reason.*' => '請輸入停用原因，最多 500 字。',
        ];
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    public function selectedTimes(): array
    {
        $input = $this->validated();
        $start = CarbonImmutable::parse($input['start_date'].' '.$input['start_time'], Resource::TIMEZONE);
        $end = $input['end_time'] === '24:00'
            ? CarbonImmutable::parse($input['end_date'], Resource::TIMEZONE)->addDay()
            : CarbonImmutable::parse($input['end_date'].' '.$input['end_time'], Resource::TIMEZONE);

        return [$start->utc(), $end->utc()];
    }
}
