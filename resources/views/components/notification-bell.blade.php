<x-nav-link :href="route('notifications.index')" :active="request()->routeIs('notifications.*')">
    Notifications
    @if ($count > 0)
        <span class="ml-1 px-1.5 py-0.5 text-xs bg-red-600 text-white rounded-full">{{ $count }}</span>
    @endif
</x-nav-link>
