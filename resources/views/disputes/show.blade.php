<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">Dispute — Match #{{ $gameMatch->id }}</h2>
    </x-slot>

    <div class="max-w-3xl mx-auto p-6 space-y-6">

        @if(session('success'))
            <div class="bg-green-100 text-green-800 p-3 rounded">{{ session('success') }}</div>
        @endif

        @if($errors->any())
            <div class="bg-red-100 text-red-800 p-3 rounded">
                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <div class="bg-white p-6 rounded shadow">
            <p class="mb-2"><strong>Player 1:</strong> {{ $gameMatch->entry1?->display_name ?? 'TBD' }}</p>
            <p class="mb-2"><strong>Player 2:</strong> {{ $gameMatch->entry2?->display_name ?? 'TBD' }}</p>
            <p class="mb-2"><strong>Dispute status:</strong> {{ ucfirst($dispute->status) }}</p>

            @if($dispute->isOpen())
                <p><strong>Evidence deadline:</strong> {{ $dispute->evidence_deadline->format('d M Y, H:i') }}</p>
            @else
                <p class="mb-2"><strong>Winner:</strong> {{ $dispute->winner?->display_name }}</p>
                <p><strong>Ruling:</strong> {{ $dispute->ruling }}</p>
            @endif
        </div>

        <div class="bg-white p-6 rounded shadow">
            <h3 class="font-bold text-lg mb-3">Evidence</h3>

            @forelse($dispute->evidence as $item)
                <div class="border-b py-2">
                    <p class="font-semibold">{{ $item->submitter->name }}</p>
                    <p>{{ $item->description }}</p>
                </div>
            @empty
                <p class="text-gray-500">No evidence yet.</p>
            @endforelse
        </div>

        @if($isPlayer && $dispute->isOpen() && ! $dispute->deadlinePassed())
            <form method="POST" action="{{ route('disputes.evidence', $gameMatch) }}"
                  class="bg-white p-6 rounded shadow">
                @csrf
                <label class="block mb-2 font-semibold">Add your evidence</label>
                <textarea name="description" rows="4" required
                          class="border rounded w-full p-2 mb-3"></textarea>
                <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded">
                    Send evidence
                </button>
            </form>
        @endif

        @if($isModerator && $dispute->isOpen())
            <form method="POST" action="{{ route('disputes.ruling', $gameMatch) }}"
                  class="bg-white p-6 rounded shadow">
                @csrf
                <h3 class="font-bold text-lg mb-3">Moderator ruling</h3>

                <label class="block mb-2">Winner</label>
                <select name="winner_entry_id" required class="border rounded w-full p-2 mb-3">
                    @if($gameMatch->entry1)
                        <option value="{{ $gameMatch->entry1_id }}">{{ $gameMatch->entry1->display_name }}</option>
                    @endif
                    @if($gameMatch->entry2)
                        <option value="{{ $gameMatch->entry2_id }}">{{ $gameMatch->entry2->display_name }}</option>
                    @endif
                </select>

                <label class="block mb-2">Reason</label>
                <textarea name="ruling" rows="3" required
                          class="border rounded w-full p-2 mb-3"></textarea>

                <button type="submit" class="bg-gray-800 text-white px-4 py-2 rounded">
                    Save ruling
                </button>
            </form>
        @endif

        <a href="{{ route('dashboard') }}" class="text-blue-600 underline">Back to dashboard</a>
    </div>
</x-app-layout>