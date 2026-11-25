<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('workflow_logs')) {
            Schema::create('workflow_logs', function (Blueprint $table) {
                $table->id();
                $table->string('module');                      // e.g. receiving, acid_testing, bbsu, smelting, refining
                $table->unsignedBigInteger('doc_id');          // record ID
                $table->string('doc_no')->nullable();          // e.g. lot_no or batch_no
                $table->string('action');                      // created, submitted, cancelled
                $table->text('remarks')->nullable();           // cancellation reason or notes
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();

                $table->index(['module', 'doc_id']);
                $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_logs');
    }
};
