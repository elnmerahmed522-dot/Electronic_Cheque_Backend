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
        Schema::create('electronic_cheques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issuer_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('receiver_id')->constrained('users')->onDelete('cascade');
            $table->decimal('amount', 15, 2);
            $table->enum('status', [
                'created', 'pending', 'approved', 'sent', 
                'verified', 'cashed', 'transferred', 'expired', 
                'rejected', 'cancelled'
            ])->default('created');
            $table->date('issue_date');
            $table->date('expiry_date');
            $table->string('digital_signature')->nullable()->unique();
            $table->text('qr_code')->nullable();
            $table->text('memo')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('electronic_cheques');
    }
};
