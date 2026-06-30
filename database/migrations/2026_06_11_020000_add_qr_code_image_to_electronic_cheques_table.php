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
            // Base64-encoded PNG data URI of the QR code image
            // Stored as LONGTEXT to accommodate large Base64 strings (~50-80 KB)
            $table->longText('qr_code_image')->nullable()->after('qr_code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('electronic_cheques', function (Blueprint $table) {
            $table->dropColumn('qr_code_image');
        });
    }
};
