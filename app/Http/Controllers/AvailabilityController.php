<?php

namespace App\Http\Controllers;

use App\Http\Requests\AvailabilityRequest;
use App\Services\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class AvailabilityController extends Controller
{
    /** 選んだ日（省いたときは今日）の空き状況と、予約できる日付の範囲。誰が予約しているかは返さない */
    public function show(AvailabilityRequest $request, Availability $availability): JsonResponse
    {
        $date = $request->selectedDate();

        return response()->json([
            'data' => [
                'date' => $date->toDateString(),
                'first_date' => CarbonImmutable::today()->toDateString(),
                'last_date' => $availability->lastDate()->toDateString(),
                'slots' => $availability->slots($date),
            ],
        ]);
    }
}
