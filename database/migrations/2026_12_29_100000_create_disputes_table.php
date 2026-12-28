<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_match_id')->unique()->constrained('game_matches')->cascadeOnDelete();
            $table->string('status', 20)->default('open'); // open | resolved
            $table->dateTime('evidence_deadline');
            $table->foreignId('winner_entry_id')->nullable()->constrained('entries')->nullOnDelete();
            $table->foreignId('ruled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('ruling')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disputes');
    }
};