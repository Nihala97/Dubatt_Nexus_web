<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('smelting_raw_materials') && !Schema::hasColumn('smelting_raw_materials', 'lot_no')) {
            Schema::table('smelting_raw_materials', function (Blueprint $table) {
                $table->string('lot_no', 100)->nullable()->after('bbsu_batch_no');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('smelting_raw_materials') && Schema::hasColumn('smelting_raw_materials', 'lot_no')) {
            Schema::table('smelting_raw_materials', function (Blueprint $table) {
                $table->dropColumn('lot_no');
            });
        }
    }
};

