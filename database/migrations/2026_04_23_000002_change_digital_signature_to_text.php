<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Change digital_signature from string(255) to text to accommodate
     * base64-encoded RSA signatures (~344 chars for 2048-bit keys).
     */
    public function up(): void
    {
        Schema::table('electronic_cheques', function (Blueprint $table) {
            $table->text('digital_signature')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('electronic_cheques', function (Blueprint $table) {
            $table->string('digital_signature')->nullable()->unique()->change();
        });
    }
};
