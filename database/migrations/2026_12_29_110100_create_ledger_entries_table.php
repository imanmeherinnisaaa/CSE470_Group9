<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->foreignId('entry_id')->constrained('entries')->restrictOnDelete();
            // Same shape as entries: user_id for solo entries, team_id for team entries.
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('team_id')->nullable()->index();
            $table->unsignedSmallInteger('placement');
            $table->unsignedBigInteger('amount');
            $table->string('kind', 10);                      // 'prize' | 'points'
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();   // no updated_at: rows are immutable

            // One payout per placement per tournament.
            $table->unique(['tournament_id', 'placement']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
    }
};
