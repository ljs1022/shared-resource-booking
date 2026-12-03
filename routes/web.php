<?php

use App\Http\Controllers\AuthSessionController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\ResourceBlockController;
use App\Http\Controllers\ResourceCalendarController;
use App\Http\Controllers\ResourceSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/', [AuthSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthSessionController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
});

Route::middleware(['auth', 'can:manage-resources'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::resource('resources', ResourceSettingsController::class)->only(['index', 'create', 'store', 'edit', 'update']);
    Route::get('/resources/{resource}/blocks/create', [ResourceBlockController::class, 'create'])->name('resources.blocks.create');
    Route::post('/resources/{resource}/blocks', [ResourceBlockController::class, 'store'])->name('resources.blocks.store');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/calendar', [ResourceCalendarController::class, 'index'])->name('calendar');
    Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/resources/{resource}/reservations', [ReservationController::class, 'store'])->name('reservations.store');
    Route::get('/reservations/{reservation}/edit', [ResourceCalendarController::class, 'edit'])->name('reservations.edit');
    Route::patch('/reservations/{reservation}', [ReservationController::class, 'update'])->name('reservations.update');
    Route::patch('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])->name('reservations.cancel');
    Route::post('/logout', [AuthSessionController::class, 'destroy'])->name('logout');
});
