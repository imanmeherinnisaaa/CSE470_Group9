<?php

use App\Http\Controllers\ParticipantController;
use Illuminate\Support\Facades\Route;

// F12 - Withdrawal, Disqualification and Bracket Repair (Authoy)
// The controller checks that the user is the organizer of the tournament or a moderator.
Route::middleware('auth')->group(function () {
    Route::get('/tournaments/{tournament}/participants', [ParticipantController::class, 'index'])
        ->name('participants.index');

    Route::post('/entries/{entry}/withdraw', [ParticipantController::class, 'withdraw'])
        ->name('participants.withdraw');

    Route::post('/entries/{entry}/disqualify', [ParticipantController::class, 'disqualify'])
        ->name('participants.disqualify');
});