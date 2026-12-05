<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramWebhookLog extends Model
{
    protected $table = 'telegram_webhook_logs';

    protected $fillable = [
        'update_id',
        'telegram_user_id',
        'chat_id',
        'command',
        'status',
    ];

    protected $casts = [
        'update_id' => 'integer',
        'telegram_user_id' => 'integer',
        'chat_id' => 'integer',
    ];
}
