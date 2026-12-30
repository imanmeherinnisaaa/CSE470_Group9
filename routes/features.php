<?php

use App\Http\Controllers\DisputeController;
use App\Http\Controllers\FlagController;
use App\Http\Controllers\ModeratorController;
use App\Http\Controllers\MyMatchesController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\RegistrationController;
use Illuminate\Support\Facades\Route;

// My Matches (links every player's matches to result and dispute pages)

Route::middleware('auth')->group(function () {
    Route::get('/my-matches', [MyMatchesController::class, 'index'])
        ->name('my-matches.index');
});

// Organizer: open entry for a tournament

Route::middleware(['auth', 'role:organizer'])->group(function () {
    Route::post('/tournaments/{tournament}/open-registration', [RegistrationController::class, 'open'])
        ->name('tournaments.open-registration');
});

// F9 - Dispute Resolution Workflow

Route::middleware('auth')->group(function () {
    Route::get('/matches/{gameMatch}/dispute', [DisputeController::class, 'show'])
        ->name('disputes.show');

    Route::post('/matches/{gameMatch}/dispute/evidence', [DisputeController::class, 'evidence'])
        ->name('disputes.evidence');
});

Route::middleware(['auth', 'role:moderator'])->group(function () {
    Route::get('/moderator', [ModeratorController::class, 'index'])
        ->name('moderator.index');

    Route::post('/matches/{gameMatch}/dispute/ruling', [DisputeController::class, 'ruling'])
        ->name('disputes.ruling');

    // F15 - Suspicious Result Detection
    Route::get('/moderator/flags', [FlagController::class, 'index'])
        ->name('flags.index');

    Route::post('/flags/{flag}/review', [FlagController::class, 'review'])
        ->name('flags.review');
});

// F14 - Player Profiles and Head-to-Head

Route::middleware('auth')->group(function () {
    Route::get('/players/{user}', [PlayerController::class, 'show'])
        ->name('players.show');

    Route::get('/head-to-head', [PlayerController::class, 'headToHead'])
        ->name('players.head-to-head');
});