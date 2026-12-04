<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('refining_raw_materials') && !Schema::hasColumn('refining_raw_materials', 'ref_batch_no')) {
            Schema::table('refining_raw_materials', function (Blueprint $table) {
                $table->string('ref_batch_no', 100)->nullable()->after('ref_batch_id');
            });
        }

        if (Schema::hasTable('refining_chemicals') && !Schema::hasColumn('refining_chemicals', 'ref_batch_no')) {
            Schema::table('refining_chemicals', function (Blueprint $table) {
                $table->string('ref_batch_no', 100)->nullable()->after('ref_batch_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('refining_raw_materials') && Schema::hasColumn('refining_raw_materials', 'ref_batch_no')) {
            Schema::table('refining_raw_materials', function (Blueprint $table) {
                $table->dropColumn('ref_batch_no');
            });
        }

        if (Schema::hasTable('refining_chemicals') && Schema::hasColumn('refining_chemicals', 'ref_batch_no')) {
            Schema::table('refining_chemicals', function (Blueprint $table) {
                $table->dropColumn('ref_batch_no');
            });
        }
    }
};

