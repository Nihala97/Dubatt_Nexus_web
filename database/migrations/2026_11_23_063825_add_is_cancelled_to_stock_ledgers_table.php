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
        Schema::table('stock_ledgers', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_ledgers', 'is_cancelled')) {
                $table->boolean('is_cancelled')->default(false)->after('is_active')->index();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_ledgers', function (Blueprint $table) {
            if (Schema::hasColumn('stock_ledgers', 'is_cancelled')) {
                $table->dropIndex(['is_cancelled']);
                $table->dropColumn('is_cancelled');
            }
        });
    }
};
