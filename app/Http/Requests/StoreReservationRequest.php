<?php

namespace App\Http\Requests;

use App\Models\Resource;
use Illuminate\Foundation\Http\FormRequest;

class StoreReservationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-30'],
            'first_slot' => ['required', 'integer', 'between:0,'.(Resource::SLOTS_PER_DAY - 1)],
            'last_slot' => ['required', 'integer', 'gte:first_slot', 'between:0,'.(Resource::SLOTS_PER_DAY - 1)],
        ];
    }

    public function messages(): array
    {
        return [
            'date.*' => '請選擇有效的日期。',
            'first_slot.*' => '請選擇有效的開始時段。',
            'last_slot.*' => '請選擇有效的結束時段。',
        ];
    }
}
