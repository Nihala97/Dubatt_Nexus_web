<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('bbsu_batches') && !Schema::hasColumn('bbsu_batches', 'period')) {
            Schema::table('bbsu_batches', function (Blueprint $table) {
                $table->string('period', 100)->nullable()->after('category');
            });
        }

        if (Schema::hasTable('smelting_batches') && !Schema::hasColumn('smelting_batches', 'period')) {
            Schema::table('smelting_batches', function (Blueprint $table) {
                $table->string('period', 100)->nullable()->after('charge_no');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bbsu_batches') && Schema::hasColumn('bbsu_batches', 'period')) {
            Schema::table('bbsu_batches', function (Blueprint $table) {
                $table->dropColumn('period');
            });
        }

        if (Schema::hasTable('smelting_batches') && Schema::hasColumn('smelting_batches', 'period')) {
            Schema::table('smelting_batches', function (Blueprint $table) {
                $table->dropColumn('period');
            });
        }
    }
};

