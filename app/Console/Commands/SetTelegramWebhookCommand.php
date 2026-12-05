<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Telegram\Bot\Api;

class SetTelegramWebhookCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'telegram:set-webhook {--remove : Remove the active Telegram webhook}';

    /**
     * The console command description.
     */
    protected $description = 'Configure or remove the Telegram Bot webhook URL';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        /** @var Api $telegram */
        $telegram = app(Api::class);

        if ($this->option('remove')) {
            $telegram->removeWebhook();
            $this->info('Telegram webhook removed successfully.');

            return self::SUCCESS;
        }

        $url = config('telegram.bots.mybot.webhook_url');
        $secret = config('telegram.webhook_secret');

        if (!is_string($url) || trim($url) === '') {
            $this->error('TELEGRAM_WEBHOOK_URL is not configured.');

            return self::FAILURE;
        }

        if (!is_string($secret) || trim($secret) === '') {
            $this->error('TELEGRAM_WEBHOOK_SECRET is not configured.');

            return self::FAILURE;
        }

        $telegram->setWebhook([
            'url' => trim($url),
            'secret_token' => $secret,
        ]);

        $this->info('Telegram webhook configured successfully.');

        return self::SUCCESS;
    }
}
