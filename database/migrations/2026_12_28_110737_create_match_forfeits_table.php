<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_forfeits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_match_id')->constrained('game_matches')->cascadeOnDelete();
            $table->unsignedBigInteger('forfeiting_entry_id')->nullable(); // null when both players were absent
            $table->unsignedBigInteger('winner_entry_id')->nullable();
            $table->string('reason');                          // no_show | double_no_show | organizer
            $table->string('triggered_by')->default('system'); // system | organizer
            $table->dateTime('processed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_forfeits');
    }
};