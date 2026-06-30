<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // SQLite (testing) does not support MODIFY COLUMN — it uses TEXT for enum-like fields.
        // The values are validated at the application layer for SQLite.
        // MySQL/MariaDB (production) gets the full ENUM type enforcement.
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        // Add 'bank_teller' to users.role enum
        DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('customer', 'bank_admin', 'receiver', 'bank_teller') DEFAULT 'customer'");

        // Add 'flagged' to electronic_cheques.status enum
        DB::statement("ALTER TABLE electronic_cheques MODIFY COLUMN status ENUM('created', 'pending', 'approved', 'sent', 'verified', 'cashed', 'transferred', 'expired', 'rejected', 'cancelled', 'flagged') DEFAULT 'created'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('customer', 'bank_admin', 'receiver') DEFAULT 'customer'");
        DB::statement("ALTER TABLE electronic_cheques MODIFY COLUMN status ENUM('created', 'pending', 'approved', 'sent', 'verified', 'cashed', 'transferred', 'expired', 'rejected', 'cancelled') DEFAULT 'created'");
    }
};
