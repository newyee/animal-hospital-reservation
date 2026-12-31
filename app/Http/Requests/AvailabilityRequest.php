<?php

namespace App\Http\Requests;

use App\Services\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class AvailabilityRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(Availability $availability): array
    {
        return [
            'date' => [
                'bail',
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.CarbonImmutable::today()->toDateString(),
                'before_or_equal:'.$availability->lastDate()->toDateString(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.required' => '日付を選んでください。',
            'date.date_format' => '日付の形式が正しくありません。',
            'date.*' => '今日から 1 か月後までの日付を選んでください。',
        ];
    }

    public function selectedDate(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('date')->toString());
    }
}
