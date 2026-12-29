<?php

use App\Http\Controllers\RescheduleController;
use Illuminate\Support\Facades\Route;

// Included from routes/web.php (so it already runs in the 'web' middleware group).
Route::middleware('auth')->group(function () {
    Route::get('/matches/{gameMatch}/reschedule', [RescheduleController::class, 'show'])->name('reschedule.show');
    Route::post('/matches/{gameMatch}/reschedule', [RescheduleController::class, 'store'])->name('reschedule.store');
    Route::post('/reschedules/{proposal}/counter', [RescheduleController::class, 'counter'])->name('reschedule.counter');
    Route::patch('/reschedules/{proposal}/accept', [RescheduleController::class, 'accept'])->name('reschedule.accept');
    Route::patch('/reschedules/{proposal}/decline', [RescheduleController::class, 'decline'])->name('reschedule.decline');
    Route::put('/tournaments/{tournament}/reschedule-settings/{matchId}', [RescheduleController::class, 'updateSettings'])
        ->name('reschedule.settings');
});
