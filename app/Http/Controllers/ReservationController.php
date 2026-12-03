<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReservationTimeRequest;
use App\Models\Reservation;
use App\Models\Resource;
use App\Services\CancelReservationService;
use App\Services\CreateReservationService;
use App\Services\RescheduleReservationService;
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
        ReservationTimeRequest $request,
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

    public function update(
        ReservationTimeRequest $request,
        Reservation $reservation,
        RescheduleReservationService $rescheduleReservation,
    ): RedirectResponse {
        [$start, $end] = $request->selectedTimes();

        try {
            $rescheduleReservation->handle($request->user(), $reservation, $start, $end);
        } catch (ValidationException $exception) {
            return redirect()->route('reservations.edit', [
                'reservation' => $reservation,
                'date' => $request->validated('date'),
            ])->withErrors($exception->errors());
        }

        return redirect()->route('reservations.index')->with('status', '改期成功。');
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
