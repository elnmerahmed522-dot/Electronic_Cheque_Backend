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
            $table->string('payee_email')->nullable()->after('payee_name');
            $table->string('guest_pin_hash')->nullable()->after('payee_email');
            $table->string('guest_token')->unique()->nullable()->after('guest_pin_hash');
            $table->timestamp('guest_token_expires_at')->nullable()->after('guest_token');
            $table->integer('pin_attempts')->default(0)->after('guest_token_expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('electronic_cheques', function (Blueprint $table) {
            $table->dropColumn([
                'payee_email',
                'guest_pin_hash',
                'guest_token',
                'guest_token_expires_at',
                'pin_attempts'
            ]);
        });
    }
};
