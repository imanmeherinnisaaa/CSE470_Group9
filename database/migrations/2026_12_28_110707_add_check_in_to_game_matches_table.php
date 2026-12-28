<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_matches', function (Blueprint $table) {
            if (! Schema::hasColumn('game_matches', 'check_in_deadline')) {
                $table->dateTime('check_in_deadline')->nullable();
            }
            if (! Schema::hasColumn('game_matches', 'entry1_checked_in_at')) {
                $table->dateTime('entry1_checked_in_at')->nullable();
            }
            if (! Schema::hasColumn('game_matches', 'entry2_checked_in_at')) {
                $table->dateTime('entry2_checked_in_at')->nullable();
            }
            if (! Schema::hasColumn('game_matches', 'is_forfeit')) {
                $table->boolean('is_forfeit')->default(false);
            }
            if (! Schema::hasColumn('game_matches', 'forfeit_reason')) {
                $table->string('forfeit_reason')->nullable(); // no_show | double_no_show | organizer
            }
        });
    }

    public function down(): void
    {
        Schema::table('game_matches', function (Blueprint $table) {
            $table->dropColumn([
                'check_in_deadline', 'entry1_checked_in_at', 'entry2_checked_in_at',
                'is_forfeit', 'forfeit_reason',
            ]);
        });
    }
};
