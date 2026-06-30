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
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->decimal('daily_transaction_limit', 15, 2)->default(50000.00);
            $table->decimal('standard_transaction_fee', 5, 2)->default(1.50);
            $table->decimal('min_withdrawal_amount', 15, 2)->default(25.00);
            $table->integer('risk_threshold_score')->default(85);
            $table->boolean('allow_international_transactions')->default(true);
            $table->boolean('auto_approve_verified_users')->default(true);
            $table->boolean('maintenance_mode')->default(false);
            $table->string('system_timezone')->default('UTC');
            $table->string('default_currency')->default('USD');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
