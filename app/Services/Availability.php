<?php

namespace App\Services;

use App\Enums\SlotStatus;
use App\Models\ClinicClosure;
use App\Models\Holiday;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use RuntimeException;

/** 休診日と空き状況の判定。空き状況の表示と予約で、同じルールを使うためにまとめている */
class Availability
{
    /** 予約できる開始時刻。12:00〜14:30 は休憩 */
    public const array START_TIMES = [
        '09:00', '09:30', '10:00', '10:30', '11:00', '11:30',
        '14:30', '15:00', '15:30', '16:00', '16:30', '17:00', '17:30',
    ];

    /** 飼い主が予約できる最後の日。1 か月後に同じ日がなければ、その月の最後の日（1 月 31 日 → 2 月 28 日） */
    public function lastDate(): CarbonImmutable
    {
        return CarbonImmutable::today()->addMonthNoOverflow();
    }

    public function isClosed(CarbonImmutable $date): bool
    {
        return $date->isWednesday()
            || $date->isSunday()
            || $this->isHoliday($date)
            || ClinicClosure::query()->where('date', $date->toDateString())->exists();
    }

    /**
     * その日の全部の枠と、それぞれの状態。
     *
     * @return list<array{start_time: string, status: SlotStatus}>
     */
    public function slots(CarbonImmutable $date): array
    {
        $closed = $this->isClosed($date);
        $reserved = Reservation::query()
            ->active()
            ->where('date', $date->toDateString())
            ->get()
            ->map(fn (Reservation $reservation) => $reservation->start_time)
            ->all();

        return array_map(fn (string $startTime) => [
            'start_time' => $startTime,
            'status' => match (true) {
                $closed => SlotStatus::Closed,
                $date->setTimeFromTimeString($startTime)->isNowOrPast() => SlotStatus::Past,
                in_array($startTime, $reserved, true) => SlotStatus::Reserved,
                default => SlotStatus::Available,
            },
        ], self::START_TIMES);
    }

    public function status(CarbonImmutable $date, string $startTime): SlotStatus
    {
        return array_column($this->slots($date), 'status', 'start_time')[$startTime];
    }

    /** その年の祝日が取り込まれているか。1 件もなければ、まだ取り込まれていない */
    public function hasHolidaysOf(CarbonImmutable $date): bool
    {
        return Holiday::query()
            ->whereBetween('date', [$date->startOfYear()->toDateString(), $date->endOfYear()->toDateString()])
            ->exists();
    }

    private function isHoliday(CarbonImmutable $date): bool
    {
        // 取り込み忘れのまま、祝日に予約が入らないように、エラーにして気づけるようにする
        if (! $this->hasHolidaysOf($date)) {
            throw new RuntimeException("{$date->year} 年の祝日が登録されていません。php artisan holidays:import を実行してください。");
        }

        return Holiday::query()->where('date', $date->toDateString())->exists();
    }
}
