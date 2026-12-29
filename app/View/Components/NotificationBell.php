<?php

namespace App\View\Components;

use App\Services\NotificationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Navbar link with an unread badge. Drop <x-notification-bell /> into layouts/navigation.blade.php.
 */
class NotificationBell extends Component
{
    public int $count = 0;

    public function __construct(NotificationService $notifications)
    {
        $this->count = Auth::check() ? $notifications->unreadCount(Auth::user()) : 0;
    }

    public function render(): View
    {
        return view('components.notification-bell');
    }
}
