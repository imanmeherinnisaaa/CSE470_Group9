<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">Create Tournament</h2>
    </x-slot>
    <div class="tf-page">
        <div class="tf-banner">
            <h1>Create Tournament</h1>
            <p>Configure tournament settings and competition rules.</p>
        </div>
        <form method="POST" action="{{ route('tournaments.store') }}" class="tf-panel space-y-4">
            @csrf

            @include('tournaments._form')
            <div class="tf-actions">
                <button type="submit" class="tf-btn">Create Tournament</button>
                <a class="tf-btn tf-secondary" href="{{ route('tournaments.index') }}">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
