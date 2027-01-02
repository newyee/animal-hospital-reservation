<?php

namespace App\Http\Resources\Admin;

use App\Models\Reservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * スタッフに返す予約。名前と電話番号が入るので、飼い主向けの API では使わない。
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
            'name' => $this->user->name ?? $this->guest_name,
            'phone' => $this->user->phone ?? $this->guest_phone,
            'source' => $this->source,
            'can_cancel' => $this->isUpcoming(),
        ];
    }
}
