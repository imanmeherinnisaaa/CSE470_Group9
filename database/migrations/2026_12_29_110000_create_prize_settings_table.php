<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kept in its own table so F18 does not need to edit the Tournament model or its migrations.
        Schema::create('prize_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('prize_pool')->default(0);   // integer units, so sums are exact
            $table->string('prize_type', 10)->default('points');    // 'prize' | 'points'
            $table->json('payout_percentages')->nullable();         // e.g. [50,30,20]
            $table->timestamp('finalized_at')->nullable();          // set once the ledger is written
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prize_settings');
    }
};
