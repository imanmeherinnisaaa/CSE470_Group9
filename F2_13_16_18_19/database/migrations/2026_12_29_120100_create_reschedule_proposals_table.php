<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reschedule_proposals', function (Blueprint $table) {
            $table->id();
            // No FK on match_id: game_matches is created by another feature, so migration order never matters.
            $table->unsignedBigInteger('match_id')->index();
            $table->foreignId('parent_id')->nullable()->constrained('reschedule_proposals')->nullOnDelete();
            $table->foreignId('proposed_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('responder_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('original_slot_id');
            $table->unsignedBigInteger('proposed_slot_id');
            $table->dateTime('original_time');
            $table->dateTime('proposed_time');
            $table->string('status', 12)->default('pending'); // pending|accepted|countered|declined|expired
            $table->dateTime('expires_at');
            $table->dateTime('responded_at')->nullable();
            $table->timestamps();

            $table->index(['match_id', 'status']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reschedule_proposals');
    }
};
