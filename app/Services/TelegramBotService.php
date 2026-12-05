<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Category;
use App\Models\TelegramWebhookLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Telegram\Bot\Api;

class TelegramBotService
{
    private const LINK_CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        protected AccountService $accountService,
        protected TransactionService $transactionService,
        protected DashboardService $dashboardService
    ) {}

    /**
     * Process an incoming Telegram Bot webhook update idempotently.
     *
     * @param  array<string, mixed>  $payload
     * @return array{status: 'processed'|'duplicate'|'ignored', command: ?string}
     */
    public function handleWebhookUpdate(array $payload): array
    {
        $updateId = $payload['update_id'] ?? null;
        $message = $payload['message'] ?? null;

        if (!is_numeric($updateId) || (int) $updateId <= 0 || !is_array($message)) {
            return ['status' => 'ignored', 'command' => null];
        }

        $text = isset($message['text']) && is_string($message['text']) ? trim($message['text']) : '';
        $chatId = isset($message['chat']['id']) && is_numeric($message['chat']['id']) ? (int) $message['chat']['id'] : null;
        $telegramUserId = isset($message['from']['id']) && is_numeric($message['from']['id']) ? (int) $message['from']['id'] : null;
        $telegramUsername = isset($message['from']['username']) && is_string($message['from']['username'])
            ? ltrim(trim($message['from']['username']), '@')
            : null;

        if ($text === '' || $chatId === null || $telegramUserId === null) {
            return ['status' => 'ignored', 'command' => null];
        }

        $command = $this->extractCommand($text);

        try {
            $log = TelegramWebhookLog::create([
                'update_id' => (int) $updateId,
                'telegram_user_id' => $telegramUserId,
                'chat_id' => $chatId,
                'command' => $command,
                'status' => 'processed',
            ]);
        } catch (UniqueConstraintViolationException) {
            return ['status' => 'duplicate', 'command' => $command];
        }

        $rateLimitKey = "tg-cmd:{$telegramUserId}";
        if (RateLimiter::tooManyAttempts($rateLimitKey, 10)) {
            $this->sendMessage($chatId, 'Too many commands sent. Please wait a minute and try again.');

            return ['status' => 'processed', 'command' => $command];
        }
        RateLimiter::hit($rateLimitKey, 60);

        try {
            $reply = $this->dispatchCommand($command, $text, $telegramUserId, $telegramUsername);
            $this->sendMessage($chatId, $reply);
        } catch (\Throwable $e) {
            $log->update(['status' => 'failed']);
            Log::error('Telegram webhook command failed', [
                'update_id' => (int) $updateId,
                'command' => $command,
                'error' => $e->getMessage(),
            ]);

            $this->sendMessage($chatId, 'Sorry, something went wrong while processing your request.');
        }

        return ['status' => 'processed', 'command' => $command];
    }

    /**
     * Generate an 8-character one-time uppercase alphanumeric link code valid for 15 minutes.
     *
     * @return array{code: string, expires_at: Carbon}
     */
    public function generateLinkCode(User $user): array
    {
        $maxIndex = strlen(self::LINK_CODE_ALPHABET) - 1;

        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::LINK_CODE_ALPHABET[random_int(0, $maxIndex)];
            }
            $hash = hash('sha256', $code);
        } while (User::where('telegram_link_token', $hash)->exists());

        $expiresAt = now()->addMinutes(15);

        $user->forceFill([
            'telegram_link_token' => $hash,
            'telegram_link_expires_at' => $expiresAt,
        ])->save();

        return [
            'code' => $code,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Unlink a user's Telegram account metadata.
     */
    public function unlinkUser(User $user): void
    {
        $user->forceFill([
            'telegram_id' => null,
            'telegram_username' => null,
            'telegram_linked_at' => null,
        ])->save();
    }

    /**
     * Route a parsed Telegram command to its handler.
     */
    private function dispatchCommand(?string $command, string $text, int $telegramUserId, ?string $telegramUsername): string
    {
        return match ($command) {
            '/start' => $this->handleStart($telegramUserId),
            '/link' => $this->handleLink($text, $telegramUserId, $telegramUsername),
            '/unlink' => $this->handleUnlink($telegramUserId),
            '/help' => $this->handleHelp(),
            '/balance' => $this->handleBalance($telegramUserId),
            '/summary' => $this->handleSummary($text, $telegramUserId),
            '/categories' => $this->handleCategories($telegramUserId),
            '/expense' => $this->handleRecordTransaction('expense', $text, $telegramUserId),
            '/income' => $this->handleRecordTransaction('income', $text, $telegramUserId),
            '/transfer' => $this->handleTransfer($text, $telegramUserId),
            default => $command !== null
                ? "Unknown command {$command}. Send /help to see available commands."
                : 'Send /help to see available commands.',
        };
    }

    /**
     * Handle /start command.
     */
    private function handleStart(int $telegramUserId): string
    {
        $user = $this->resolveLinkedUser($telegramUserId);
        if ($user !== null) {
            $familyName = $user->family?->name ?? 'your family';

            return "Welcome back, {$user->name}!\n"
                ."Linked Family: {$familyName}\n\n"
                ."Quick commands:\n"
                ."/balance — View account balances\n"
                ."/expense 50000 Food Lunch [@account] — Log an expense\n"
                ."/transfer 100000 Cash -> Bank Savings — Transfer between accounts\n"
                ."/summary — Monthly summary\n"
                ."/help — Show all commands";
        }

        return "Welcome to Money Tracker Bot!\n\n"
            ."To link your account:\n"
            ."1. Open Profile Settings in Money Tracker.\n"
            ."2. Click \"Generate Link Code\".\n"
            ."3. Send /link <CODE> here (e.g. /link ABCD1234).";
    }

    /**
     * Handle /link <CODE> command.
     */
    private function handleLink(string $text, int $telegramUserId, ?string $telegramUsername): string
    {
        $argument = $this->extractArguments($text);
        $code = strtoupper(trim($argument));

        if (!preg_match('/^[A-Z0-9]{8}$/', $code)) {
            return 'Usage: /link <8-CHAR-CODE> (generate a code from Profile Settings).';
        }

        $tokenHash = hash('sha256', $code);

        $targetUser = User::with('family')
            ->where('telegram_link_token', $tokenHash)
            ->where('telegram_link_expires_at', '>', now())
            ->where('is_active', true)
            ->first();

        if ($targetUser === null) {
            return 'Invalid or expired link code. Please generate a new code in Profile Settings.';
        }

        $alreadyBound = User::where('telegram_id', $telegramUserId)
            ->where('id', '!=', $targetUser->id)
            ->exists();

        if ($alreadyBound) {
            return 'This Telegram account is already linked to another user. Send /unlink first.';
        }

        $normalizedUsername = $telegramUsername !== null && $telegramUsername !== ''
            ? mb_substr($telegramUsername, 0, 64)
            : null;

        $targetUser->forceFill([
            'telegram_id' => $telegramUserId,
            'telegram_username' => $normalizedUsername,
            'telegram_linked_at' => now(),
            'telegram_link_token' => null,
            'telegram_link_expires_at' => null,
        ])->save();

        $familyName = $targetUser->family?->name ?? 'Unassigned';

        return "Account linked successfully!\nUser: {$targetUser->name}\nFamily: {$familyName}\n\nSend /help to get started.";
    }

    /**
     * Handle /unlink command.
     */
    private function handleUnlink(int $telegramUserId): string
    {
        $user = User::byTelegramId($telegramUserId)->first();
        if ($user === null) {
            return 'Your Telegram account is not currently linked.';
        }

        $this->unlinkUser($user);

        return 'Your Telegram account has been unlinked.';
    }

    /**
     * Handle /help command.
     */
    private function handleHelp(): string
    {
        return "Money Tracker Bot Commands:\n\n"
            ."/start — Welcome & status\n"
            ."/link <CODE> — Link your Money Tracker account\n"
            ."/unlink — Unlink your Telegram account\n"
            ."/balance — List active accounts and live balances\n"
            ."/expense <amount> <category> [description] [@account] — Record an expense\n"
            ."/income <amount> <category> [description] [@account] — Record an income\n"
            ."/transfer <amount> <from> -> <to> [note] — Transfer between accounts\n"
            ."/summary [YYYY-MM] — View monthly KPIs and top categories\n"
            ."/categories — List active income & expense categories\n"
            ."/help — Show this help message";
    }

    /**
     * Handle /balance command.
     */
    private function handleBalance(int $telegramUserId): string
    {
        $user = $this->resolveLinkedUser($telegramUserId);
        if ($user === null) {
            return $this->unlinkedPrompt();
        }

        $accounts = $this->accountService->getAccountsWithLiveBalances((int) $user->family_id, true);
        if ($accounts->isEmpty()) {
            return 'No active accounts found for your family.';
        }

        $lines = ["Active Account Balances:"];
        $total = 0.0;

        foreach ($accounts as $account) {
            $balance = (float) $account->live_balance;
            $total += $balance;
            $defaultTag = $account->is_default ? ' (Default)' : '';
            $lines[] = sprintf('• %s [%s]%s: %s', $account->name, $account->account_type, $defaultTag, number_format($balance, 2));
        }

        $lines[] = '';
        $lines[] = 'Total Balance: '.number_format($total, 2);

        return implode("\n", $lines);
    }

    /**
     * Handle /summary [YYYY-MM] command.
     */
    private function handleSummary(string $text, int $telegramUserId): string
    {
        $user = $this->resolveLinkedUser($telegramUserId);
        if ($user === null) {
            return $this->unlinkedPrompt();
        }

        $arg = trim($this->extractArguments($text));
        $month = null;
        if ($arg !== '') {
            if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $arg)) {
                return 'Invalid month format. Usage: /summary [YYYY-MM] (e.g. /summary 2026-06).';
            }
            $month = $arg;
        }

        $data = $this->dashboardService->getDashboardData($user, $month);
        $kpis = $data['kpis'];

        $lines = [
            "Summary for {$data['month_label']}:",
            '• Income: '.number_format((float) $kpis['total_income'], 2),
            '• Expense: '.number_format((float) $kpis['total_expense'], 2),
            '• Net: '.number_format((float) $kpis['net_balance'], 2),
            '• Transactions: '.$kpis['transaction_count'],
        ];

        $items = $data['category_breakdown']['items'] ?? [];
        if (count($items) > 0) {
            $lines[] = '';
            $lines[] = 'Top Expense Categories:';
            foreach ($items as $item) {
                $lines[] = sprintf('• %s: %s (%.1f%%)', $item['name'], number_format((float) $item['total'], 2), (float) $item['percentage']);
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Handle /categories command.
     */
    private function handleCategories(int $telegramUserId): string
    {
        $user = $this->resolveLinkedUser($telegramUserId);
        if ($user === null) {
            return $this->unlinkedPrompt();
        }

        $categories = $this->transactionService->getAccessibleCategories($user);
        if ($categories->isEmpty()) {
            return 'No active categories available.';
        }

        $expenses = $categories->where('type', 'expense')->pluck('name')->values()->all();
        $incomes = $categories->where('type', 'income')->pluck('name')->values()->all();

        $lines = ['Available Categories:'];
        $lines[] = 'Expense: '.(count($expenses) > 0 ? implode(', ', $expenses) : 'None');
        $lines[] = 'Income: '.(count($incomes) > 0 ? implode(', ', $incomes) : 'None');

        return implode("\n", $lines);
    }

    /**
     * Handle /expense and /income commands.
     */
    private function handleRecordTransaction(string $type, string $text, int $telegramUserId): string
    {
        $user = $this->resolveLinkedUser($telegramUserId);
        if ($user === null) {
            return $this->unlinkedPrompt();
        }

        $arguments = trim($this->extractArguments($text));
        if ($arguments === '' || !preg_match('/^(\S+)\s+(.+)$/s', $arguments, $matches)) {
            return "Usage: /{$type} <amount> <category> [description] [@account]";
        }

        $rawAmount = $matches[1];
        $remainder = trim($matches[2]);

        if (!is_numeric($rawAmount)) {
            return "Invalid amount '{$rawAmount}'. Usage: /{$type} <amount> <category> [description] [@account]";
        }

        $amount = round((float) $rawAmount, 2);
        if ($amount < 0.01 || $amount > 999999999999.99) {
            return 'Amount must be between 0.01 and 999,999,999,999.99.';
        }

        $familyId = (int) $user->family_id;
        $account = null;

        if (preg_match('/^(.*)(?:^|\s)@(.+)$/us', $remainder, $accMatch)) {
            $remainder = trim($accMatch[1]);
            $requestedAccountName = trim($accMatch[2]);
            $account = $this->resolveActiveAccountByName($familyId, $requestedAccountName);

            if ($account === null) {
                $activeAccountNames = Account::forFamily($familyId)
                    ->active()
                    ->orderBy('name')
                    ->pluck('name');

                if ($activeAccountNames->isEmpty()) {
                    return 'No active accounts found for your family.';
                }

                $availableAccounts = $activeAccountNames->implode(', ');

                return "Account '@{$requestedAccountName}' not found or inactive. Active accounts: {$availableAccounts}";
            }
        } else {
            $account = $this->accountService->ensureDefaultAccountForFamily($familyId);
        }

        if ($remainder === '') {
            return "Usage: /{$type} <amount> <category> [description] [@account]";
        }

        $categories = $this->transactionService->getAccessibleCategories($user)
            ->where('type', $type)
            ->sort(function (Category $a, Category $b): int {
                $lenDiff = mb_strlen($b->name) <=> mb_strlen($a->name);
                if ($lenDiff !== 0) {
                    return $lenDiff;
                }

                return ($b->family_id !== null ? 1 : 0) <=> ($a->family_id !== null ? 1 : 0);
            })
            ->values();

        $matchedCategory = null;
        $description = null;

        foreach ($categories as $category) {
            if (preg_match('/^'.preg_quote($category->name, '/').'(?:\s+(.*))?$/uis', $remainder, $catMatches)) {
                $matchedCategory = $category;
                $rawDescription = isset($catMatches[1]) ? trim($catMatches[1]) : '';
                $description = $rawDescription !== '' ? mb_substr($rawDescription, 0, 200) : null;
                break;
            }
        }

        if ($matchedCategory === null) {
            $available = $categories->pluck('name')->implode(', ');

            return "Category not found for {$type}. Available: {$available}";
        }

        $this->transactionService->createTransaction($user, [
            'account_id' => $account->id,
            'type' => $type,
            'category_id' => $matchedCategory->id,
            'amount' => $amount,
            'description' => $description,
            'transaction_date' => now()->toDateString(),
        ]);

        $updatedAccount = $this->accountService
            ->getAccountsWithLiveBalances($familyId, true)
            ->firstWhere('id', $account->id);
        $updatedBalance = $updatedAccount ? (float) $updatedAccount->live_balance : 0.0;

        $label = ucfirst($type);
        $reply = "{$label} recorded!\n"
            ."• Amount: ".number_format($amount, 2)."\n"
            ."• Category: {$matchedCategory->name}\n"
            ."• Account: {$account->name}\n";

        if ($description !== null) {
            $reply .= "• Note: {$description}\n";
        }

        $reply .= "• Updated Balance: ".number_format($updatedBalance, 2);

        return $reply;
    }

    /**
     * Handle /transfer command.
     */
    private function handleTransfer(string $text, int $telegramUserId): string
    {
        $user = $this->resolveLinkedUser($telegramUserId);
        if ($user === null) {
            return $this->unlinkedPrompt();
        }

        $arguments = trim($this->extractArguments($text));
        if ($arguments === '' || !preg_match('/^(\S+)\s+(.+)$/s', $arguments, $matches)) {
            return 'Usage: /transfer <amount> <from_account> -> <to_account> [note]';
        }

        $rawAmount = $matches[1];
        $remainder = trim($matches[2]);

        if (!is_numeric($rawAmount)) {
            return "Invalid amount '{$rawAmount}'. Usage: /transfer <amount> <from_account> -> <to_account> [note]";
        }

        $amount = round((float) $rawAmount, 2);
        if ($amount < 0.01 || $amount > 999999999999.99) {
            return 'Amount must be between 0.01 and 999,999,999,999.99.';
        }

        if (!str_contains($remainder, '->')) {
            return 'Usage: /transfer <amount> <from_account> -> <to_account> [note]';
        }

        [$rawFrom, $rawTo] = array_pad(preg_split('/->/u', $remainder, 2), 2, '');
        $fromName = trim($rawFrom);
        $toRemainder = trim($rawTo);

        if ($fromName === '' || $toRemainder === '') {
            return 'Usage: /transfer <amount> <from_account> -> <to_account> [note]';
        }

        $familyId = (int) $user->family_id;
        $activeAccounts = Account::forFamily($familyId)->active()->orderBy('name')->get();
        if ($activeAccounts->isEmpty()) {
            return 'No active accounts found for your family.';
        }

        $availableNames = $activeAccounts->pluck('name')->implode(', ');

        $fromAccount = $activeAccounts->first(
            fn (Account $account): bool => mb_strtolower(trim($account->name)) === mb_strtolower($fromName)
        );
        if ($fromAccount === null) {
            return "Source account '{$fromName}' not found or inactive. Active accounts: {$availableNames}";
        }

        $sortedAccounts = $activeAccounts
            ->sort(fn (Account $a, Account $b): int => mb_strlen($b->name) <=> mb_strlen($a->name))
            ->values();

        $toAccount = null;
        $note = null;

        foreach ($sortedAccounts as $account) {
            if (preg_match('/^'.preg_quote(trim($account->name), '/').'(?:\s+(.*))?$/uis', $toRemainder, $toMatches)) {
                $toAccount = $account;
                $rawNote = isset($toMatches[1]) ? trim($toMatches[1]) : '';
                $note = $rawNote !== '' ? mb_substr($rawNote, 0, 200) : null;
                break;
            }
        }

        if ($toAccount === null) {
            return "Destination account not found in '{$toRemainder}'. Active accounts: {$availableNames}";
        }

        if ((int) $fromAccount->id === (int) $toAccount->id) {
            return 'Source and destination accounts must be different.';
        }

        $this->accountService->createTransfer($user, [
            'from_account_id' => $fromAccount->id,
            'to_account_id' => $toAccount->id,
            'amount' => $amount,
            'description' => $note,
            'transaction_date' => now()->toDateString(),
        ]);

        $updatedAccounts = $this->accountService
            ->getAccountsWithLiveBalances($familyId, true)
            ->keyBy('id');

        $updatedFrom = $updatedAccounts->get($fromAccount->id);
        $updatedTo = $updatedAccounts->get($toAccount->id);
        $fromBalance = $updatedFrom ? (float) $updatedFrom->live_balance : 0.0;
        $toBalance = $updatedTo ? (float) $updatedTo->live_balance : 0.0;

        $reply = "Transfer recorded!\n"
            ."• Amount: ".number_format($amount, 2)."\n"
            ."• From: {$fromAccount->name} (Balance: ".number_format($fromBalance, 2).")\n"
            ."• To: {$toAccount->name} (Balance: ".number_format($toBalance, 2).")";

        if ($note !== null) {
            $reply .= "\n• Note: {$note}";
        }

        return $reply;
    }

    /**
     * Resolve an active family account by exact case-insensitive name.
     */
    private function resolveActiveAccountByName(int $familyId, string $name): ?Account
    {
        $normalized = mb_strtolower(trim($name));
        if ($normalized === '') {
            return null;
        }

        return Account::forFamily($familyId)
            ->active()
            ->get()
            ->first(fn (Account $account): bool => mb_strtolower(trim($account->name)) === $normalized);
    }

    /**
     * Find an active linked user with an assigned family.
     */
    private function resolveLinkedUser(int $telegramUserId): ?User
    {
        return User::with('family')
            ->active()
            ->byTelegramId($telegramUserId)
            ->whereNotNull('family_id')
            ->first();
    }

    /**
     * Extract normalized slash command name (e.g., '/expense') from message text.
     */
    private function extractCommand(string $text): ?string
    {
        if (!str_starts_with($text, '/')) {
            return null;
        }

        $parts = preg_split('/\s+/', $text, 2);
        $firstToken = $parts[0] ?? '';
        $commandOnly = explode('@', $firstToken)[0];

        return mb_substr(strtolower($commandOnly), 0, 64);
    }

    /**
     * Extract arguments following the first command token.
     */
    private function extractArguments(string $text): string
    {
        $parts = preg_split('/\s+/', trim($text), 2);

        return $parts[1] ?? '';
    }

    /**
     * Standard reply prompting unlinked users to link their account.
     */
    private function unlinkedPrompt(): string
    {
        return 'Your Telegram account is not linked to an active family account. Generate a code in Profile Settings and send /link <CODE>.';
    }

    /**
     * Send a plain text reply via the Telegram Bot API client.
     */
    private function sendMessage(int $chatId, string $text): void
    {
        $configuredToken = config('telegram.bots.mybot.token');
        $hasToken = is_string($configuredToken) && trim($configuredToken) !== '';

        if (!app()->isShared(Api::class) && !$hasToken) {
            Log::warning('Telegram bot token is not configured; skipping reply.');

            return;
        }

        app(Api::class)->sendMessage([
            'chat_id' => $chatId,
            'text' => $text,
        ]);
    }
}
