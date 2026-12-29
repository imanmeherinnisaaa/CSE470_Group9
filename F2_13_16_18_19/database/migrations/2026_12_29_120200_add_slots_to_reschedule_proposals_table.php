<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reschedule_proposals', function (Blueprint $table) {
            if (! Schema::hasColumn('reschedule_proposals', 'original_slot_id')) {
                $table->unsignedBigInteger('original_slot_id')->nullable()->after('responder_id');
            }
            if (! Schema::hasColumn('reschedule_proposals', 'proposed_slot_id')) {
                $table->unsignedBigInteger('proposed_slot_id')->nullable()->after('original_slot_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('reschedule_proposals', function (Blueprint $table) {
            $cols = array_filter(
                ['original_slot_id', 'proposed_slot_id'],
                fn (string $col) => Schema::hasColumn('reschedule_proposals', $col)
            );
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
