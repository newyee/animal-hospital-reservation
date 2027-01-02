<?php

namespace App\Services;

use App\Enums\ReservationSource;
use App\Enums\SlotStatus;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReservationService
{
    public function __construct(private readonly Availability $availability) {}

    /**
     * 飼い主が Web から予約する。
     *
     * @throws ValidationException 予約できないとき
     */
    public function reserve(User $user, CarbonImmutable $date, string $startTime): Reservation
    {
        return $this->register(
            ['user_id' => $user->id, 'source' => ReservationSource::Web],
            $date,
            $startTime,
            function () use ($user) {
                // 会員の行をロックする。同じ会員がもう 1 件を同時に予約しようとすると、
                // この処理が終わるまでここで待つので、「1 人 1 件まで」を 1 件ずつ順番に確かめられる
                User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

                if (Reservation::query()->where('user_id', $user->id)->active()->upcoming()->exists()) {
                    $this->fail('すでに予約があります。別の日時にするには、今の予約をキャンセルしてください。', Response::HTTP_CONFLICT);
                }

            },
        );
    }

    /**
     * スタッフが電話予約を代理で登録する。1 人 1 件まで・1 か月先までの制限は適用しない。
     *
     * @param  array{user_id: int}|array{guest_name: string, guest_phone: string}  $person  予約する人
     *
     * @throws ValidationException 予約できないとき
     */
    public function reserveByStaff(array $person, CarbonImmutable $date, string $startTime): Reservation
    {
        return $this->register([...$person, 'source' => ReservationSource::Phone], $date, $startTime);
    }

    /**
     * 枠が空いていることを確かめて保存する。Web からの予約と電話予約で共通。
     *
     * @param  array<string, mixed>  $attributes  予約する人と受付方法
     * @param  (Closure(): void)|null  $check  枠のほかに確かめること
     */
    private function register(array $attributes, CarbonImmutable $date, string $startTime, ?Closure $check = null): Reservation
    {
        try {
            return DB::transaction(function () use ($attributes, $date, $startTime, $check) {
                if ($check !== null) {
                    $check();
                }

                match ($this->availability->status($date, $startTime)) {
                    SlotStatus::Available => null,
                    SlotStatus::Reserved => $this->failAsReserved(),
                    SlotStatus::Past => $this->fail('受付が終了した時間です。別の時間を選んでください。'),
                    SlotStatus::Closed => $this->fail('休診日のため予約できません。別の日を選んでください。'),
                };

                $reservation = new Reservation;
                $reservation->forceFill([...$attributes, 'date' => $date, 'start_time' => $startTime]);
                $reservation->save();

                return $reservation;
            });
        } catch (UniqueConstraintViolationException) {
            // 上で「空き」だったのに、保存するまでの間にほかの人の予約が入った。
            // データベースの制約（reservations_active_slot_unique）が 2 件目を断っている
            $this->failAsReserved();
        }
    }

    /**
     * 飼い主が自分の予約をキャンセルする。記録は消さずに、キャンセルした日時を残す。
     *
     * @throws ValidationException キャンセルできないとき
     */
    public function cancel(User $user, int $reservationId): void
    {
        // 自分の予約の中からだけ探す。他人の予約は「権限がない」ではなく「見つからない」になり、
        // その予約があることを知られない
        $this->cancelWithin(Reservation::query()->where('user_id', $user->id), $reservationId);
    }

    /**
     * スタッフが予約をキャンセルする。だれの予約でも、電話予約でもキャンセルできる。
     *
     * @throws ValidationException キャンセルできないとき
     */
    public function cancelByStaff(int $reservationId): void
    {
        $this->cancelWithin(Reservation::query(), $reservationId);
    }

    /**
     * @param  Builder<Reservation>  $query  キャンセルしてよい予約の範囲
     */
    private function cancelWithin(Builder $query, int $reservationId): void
    {
        DB::transaction(function () use ($query, $reservationId) {
            // 行をロックするのは、続けて 2 回押されたときなどに、最初にキャンセルした日時を上書きしないため
            $reservation = $query
                ->active()
                ->lockForUpdate()
                ->find($reservationId);

            if ($reservation === null) {
                $this->fail('予約が見つかりません。すでにキャンセルされている可能性があります。', Response::HTTP_NOT_FOUND, 'reservation');
            }

            if (! $reservation->isUpcoming()) {
                $this->fail('開始時刻を過ぎた予約はキャンセルできません。', Response::HTTP_CONFLICT, 'reservation');
            }

            $reservation->canceled_at = CarbonImmutable::now();
            $reservation->save();
        });
    }

    private function failAsReserved(): never
    {
        $this->fail('その枠は埋まりました。別の時間を選んでください。', Response::HTTP_CONFLICT);
    }

    private function fail(string $message, int $status = Response::HTTP_UNPROCESSABLE_ENTITY, string $field = 'start_time'): never
    {
        throw ValidationException::withMessages([$field => $message])->status($status);
    }
}
