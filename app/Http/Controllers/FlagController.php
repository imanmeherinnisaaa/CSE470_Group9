<?php

namespace App\Http\Controllers;

use App\Models\SuspiciousFlag;
use Illuminate\Http\Request;

class FlagController extends Controller
{
    /** Open flags for moderators to review, oldest first. */
    public function index()
    {
        $flags = SuspiciousFlag::where('status', SuspiciousFlag::OPEN)
            ->with(['gameMatch.entry1', 'gameMatch.entry2', 'user'])
            ->orderBy('created_at')
            ->get();

        return view('moderator.flags', compact('flags'));
    }

    /** The moderator either dismisses the flag or marks it as suspicious. */
    public function review(Request $request, SuspiciousFlag $flag)
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:dismiss,confirm'],
        ]);

        $flag->update([
            'status' => $validated['decision'] === 'confirm'
                ? SuspiciousFlag::CONFIRMED
                : SuspiciousFlag::DISMISSED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return redirect()
            ->route('flags.index')
            ->with('success', 'Flag reviewed.');
    }
}