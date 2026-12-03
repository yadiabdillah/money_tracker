<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Add nullable account_id and transfer_account_id columns & foreign keys
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('account_id')
                ->nullable()
                ->after('user_id')
                ->constrained('accounts')
                ->restrictOnDelete();
            $table->foreignId('transfer_account_id')
                ->nullable()
                ->after('account_id')
                ->constrained('accounts')
                ->restrictOnDelete();
        });

        // 2. Make category_id nullable for transfer transactions
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('category_id')->nullable()->change();
        });

        // 3. Extend type enum to include 'transfer'
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE transactions MODIFY COLUMN type ENUM('income', 'expense', 'transfer') NOT NULL");
        }

        // 4. Backfill default account for all existing families & transactions
        $now = now();
        $families = DB::table('families')->select('id')->orderBy('id')->get();

        foreach ($families as $family) {
            $defaultAccountId = DB::table('accounts')
                ->where('family_id', $family->id)
                ->where('is_default', true)
                ->value('id');

            if (!$defaultAccountId) {
                $defaultAccountId = DB::table('accounts')
                    ->where('family_id', $family->id)
                    ->where('name', 'Main Bank Account')
                    ->value('id');
            }

            if (!$defaultAccountId) {
                $defaultAccountId = DB::table('accounts')->insertGetId([
                    'family_id' => $family->id,
                    'name' => 'Main Bank Account',
                    'account_type' => 'bank',
                    'account_number' => null,
                    'initial_balance' => 0.00,
                    'is_default' => true,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('transactions')
                ->where('family_id', $family->id)
                ->whereNull('account_id')
                ->update(['account_id' => $defaultAccountId]);
        }

        // 5. Enforce account_id NOT NULL after backfill
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('account_id')->nullable(false)->change();
        });

        // 6. Add composite indexes for account & transfer queries
        Schema::table('transactions', function (Blueprint $table) {
            $table->index(['family_id', 'account_id', 'is_deleted', 'transaction_date'], 'tx_family_account_date_idx');
            $table->index(['family_id', 'transfer_account_id', 'is_deleted', 'transaction_date'], 'tx_family_transfer_account_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // 1. Delete transfer rows before reverting category_id NOT NULL and type ENUM
        DB::table('transactions')->where('type', 'transfer')->delete();

        // 2. Drop composite indexes and foreign keys before dropping columns
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('tx_family_account_date_idx');
            $table->dropIndex('tx_family_transfer_account_idx');
            $table->dropForeign(['transfer_account_id']);
            $table->dropForeign(['account_id']);
            $table->dropColumn(['transfer_account_id', 'account_id']);
        });

        // 3. Revert category_id to NOT NULL
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('category_id')->nullable(false)->change();
        });

        // 4. Revert type ENUM
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE transactions MODIFY COLUMN type ENUM('income', 'expense') NOT NULL");
        }
    }
};
