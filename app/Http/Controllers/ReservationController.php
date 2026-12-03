<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReservationRequest;
use App\Models\Resource;
use App\Services\CreateReservation;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class ReservationController extends Controller
{
    public function store(StoreReservationRequest $request, Resource $resource, CreateReservation $create): RedirectResponse
    {
        $input = $request->validated();
        $day = CarbonImmutable::parse($input['date'], Resource::TIMEZONE)->startOfDay();
        $location = ['resource_id' => $resource->id, 'date' => $input['date']];

        try {
            $create->handle(
                $request->user(),
                $resource,
                $day->addMinutes($input['first_slot'] * Resource::SLOT_MINUTES),
                $day->addMinutes(($input['last_slot'] + 1) * Resource::SLOT_MINUTES),
            );
        } catch (ValidationException $exception) {
            return redirect()->route('calendar', $location)->withErrors($exception->errors());
        }

        return redirect()->route('calendar', $location)->with('status', '預約成功。');
    }
}
