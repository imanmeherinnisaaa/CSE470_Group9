<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournament_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->unique()->constrained()->cascadeOnDelete();

            $table->unsignedBigInteger('champion_entry_id')->nullable();
            $table->string('champion_name')->nullable();

            $table->unsignedInteger('total_matches')->default(0);   // matches that were really played or forfeited (byes excluded)
            $table->unsignedInteger('forfeit_count')->default(0);
            $table->unsignedInteger('no_show_count')->default(0);
            $table->decimal('no_show_rate', 5, 2)->default(0);      // percent of those matches decided by a no-show

            $table->decimal('average_match_minutes', 8, 1)->nullable();
            $table->unsignedInteger('duration_sample')->default(0); // how many matches the average is based on

            $table->unsignedInteger('upset_count')->default(0);
            $table->json('champion_path')->nullable();
            $table->json('upsets')->nullable();

            $table->timestamp('generated_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->unsignedBigInteger('archived_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tournament_reports');
    }
};
