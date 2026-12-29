<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">{{ $tournament->name }} · {{ ucfirst($settings->prize_type) }} ledger</h2>
    </x-slot>

    {{-- Presentation only: every rule and total comes from LedgerService via LedgerController. --}}
    <div class="py-6 max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-4">
        @if (session('status')) <div class="p-3 bg-green-100 rounded">{{ session('status') }}</div> @endif
        @if ($errors->any())
            <div class="p-3 bg-red-100 text-red-800 rounded">
                @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif

        <div class="bg-white shadow rounded p-6 text-sm grid grid-cols-3 gap-3">
            <div><b>Pool:</b> {{ number_format($settings->prize_pool) }}</div>
            <div><b>Recorded:</b> {{ number_format($total) }}</div>
            <div>
                @if ($settings->isFinalized())
                    <span class="px-2 py-1 text-xs bg-gray-700 text-white rounded">Locked {{ $settings->finalized_at->format('d M Y H:i') }}</span>
                @else
                    <span class="px-2 py-1 text-xs bg-yellow-300 rounded">Not distributed yet</span>
                @endif
            </div>
        </div>

        @if ($isOrganizer && ! $settings->isFinalized())
            {{-- Step 1: pool, type and percentages --}}
            <form method="POST" action="{{ route('ledger.configure', $tournament) }}" class="bg-white shadow rounded p-6 space-y-3">
                @csrf
                <h3 class="font-semibold">1. Payout settings</h3>
                <div>
                    <label class="block text-sm">Pool (whole units or points)</label>
                    <input type="number" name="prize_pool" min="1" class="border rounded w-full"
                           value="{{ old('prize_pool', $settings->prize_pool ?: '') }}">
                </div>
                <div>
                    <label class="block text-sm">Type</label>
                    <select name="prize_type" class="border rounded w-full">
                        @foreach (['points', 'prize'] as $type)
                            <option value="{{ $type }}" @selected(old('prize_type', $settings->prize_type) === $type)>{{ ucfirst($type) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm">Percentage per placement, 1st first (must total 100)</label>
                    <input type="text" name="percentages_text" class="border rounded w-full"
                           value="{{ old('percentages_text', implode(', ', $settings->percentages())) }}">
                </div>
                <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded">Save settings</button>
            </form>

            {{-- Step 2: confirm placements and record --}}
            @if ($settings->prize_pool > 0 && $paidPlaces > 0)
                <form method="POST" action="{{ route('ledger.distribute', $tournament) }}"
                      onsubmit="return confirm('Record payouts now? The ledger becomes permanent and cannot be edited.');"
                      class="bg-white shadow rounded p-6 space-y-3">
                    @csrf
                    <h3 class="font-semibold">2. Confirm placements and record payouts</h3>
                    @if ($tournament->status !== 'completed')
                        <p class="text-sm text-red-700">The tournament must be marked completed before payouts can be recorded.</p>
                    @endif
                    @for ($i = 1; $i <= $paidPlaces; $i++)
                        @php($chosen = old("placements.$i", $suggested[$i - 1] ?? null))
                        <div class="flex items-center gap-3">
                            <span class="w-16 text-sm">Place {{ $i }}</span>
                            <select name="placements[{{ $i }}]" class="border rounded flex-1">
                                <option value="">: choose :</option>
                                @foreach ($candidates as $candidate)
                                    <option value="{{ $candidate->id }}" @selected((int) $chosen === $candidate->id)>{{ $candidate->display_name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endfor
                    <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded">Record payouts</button>
                </form>
            @endif
        @endif

        <div class="bg-white shadow rounded p-6">
            <h3 class="font-semibold mb-3">Ledger</h3>
            <table class="w-full text-sm">
                <thead><tr class="text-left border-b"><th class="py-1">Place</th><th>Recipient</th><th class="text-right">Amount</th><th class="text-right">Recorded</th></tr></thead>
                <tbody>
                @forelse ($entries as $row)
                    <tr class="border-b">
                        <td class="py-1">{{ $row->placement }}</td>
                        <td>{{ $row->recipientName() }}</td>
                        <td class="text-right">{{ number_format($row->amount) }}</td>
                        <td class="text-right">{{ $row->created_at->format('d M Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-2 text-gray-500">No payouts recorded yet.</td></tr>
                @endforelse
                </tbody>
                @if ($entries->isNotEmpty())
                    <tfoot><tr class="font-semibold"><td colspan="2" class="pt-2">Total</td><td class="text-right pt-2">{{ number_format($total) }}</td><td></td></tr></tfoot>
                @endif
            </table>
        </div>
    </div>
</x-app-layout>
