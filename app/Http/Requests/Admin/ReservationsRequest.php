<?php

namespace App\Http\Requests\Admin;

use App\Services\Availability;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** 予約表の日付。飼い主と違い、過ぎた日も 1 か月より先の日も見られる */
class ReservationsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(Availability $availability): array
    {
        return [
            'date' => [
                'bail',
                'nullable',
                'date_format:Y-m-d',
                function (string $attribute, string $value, Closure $fail) use ($availability) {
                    $date = CarbonImmutable::parse($value);

                    if (! $availability->hasHolidaysOf($date)) {
                        $fail("{$date->year} 年の祝日がまだ登録されていないため、表示できません。");
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['date.date_format' => '日付の形式が正しくありません。'];
    }

    /** 選んだ日付。省いたときは今日 */
    public function selectedDate(): CarbonImmutable
    {
        return $this->filled('date')
            ? CarbonImmutable::parse($this->string('date')->toString())
            : CarbonImmutable::today();
    }
}
