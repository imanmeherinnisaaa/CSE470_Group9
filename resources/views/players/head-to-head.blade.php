<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">Head to Head</h2>
    </x-slot>

    <div class="max-w-3xl mx-auto p-6 space-y-6">

        @if($errors->any())
            <div class="bg-red-100 text-red-800 p-3 rounded">
                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="GET" action="{{ route('players.head-to-head') }}"
              class="bg-white p-6 rounded shadow space-y-3">

            <label class="block font-semibold">Player 1</label>
            <select name="player1" required class="border rounded w-full p-2">
                <option value="">Choose a player</option>
                @foreach($players as $p)
                    <option value="{{ $p->id }}" @selected(request('player1') == $p->id)>
                        {{ $p->name }}
                    </option>
                @endforeach
            </select>

            <label class="block font-semibold">Player 2</label>
            <select name="player2" required class="border rounded w-full p-2">
                <option value="">Choose a player</option>
                @foreach($players as $p)
                    <option value="{{ $p->id }}" @selected(request('player2') == $p->id)>
                        {{ $p->name }}
                    </option>
                @endforeach
            </select>

            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded">
                Compare
            </button>
        </form>

        @if($h2h)
            <div class="bg-white p-6 rounded shadow space-y-2">
                <p><strong>Matches played:</strong> {{ $h2h['played'] }}</p>
                <p><strong>{{ $a->name }} wins:</strong> {{ $h2h['a_wins'] }}</p>
                <p><strong>{{ $b->name }} wins:</strong> {{ $h2h['b_wins'] }}</p>

                @if($h2h['played'] === 0)
                    <p class="text-gray-500">These two players have not finished a match yet.</p>
                @endif
            </div>
        @endif
    </div>
</x-app-layout>