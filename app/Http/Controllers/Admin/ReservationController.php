<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReservationsRequest;
use App\Http\Requests\Admin\StoreReservationRequest;
use App\Http\Resources\Admin\ReservationResource;
use App\Models\Reservation;
use App\Services\Availability;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class ReservationController extends Controller
{
    /** 予約表。その日の全部の枠と、入っている予約を返す */
    public function index(ReservationsRequest $request, Availability $availability): JsonResponse
    {
        $date = $request->selectedDate();

        // with('user') で会員をまとめて読む。付けないと、予約の数だけ会員を探す SQL が増える（N+1 問題）
        $reservations = Reservation::query()
            ->with('user')
            ->active()
            ->where('date', $date->toDateString())
            ->get()
            ->keyBy('start_time');

        return response()->json([
            'data' => [
                'date' => $date->toDateString(),
                'slots' => array_map(fn (array $slot) => [
                    ...$slot,
                    'reservation' => $reservations->has($slot['start_time'])
                        ? new ReservationResource($reservations[$slot['start_time']])
                        : null,
                ], $availability->slots($date)),
            ],
        ]);
    }

    /** 電話予約の代理登録。成功すると 201 を返す */
    public function store(StoreReservationRequest $request, ReservationService $reservations): ReservationResource
    {
        return new ReservationResource(
            $reservations->reserveByStaff($request->person(), $request->selectedDate(), $request->startTime()),
        );
    }

    public function destroy(int $reservation, ReservationService $reservations): Response
    {
        $reservations->cancelByStaff($reservation);

        return response()->noContent();
    }
}
