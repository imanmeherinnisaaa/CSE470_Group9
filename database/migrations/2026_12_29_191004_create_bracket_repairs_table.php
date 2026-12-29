<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bracket_repairs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('entry_id');
            $table->string('action');                       // withdrawn | disqualified
            $table->string('reason')->nullable();
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->unsignedSmallInteger('matches_forfeited')->default(0);
            $table->unsignedSmallInteger('slots_vacated')->default(0);
            $table->text('details')->nullable();            // one line per match that was changed
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bracket_repairs');
    }
};