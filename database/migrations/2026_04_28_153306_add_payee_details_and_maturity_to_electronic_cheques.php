<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('electronic_cheques', function (Blueprint $table) {
            $table->string('payee_name')->nullable()->after('receiver_id');
            $table->string('payee_account')->nullable()->after('payee_name');
            $table->date('maturity_date')->nullable()->after('issue_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('electronic_cheques', function (Blueprint $table) {
            //
        });
    }
};
