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
        Schema::table('users', function (Blueprint $table) {
            $table->string('telegram_username', 64)->nullable()->after('telegram_id');
            $table->timestamp('telegram_linked_at')->nullable()->after('telegram_username');
            $table->char('telegram_link_token', 64)
                ->nullable()
                ->unique('users_telegram_link_token_unique')
                ->after('telegram_linked_at');
            $table->timestamp('telegram_link_expires_at')->nullable()->after('telegram_link_token');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_telegram_link_token_unique');
            $table->dropColumn([
                'telegram_username',
                'telegram_linked_at',
                'telegram_link_token',
                'telegram_link_expires_at',
            ]);
        });
    }
};
