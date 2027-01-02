<?php

namespace App\Http\Requests;

use App\Services\Availability;
use Illuminate\Validation\Rule;

/** 予約できる日付の範囲は、空き状況を見るときと同じ */
class StoreReservationRequest extends AvailabilityRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(Availability $availability): array
    {
        return [
            'date' => ['required', ...$this->dateRules($availability)],
            'start_time' => ['bail', 'required', 'string', Rule::in(Availability::START_TIMES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'start_time.required' => '時間を選んでください。',
            'start_time.*' => '予約できる時間を選んでください。',
        ];
    }

    public function startTime(): string
    {
        return $this->string('start_time')->toString();
    }
}
