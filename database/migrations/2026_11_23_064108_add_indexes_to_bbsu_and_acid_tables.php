<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bbsu_input_details', function (Blueprint $table) {
            $table->index(['lot_no', 'is_active'], 'idx_bbsu_input_lot_active');
            $table->index(['bbsu_batch_id', 'is_active'], 'idx_bbsu_input_batch_active');
        });

        Schema::table('bbsu_batches', function (Blueprint $table) {
            $table->index('is_active', 'idx_bbsu_batches_active');
        });

        Schema::table('acid_test_percentage_details', function (Blueprint $table) {
            $table->index(['acid_test_id', 'is_active'], 'idx_at_pct_test_active');
        });

        Schema::table('acid_test_header', function (Blueprint $table) {
            $table->index(['status', 'is_active'], 'idx_at_header_status_active');
            $table->index('lot_number', 'idx_at_header_lot_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bbsu_input_details', function (Blueprint $table) {
            $table->dropIndex('idx_bbsu_input_lot_active');
            $table->dropIndex('idx_bbsu_input_batch_active');
        });

        Schema::table('bbsu_batches', function (Blueprint $table) {
            $table->dropIndex('idx_bbsu_batches_active');
        });

        Schema::table('acid_test_percentage_details', function (Blueprint $table) {
            $table->dropIndex('idx_at_pct_test_active');
        });

        Schema::table('acid_test_header', function (Blueprint $table) {
            $table->dropIndex('idx_at_header_status_active');
            $table->dropIndex('idx_at_header_lot_number');
        });
    }
};
