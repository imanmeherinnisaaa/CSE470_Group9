<?php

use App\Http\Controllers\LedgerController;
use Illuminate\Support\Facades\Route;

// Included from routes/web.php (so it already runs in the 'web' middleware group).
Route::middleware('auth')->group(function () {
    Route::get('/tournaments/{tournament}/ledger', [LedgerController::class, 'show'])->name('ledger.show');

    Route::middleware('role:organizer')->group(function () {
        Route::post('/tournaments/{tournament}/ledger/configure', [LedgerController::class, 'configure'])->name('ledger.configure');
        Route::post('/tournaments/{tournament}/ledger/distribute', [LedgerController::class, 'distribute'])->name('ledger.distribute');
    });
});
