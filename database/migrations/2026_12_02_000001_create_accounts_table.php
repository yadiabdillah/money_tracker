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
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')
                ->constrained('families')
                ->cascadeOnDelete();
            $table->string('name', 80);
            $table->enum('account_type', ['bank', 'ewallet', 'cash'])->default('bank');
            $table->string('account_number', 50)->nullable();
            $table->decimal('initial_balance', 15, 2)->default(0.00);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['family_id', 'name'], 'accounts_family_name_unique');
            $table->index(['family_id', 'is_active'], 'accounts_family_active_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
