<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Services\NotificationService;
use Illuminate\Http\Request;

/**
 * F16. Thin controller: routes are wrapped in 'auth' (see NotificationServiceProvider),
 * and all rules live in NotificationService.
 */
class NotificationController extends Controller
{
    public function __construct(private NotificationService $notifications)
    {
    }

    public function index(Request $request)
    {
        return view('notifications.index', [
            'notifications' => $this->notifications->listFor($request->user()),
            'unreadCount'   => $this->notifications->unreadCount($request->user()),
        ]);
    }

    public function markRead(Request $request, AppNotification $notification)
    {
        abort_unless($this->notifications->markRead($notification, $request->user()), 403);

        return back()->with('status', 'Marked as read.');
    }

    public function markAllRead(Request $request)
    {
        $count = $this->notifications->markAllRead($request->user());

        return back()->with('status', "{$count} notification(s) marked as read.");
    }
}
