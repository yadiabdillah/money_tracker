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
        Schema::create('telegram_webhook_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('update_id')->unique('telegram_webhook_logs_update_id_unique');
            $table->bigInteger('telegram_user_id')->nullable();
            $table->bigInteger('chat_id')->nullable();
            $table->string('command', 64)->nullable();
            $table->enum('status', ['processed', 'ignored', 'failed'])->default('processed');
            $table->timestamps();

            $table->index('telegram_user_id', 'telegram_webhook_logs_telegram_user_id_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('telegram_webhook_logs');
    }
};
