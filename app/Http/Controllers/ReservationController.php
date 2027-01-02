<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReservationRequest;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ReservationController extends Controller
{
    /** 自分の予約の一覧。終わった予約も履歴として返し、キャンセルした予約は返さない */
    public function index(#[CurrentUser] User $user): AnonymousResourceCollection
    {
        return ReservationResource::collection(
            Reservation::query()
                ->where('user_id', $user->id)
                ->active()
                ->orderBy('date')
                ->orderBy('start_time')
                ->get(),
        );
    }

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

    /** キャンセルする。記録は残すが、飼い主からは見えなくなるので DELETE で受ける */
    public function destroy(int $reservation, ReservationService $reservations, #[CurrentUser] User $user): Response
    {
        $reservations->cancel($user, $reservation);

        return response()->noContent();
    }
}
