<?php

namespace App\Models;

use App\Enums\ReservationSource;
use Carbon\CarbonImmutable;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable $date
 * @property ReservationSource $source
 * @property ?CarbonImmutable $canceled_at
 */
class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'source' => ReservationSource::class,
            'canceled_at' => 'immutable_datetime',
        ];
    }

    /**
     * 予約した会員。会員でない人の電話予約では null
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * データベースからは 09:00:00 の形で返るので、09:00 にそろえる。
     *
     * @return Attribute<string, string>
     */
    protected function startTime(): Attribute
    {
        return Attribute::make(get: fn (string $value) => substr($value, 0, 5));
    }

    /**
     * キャンセルされていない予約だけに絞る。
     *
     * @param  Builder<Reservation>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('canceled_at');
    }

    /**
     * 開始時刻がまだ来ていない予約だけに絞る。
     *
     * @param  Builder<Reservation>  $query
     */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->whereRowValues(['date', 'start_time'], '>', [now()->toDateString(), now()->toTimeString()]);
    }

    /** 開始時刻がまだ来ていないか。来ていなければキャンセルできる */
    public function isUpcoming(): bool
    {
        return $this->date->setTimeFromTimeString($this->start_time)->isFuture();
    }
}
