<?php

namespace App\Http\Requests;

use App\Services\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class AvailabilityRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(Availability $availability): array
    {
        return ['date' => ['nullable', ...$this->dateRules($availability)]];
    }

    /**
     * 予約できる日付の範囲。予約するときも同じルールを使う。
     *
     * @return list<string>
     */
    protected function dateRules(Availability $availability): array
    {
        return [
            'bail',
            'date_format:Y-m-d',
            'after_or_equal:'.CarbonImmutable::today()->toDateString(),
            'before_or_equal:'.$availability->lastDate()->toDateString(),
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

    /** 選んだ日付。省いたときは今日 */
    public function selectedDate(): CarbonImmutable
    {
        return $this->filled('date')
            ? CarbonImmutable::parse($this->string('date')->toString())
            : CarbonImmutable::today();
    }
}
