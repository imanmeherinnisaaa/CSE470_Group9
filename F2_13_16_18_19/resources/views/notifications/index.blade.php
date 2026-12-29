<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">
            Notifications
            @if ($unreadCount > 0)
                <span class="ml-2 px-2 py-0.5 text-xs bg-red-600 text-white rounded-full">{{ $unreadCount }}</span>
            @endif
        </h2>
    </x-slot>

    {{-- Presentation only: data is prepared by NotificationController / NotificationService. --}}
    <div class="py-6 max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-3">
        @if (session('status')) <div class="p-3 bg-green-100 rounded">{{ session('status') }}</div> @endif

        @if ($unreadCount > 0)
            <form method="POST" action="{{ route('notifications.readAll') }}" class="text-right">
                @csrf
                <button type="submit" class="px-3 py-1 text-sm border rounded bg-white hover:bg-gray-50">Mark all as read</button>
            </form>
        @endif

        @forelse ($notifications as $n)
            <div class="bg-white shadow rounded p-4 flex justify-between gap-4 {{ $n->isRead() ? '' : 'border-l-4 border-indigo-500' }}">
                <div>
                    <div class="text-xs text-gray-500">{{ $n->typeLabel() }} · {{ $n->created_at->diffForHumans() }}</div>
                    <div class="{{ $n->isRead() ? '' : 'font-semibold' }}">{{ $n->message }}</div>
                </div>

                @unless ($n->isRead())
                    <form method="POST" action="{{ route('notifications.read', $n) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="px-3 py-1 text-sm bg-indigo-600 text-white rounded">Mark read</button>
                    </form>
                @endunless
            </div>
        @empty
            <p class="text-gray-500">You have no notifications yet.</p>
        @endforelse

        {{ $notifications->links() }}
    </div>
</x-app-layout>
