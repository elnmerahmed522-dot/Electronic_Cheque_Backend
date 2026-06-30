<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add soft deletes to users table (banking records must never be hard-deleted)
     * and change foreign key constraints from CASCADE to RESTRICT on financial tables.
     */
    public function up(): void
    {
        // 1. Add soft deletes to users
        Schema::table('users', function (Blueprint $table) {
            $table->softDeletes();
        });

        // 2. Drop old CASCADE foreign keys and re-create as RESTRICT
        Schema::table('electronic_cheques', function (Blueprint $table) {
            $table->dropForeign(['issuer_id']);
            $table->dropForeign(['receiver_id']);

            $table->foreign('issuer_id')
                ->references('id')
                ->on('users')
                ->onDelete('restrict');

            $table->foreign('receiver_id')
                ->references('id')
                ->on('users')
                ->onDelete('restrict');
        });

        Schema::table('cheque_approvals', function (Blueprint $table) {
            $table->dropForeign(['admin_id']);

            $table->foreign('admin_id')
                ->references('id')
                ->on('users')
                ->onDelete('restrict');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['cheque_id']);

            $table->foreign('cheque_id')
                ->references('id')
                ->on('electronic_cheques')
                ->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['cheque_id']);
            $table->foreign('cheque_id')
                ->references('id')
                ->on('electronic_cheques')
                ->onDelete('cascade');
        });

        Schema::table('cheque_approvals', function (Blueprint $table) {
            $table->dropForeign(['admin_id']);
            $table->foreign('admin_id')
                ->references('id')
                ->on('users')
                ->onDelete('cascade');
        });

        Schema::table('electronic_cheques', function (Blueprint $table) {
            $table->dropForeign(['issuer_id']);
            $table->dropForeign(['receiver_id']);

            $table->foreign('issuer_id')
                ->references('id')
                ->on('users')
                ->onDelete('cascade');

            $table->foreign('receiver_id')
                ->references('id')
                ->on('users')
                ->onDelete('cascade');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
