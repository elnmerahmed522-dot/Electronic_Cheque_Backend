<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Add CHECK constraints to prevent negative balances at the database level.
     * This is a critical safety net — even if application logic fails,
     * the database will reject any transaction that would create a negative balance.
     */
    public function up(): void
    {
        // SQLite (used for testing) does not support ALTER TABLE ADD CONSTRAINT.
        // These constraints are enforced at the application layer for SQLite.
        // On MySQL/MariaDB (production), we apply the database-level constraints.
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement('ALTER TABLE bank_accounts ADD CONSTRAINT chk_balance_non_negative CHECK (balance >= 0)');
        DB::statement('ALTER TABLE bank_accounts ADD CONSTRAINT chk_held_balance_non_negative CHECK (held_balance >= 0)');
        DB::statement('ALTER TABLE electronic_cheques ADD CONSTRAINT chk_cheque_amount_positive CHECK (amount > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE bank_accounts DROP CONSTRAINT chk_balance_non_negative');
        DB::statement('ALTER TABLE bank_accounts DROP CONSTRAINT chk_held_balance_non_negative');
        DB::statement('ALTER TABLE electronic_cheques DROP CONSTRAINT chk_cheque_amount_positive');
    }
};
