<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add currency column to electronic_cheques table.
     */
    public function up(): void
    {
        Schema::table('electronic_cheques', function (Blueprint $table) {
            $table->string('currency', 3)->default('USD')->after('amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('electronic_cheques', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }
};
