<?php

use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

// Loaded by NotificationServiceProvider inside the 'web' + 'auth' middleware groups.
Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.readAll');
