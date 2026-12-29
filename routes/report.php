<?php

use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

// F20 - Post-Tournament Report and Archive
Route::middleware('auth')->group(function () {
    Route::get('/tournaments/{tournament}/report', [ReportController::class, 'show'])->name('report.show');
    Route::post('/tournaments/{tournament}/report/generate', [ReportController::class, 'generate'])->name('report.generate');
    Route::post('/tournaments/{tournament}/report/archive', [ReportController::class, 'archive'])->name('report.archive');
});
