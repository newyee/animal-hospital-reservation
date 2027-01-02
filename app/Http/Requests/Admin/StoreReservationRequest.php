<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Services\Availability;
use Illuminate\Validation\Rule;

/**
 * 電話予約の代理登録。予約する人は、会員（user_id）か、会員でない人の名前と電話番号のどちらか。
 * 日付の範囲は予約表と同じ（飼い主と違い、1 か月より先の日も登録できる）
 */
class StoreReservationRequest extends ReservationsRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(Availability $availability): array
    {
        return [
            'date' => ['required', ...parent::rules($availability)['date']],
            'start_time' => ['bail', 'required', 'string', Rule::in(Availability::START_TIMES)],
            'user_id' => [
                'bail', 'nullable', 'integer', 'prohibits:guest_name,guest_phone',
                Rule::exists('users', 'id')->where('role', UserRole::Owner->value),
            ],
            'guest_name' => ['bail', 'required_without:user_id', 'nullable', 'string', 'max:255'],
            'guest_phone' => ['bail', 'required_without:user_id', 'nullable', 'string', 'regex:/\A0(-?[0-9]){9,10}\z/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'date.required' => '日付を選んでください。',
            'start_time.*' => '予約できる時間を選んでください。',
            'user_id.prohibits' => '会員と、会員でない人の両方は指定できません。',
            'user_id.*' => '選んだ会員が見つかりません。もう一度探してください。',
            'guest_name.max' => '名前は :max 文字以内で入力してください。',
            'guest_name.*' => '名前を入力してください。',
            'guest_phone.regex' => '電話番号は、0 から始まる 10 桁か 11 桁の半角の数字で入力してください（ハイフンはあってもよい）。',
            'guest_phone.*' => '電話番号を入力してください。',
        ];
    }

    public function startTime(): string
    {
        return $this->string('start_time')->toString();
    }

    /**
     * 予約する人。reservations テーブルの列の形で返す
     *
     * @return array{user_id: int}|array{guest_name: string, guest_phone: string}
     */
    public function person(): array
    {
        return $this->filled('user_id')
            ? ['user_id' => $this->integer('user_id')]
            : [
                'guest_name' => $this->string('guest_name')->toString(),
                'guest_phone' => $this->string('guest_phone')->toString(),
            ];
    }
}
