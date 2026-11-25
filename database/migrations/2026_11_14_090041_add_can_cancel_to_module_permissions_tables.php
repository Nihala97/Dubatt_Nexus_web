<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('user_module_permissions') && !Schema::hasColumn('user_module_permissions', 'can_cancel')) {
            Schema::table('user_module_permissions', function (Blueprint $table) {
                $table->boolean('can_cancel')->default(false)->after('can_delete');
            });
        }

        if (Schema::hasTable('profile_module_permissions') && !Schema::hasColumn('profile_module_permissions', 'can_cancel')) {
            Schema::table('profile_module_permissions', function (Blueprint $table) {
                $table->boolean('can_cancel')->default(false)->after('can_delete');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_module_permissions') && Schema::hasColumn('user_module_permissions', 'can_cancel')) {
            Schema::table('user_module_permissions', function (Blueprint $table) {
                $table->dropColumn('can_cancel');
            });
        }

        if (Schema::hasTable('profile_module_permissions') && Schema::hasColumn('profile_module_permissions', 'can_cancel')) {
            Schema::table('profile_module_permissions', function (Blueprint $table) {
                $table->dropColumn('can_cancel');
            });
        }
    }
};
