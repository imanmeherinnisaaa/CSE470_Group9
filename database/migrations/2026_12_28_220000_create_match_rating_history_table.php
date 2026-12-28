<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_rating_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_match_id')
                ->unique()
                ->constrained('game_matches')
                ->cascadeOnDelete();

            $table->foreignId('user1_id')->constrained('users');
            $table->foreignId('user2_id')->constrained('users');

            $table->integer('rating1_before');
            $table->integer('rating2_before');
            $table->integer('rating1_after');
            $table->integer('rating2_after');
            $table->integer('change1');
            $table->integer('change2');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_rating_history');
    }
};