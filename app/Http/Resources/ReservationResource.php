<?php

namespace App\Http\Resources;

use App\Models\Reservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 飼い主に返す、自分の予約。
 *
 * @mixin Reservation
 */
class ReservationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'start_time' => $this->start_time,
            // 画面側の時計はずれていることがあるので、サーバーの時刻で決める
            'can_cancel' => $this->isUpcoming(),
        ];
    }
}
