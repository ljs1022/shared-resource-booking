<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReservationRequest;
use App\Models\Resource;
use App\Services\CreateReservationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class ReservationController extends Controller
{
    public function store(
        StoreReservationRequest $request,
        Resource $resource,
        CreateReservationService $createReservation,
    ): RedirectResponse {
        [$start, $end] = $request->selectedTimes();
        $calendar = redirect()->route('calendar', [
            'resource_id' => $resource->id,
            'date' => $request->validated('date'),
        ]);

        try {
            $createReservation->handle($request->user(), $resource, $start, $end);
        } catch (ValidationException $exception) {
            return $calendar->withErrors($exception->errors());
        }

        return $calendar->with('status', '預約成功。');
    }
}
