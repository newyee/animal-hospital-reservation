<?php

namespace App\Http\Controllers;

use App\Http\Requests\AvailabilityRequest;
use App\Services\Availability;
use Illuminate\Http\JsonResponse;

class AvailabilityController extends Controller
{
    /** 選んだ日の空き状況。誰が予約しているかは返さない */
    public function show(AvailabilityRequest $request, Availability $availability): JsonResponse
    {
        $date = $request->selectedDate();

        return response()->json([
            'data' => [
                'date' => $date->toDateString(),
                'slots' => $availability->slots($date),
            ],
        ]);
    }
}
