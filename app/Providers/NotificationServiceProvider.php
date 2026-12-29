<?php

namespace App\Providers;

use App\Models\GameMatch;
use App\Observers\GameMatchObserver;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class NotificationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware(['web', 'auth'])->group(base_path('routes/notifications.php'));

        // GameMatch is built by another feature; attach the observer only once that model exists.
        if (class_exists(GameMatch::class)) {
            GameMatch::observe(GameMatchObserver::class);
        }
    }
}
