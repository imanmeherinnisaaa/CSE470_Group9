<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Organizer limits live in their own table so F19 never edits the Tournament model/migrations.
        Schema::create('reschedule_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('max_proposals')->default(3);       // per match, counters included
            $table->unsignedSmallInteger('response_hours')->default(24);    // time the opponent has to answer
            $table->unsignedSmallInteger('min_notice_hours')->default(2);   // new time must be at least this far away
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reschedule_settings');
    }
};
