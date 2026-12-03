<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReservationRequest;
use App\Models\Reservation;
use App\Models\Resource;
use App\Services\CancelReservationService;
use App\Services\CreateReservationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReservationController extends Controller
{
    public function index(Request $request): View
    {
        $reservations = $request->user()->reservations()
            ->with('resource')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->simplePaginate(15);

        return view('reservations.index', ['reservations' => $reservations, 'now' => Date::now()]);
    }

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

    public function cancel(
        Request $request,
        Reservation $reservation,
        CancelReservationService $cancelReservation,
    ): RedirectResponse {
        $list = redirect()->route('reservations.index');

        try {
            $cancelReservation->handle($request->user(), $reservation);
        } catch (ValidationException $exception) {
            return $list->withErrors($exception->errors());
        }

        return $list->with('status', '預約已取消，時段已釋出。');
    }
}
