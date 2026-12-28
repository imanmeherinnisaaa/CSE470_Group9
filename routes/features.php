<?php

use App\Http\Controllers\DisputeController;
use App\Http\Controllers\ModeratorController;
use Illuminate\Support\Facades\Route;

// F9 – Dispute Resolution Workflow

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
});