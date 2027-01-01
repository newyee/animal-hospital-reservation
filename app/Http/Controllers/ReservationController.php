<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReservationRequest;
use App\Http\Resources\ReservationResource;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Container\Attributes\CurrentUser;

class ReservationController extends Controller
{
    /** 予約する。成功すると 201 を返す */
    public function store(
        StoreReservationRequest $request,
        ReservationService $reservations,
        #[CurrentUser] User $user,
    ): ReservationResource {
        return new ReservationResource(
            $reservations->reserve($user, $request->selectedDate(), $request->startTime()),
        );
    }
}
