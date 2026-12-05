<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Family;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AccountService;
use App\Services\TelegramBotService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Telegram\Bot\Api;
use Telegram\Bot\Objects\Message;
use Tests\TestCase;

class TelegramWebhookTest extends TestCase
{
    use DatabaseTransactions;

    private string $webhookSecret = 'test-telegram-webhook-secret';

    /** @var array<int, array<string, mixed>> */
    private array $sentMessages = [];

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('telegram.webhook_secret', $this->webhookSecret);
        $this->sentMessages = [];

        $apiMock = Mockery::mock(Api::class);
        $apiMock->shouldReceive('sendMessage')
            ->andReturnUsing(function (array $params): Message {
                $this->sentMessages[] = $params;

                return new Message(['message_id' => count($this->sentMessages)]);
            });

        $this->app->instance(Api::class, $apiMock);
        $this->app->instance('telegram.bot', $apiMock);
    }

    /**
     * @return array{0: Family, 1: User, 2: Account}
     */
    private function createTenant(?int $telegramId = null, ?string $telegramUsername = null): array
    {
        $family = Family::create([
            'name' => 'Telegram Test Family',
            'invite_code' => Family::generateInviteCode(),
        ]);

        $user = User::create([
            'family_id' => $family->id,
            'name' => 'Telegram Tester',
            'email' => 'tg_' . uniqid('', true) . '@example.com',
            'password' => Hash::make('password123'),
            'telegram_id' => $telegramId,
            'telegram_username' => $telegramUsername,
            'telegram_linked_at' => $telegramId ? now() : null,
            'role' => 'admin',
            'is_active' => true,
        ]);

        $account = Account::create([
            'family_id' => $family->id,
            'name' => 'Main Cash',
            'account_type' => 'cash',
            'initial_balance' => 500000.00,
            'is_default' => true,
            'is_active' => true,
        ]);

        return [$family, $user, $account];
    }

    private function webhookPayload(int $updateId, int $telegramUserId, string $text, string $username = 'tg_tester'): array
    {
        return [
            'update_id' => $updateId,
            'message' => [
                'message_id' => $updateId,
                'from' => [
                    'id' => $telegramUserId,
                    'is_bot' => false,
                    'first_name' => 'Tester',
                    'username' => $username,
                ],
                'chat' => [
                    'id' => $telegramUserId,
                    'type' => 'private',
                ],
                'date' => time(),
                'text' => $text,
            ],
        ];
    }

    public function test_webhook_rejects_missing_invalid_or_unconfigured_secret_with_403(): void
    {
        $payload = $this->webhookPayload(10001, 555001, '/start');

        $this->postJson('/api/telegram/webhook', $payload)
            ->assertStatus(403);

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'wrong-secret')
            ->postJson('/api/telegram/webhook', $payload)
            ->assertStatus(403);

        config()->set('telegram.webhook_secret', '');
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', '')
            ->postJson('/api/telegram/webhook', $payload)
            ->assertStatus(403);
    }

    public function test_webhook_handles_start_help_and_one_time_link_code(): void
    {
        [, $user] = $this->createTenant();

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $this->webhookSecret)
            ->postJson('/api/telegram/webhook', $this->webhookPayload(20001, 777001, '/start'))
            ->assertOk();

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $this->webhookSecret)
            ->postJson('/api/telegram/webhook', $this->webhookPayload(20002, 777001, '/help'))
            ->assertOk();

        $linkData = app(TelegramBotService::class)->generateLinkCode($user);

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $this->webhookSecret)
            ->postJson('/api/telegram/webhook', $this->webhookPayload(20003, 777001, '/link ' . $linkData['code'], 'alice_tg'))
            ->assertOk();

        $user->refresh();
        $this->assertSame(777001, $user->telegram_id);
        $this->assertSame('alice_tg', $user->telegram_username);
        $this->assertNotNull($user->telegram_linked_at);
        $this->assertNull($user->telegram_link_token);
        $this->assertNull($user->telegram_link_expires_at);
        $this->assertGreaterThanOrEqual(3, count($this->sentMessages));
    }

    public function test_webhook_is_idempotent_on_duplicate_update_id(): void
    {
        [$family, $user] = $this->createTenant(888001, 'dedupe_user');

        Category::create([
            'family_id' => $family->id,
            'name' => 'Food',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $payload = $this->webhookPayload(30001, 888001, '/expense 25000 Food Lunch');

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $this->webhookSecret)
            ->postJson('/api/telegram/webhook', $payload)
            ->assertOk();

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $this->webhookSecret)
            ->postJson('/api/telegram/webhook', $payload)
            ->assertOk();

        $this->assertSame(
            1,
            Transaction::where('family_id', $family->id)->where('user_id', $user->id)->count()
        );
        $this->assertDatabaseHas('telegram_webhook_logs', [
            'update_id' => 30001,
        ]);
    }

    public function test_webhook_executes_expense_income_balance_categories_summary_and_unlink(): void
    {
        [$family, $user] = $this->createTenant(999001, 'power_user');

        $foodCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Food',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $salaryCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Salary',
            'type' => 'income',
            'is_active' => true,
        ]);

        // Unlinked Telegram ID cannot record transactions
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $this->webhookSecret)
            ->postJson('/api/telegram/webhook', $this->webhookPayload(40000, 123123, '/balance'))
            ->assertOk();

        // /expense
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $this->webhookSecret)
            ->postJson('/api/telegram/webhook', $this->webhookPayload(40001, 999001, '/expense 50000 Food Team Lunch'))
            ->assertOk();

        $this->assertDatabaseHas('transactions', [
            'family_id' => $family->id,
            'user_id' => $user->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 50000.00,
            'description' => 'Team Lunch',
        ]);

        // /income
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $this->webhookSecret)
            ->postJson('/api/telegram/webhook', $this->webhookPayload(40002, 999001, '/income 2000000 Salary Monthly Pay'))
            ->assertOk();

        $this->assertDatabaseHas('transactions', [
            'family_id' => $family->id,
            'user_id' => $user->id,
            'category_id' => $salaryCat->id,
            'type' => 'income',
            'amount' => 2000000.00,
            'description' => 'Monthly Pay',
        ]);

        // /balance, /categories, /summary
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $this->webhookSecret)
            ->postJson('/api/telegram/webhook', $this->webhookPayload(40003, 999001, '/balance'))
            ->assertOk();

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $this->webhookSecret)
            ->postJson('/api/telegram/webhook', $this->webhookPayload(40004, 999001, '/categories'))
            ->assertOk();

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $this->webhookSecret)
            ->postJson('/api/telegram/webhook', $this->webhookPayload(40005, 999001, '/summary ' . now()->format('Y-m')))
            ->assertOk();

        // /unlink
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $this->webhookSecret)
            ->postJson('/api/telegram/webhook', $this->webhookPayload(40006, 999001, '/unlink'))
            ->assertOk();

        $user->refresh();
        $this->assertNull($user->telegram_id);
        $this->assertNull($user->telegram_username);
        $this->assertNull($user->telegram_linked_at);
    }

    private function sendWebhookCommand(int $updateId, int $telegramUserId, string $text): string
    {
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $this->webhookSecret)
            ->postJson('/api/telegram/webhook', $this->webhookPayload($updateId, $telegramUserId, $text))
            ->assertOk();

        $lastMessage = end($this->sentMessages);

        return is_array($lastMessage) && isset($lastMessage['text']) ? (string) $lastMessage['text'] : '';
    }

    public function test_expense_and_income_support_optional_at_account_selector_and_default_fallback(): void
    {
        [$family, $user, $mainCash] = $this->createTenant(910001, 'acc_user');

        $bcaAbang = Account::create([
            'family_id' => $family->id,
            'name' => 'BCA ABANG',
            'account_type' => 'bank',
            'initial_balance' => 300000.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        $mainBank = Account::create([
            'family_id' => $family->id,
            'name' => 'Main Bank Account',
            'account_type' => 'bank',
            'initial_balance' => 1000000.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        $foodCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Food',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $salaryCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Salary',
            'type' => 'income',
            'is_active' => true,
        ]);

        // Case-insensitive multi-word @account with description
        $reply1 = $this->sendWebhookCommand(50001, 910001, '/expense 50000 Food Team Lunch @bca abang');
        $this->assertStringContainsString('Expense recorded!', $reply1);
        $this->assertStringContainsString('Account: BCA ABANG', $reply1);
        $this->assertStringContainsString('Note: Team Lunch', $reply1);
        $this->assertStringContainsString('Updated Balance: 250,000.00', $reply1);

        $this->assertDatabaseHas('transactions', [
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $bcaAbang->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 50000.00,
            'description' => 'Team Lunch',
        ]);

        // /income with multi-word @account and no description
        $reply2 = $this->sendWebhookCommand(50002, 910001, '/income 250000 Salary @Main Bank Account');
        $this->assertStringContainsString('Income recorded!', $reply2);
        $this->assertStringContainsString('Account: Main Bank Account', $reply2);
        $this->assertStringContainsString('Updated Balance: 1,250,000.00', $reply2);
        $this->assertStringNotContainsString('Note:', $reply2);

        $this->assertDatabaseHas('transactions', [
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $mainBank->id,
            'category_id' => $salaryCat->id,
            'type' => 'income',
            'amount' => 250000.00,
            'description' => null,
        ]);

        // Default account balance remains unchanged when @account was targeted
        $balancesBeforeFallback = app(AccountService::class)
            ->getAccountsWithLiveBalances($family->id, true)
            ->keyBy('id');
        $this->assertEquals(500000.00, (float) $balancesBeforeFallback->get($mainCash->id)->live_balance);
        $this->assertEquals(250000.00, (float) $balancesBeforeFallback->get($bcaAbang->id)->live_balance);
        $this->assertEquals(1250000.00, (float) $balancesBeforeFallback->get($mainBank->id)->live_balance);

        // Inline @ inside description (e.g. email) is preserved and falls back to default account
        $reply3 = $this->sendWebhookCommand(50003, 910001, '/expense 15000 Food Receipt to test@example.com');
        $this->assertStringContainsString('Account: Main Cash', $reply3);
        $this->assertStringContainsString('Note: Receipt to test@example.com', $reply3);
        $this->assertStringContainsString('Updated Balance: 485,000.00', $reply3);

        $this->assertDatabaseHas('transactions', [
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $mainCash->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 15000.00,
            'description' => 'Receipt to test@example.com',
        ]);

        // Omitting @account falls back to default account
        $reply4 = $this->sendWebhookCommand(50004, 910001, '/expense 10000 Food Coffee');
        $this->assertStringContainsString('Account: Main Cash', $reply4);
        $this->assertStringContainsString('Updated Balance: 475,000.00', $reply4);

        $this->assertDatabaseHas('transactions', [
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $mainCash->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 10000.00,
            'description' => 'Coffee',
        ]);
    }

    public function test_expense_with_unknown_inactive_or_cross_family_account_returns_error_and_creates_no_transaction(): void
    {
        [$family] = $this->createTenant(910002, 'acc_err_user');

        Account::create([
            'family_id' => $family->id,
            'name' => 'BCA ABANG',
            'account_type' => 'bank',
            'initial_balance' => 100000.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        Account::create([
            'family_id' => $family->id,
            'name' => 'Old Wallet',
            'account_type' => 'ewallet',
            'initial_balance' => 50000.00,
            'is_default' => false,
            'is_active' => false,
        ]);

        [$otherFamily] = $this->createTenant(910099, 'other_family_user');
        Account::create([
            'family_id' => $otherFamily->id,
            'name' => 'Secret Bank',
            'account_type' => 'bank',
            'initial_balance' => 900000.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        Category::create([
            'family_id' => $family->id,
            'name' => 'Food',
            'type' => 'expense',
            'is_active' => true,
        ]);

        foreach (['Unknown Bank', 'Old Wallet', 'Secret Bank'] as $idx => $invalidAccount) {
            $reply = $this->sendWebhookCommand(50101 + $idx, 910002, "/expense 50000 Food Lunch @{$invalidAccount}");
            $this->assertStringContainsString("Account '@{$invalidAccount}' not found or inactive.", $reply);
            $this->assertStringContainsString('Active accounts: BCA ABANG, Main Cash', $reply);
            $this->assertStringNotContainsString('Old Wallet', str_replace("'@Old Wallet'", '', $reply));
            $this->assertStringNotContainsString('Secret Bank', str_replace("'@Secret Bank'", '', $reply));
        }

        $usageReply = $this->sendWebhookCommand(50110, 910002, '/expense 50000 @BCA ABANG');
        $this->assertStringContainsString('Usage: /expense <amount> <category> [description] [@account]', $usageReply);

        $this->assertSame(0, Transaction::where('family_id', $family->id)->count());
    }

    public function test_transfer_command_transfers_between_multi_word_accounts_with_and_without_note(): void
    {
        [$family, $user, $mainCash] = $this->createTenant(910003, 'transfer_user');

        $mainBank = Account::create([
            'family_id' => $family->id,
            'name' => 'Main Bank Account',
            'account_type' => 'bank',
            'initial_balance' => 1000000.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        $bca = Account::create([
            'family_id' => $family->id,
            'name' => 'BCA',
            'account_type' => 'bank',
            'initial_balance' => 100000.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        $bcaAbang = Account::create([
            'family_id' => $family->id,
            'name' => 'BCA ABANG',
            'account_type' => 'bank',
            'initial_balance' => 200000.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        // Multi-word source & destination (longest-name-first ensures BCA ABANG matches before BCA) with note
        $reply1 = $this->sendWebhookCommand(50201, 910003, '/transfer 150000 main bank account -> bca abang Savings top-up');
        $this->assertStringContainsString('Transfer recorded!', $reply1);
        $this->assertStringContainsString('Amount: 150,000.00', $reply1);
        $this->assertStringContainsString('From: Main Bank Account (Balance: 850,000.00)', $reply1);
        $this->assertStringContainsString('To: BCA ABANG (Balance: 350,000.00)', $reply1);
        $this->assertStringContainsString('Note: Savings top-up', $reply1);

        $this->assertDatabaseHas('transactions', [
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $mainBank->id,
            'transfer_account_id' => $bcaAbang->id,
            'category_id' => null,
            'type' => 'transfer',
            'amount' => 150000.00,
            'description' => 'Savings top-up',
        ]);

        // Transfer without note
        $reply2 = $this->sendWebhookCommand(50202, 910003, '/transfer 50000 Main Cash -> BCA ABANG');
        $this->assertStringContainsString('Transfer recorded!', $reply2);
        $this->assertStringContainsString('From: Main Cash (Balance: 450,000.00)', $reply2);
        $this->assertStringContainsString('To: BCA ABANG (Balance: 400,000.00)', $reply2);
        $this->assertStringNotContainsString('Note:', $reply2);

        $this->assertDatabaseHas('transactions', [
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $mainCash->id,
            'transfer_account_id' => $bcaAbang->id,
            'category_id' => null,
            'type' => 'transfer',
            'amount' => 50000.00,
            'description' => null,
        ]);

        $balances = app(AccountService::class)
            ->getAccountsWithLiveBalances($family->id, true)
            ->keyBy('id');

        $this->assertEquals(450000.00, (float) $balances->get($mainCash->id)->live_balance);
        $this->assertEquals(850000.00, (float) $balances->get($mainBank->id)->live_balance);
        $this->assertEquals(400000.00, (float) $balances->get($bcaAbang->id)->live_balance);
        $this->assertEquals(100000.00, (float) $balances->get($bca->id)->live_balance);
    }

    public function test_transfer_command_rejects_invalid_requests_and_creates_no_transaction(): void
    {
        [$family] = $this->createTenant(910004, 'transfer_err_user');

        Account::create([
            'family_id' => $family->id,
            'name' => 'BCA ABANG',
            'account_type' => 'bank',
            'initial_balance' => 200000.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        Account::create([
            'family_id' => $family->id,
            'name' => 'Frozen Bank',
            'account_type' => 'bank',
            'initial_balance' => 100000.00,
            'is_default' => false,
            'is_active' => false,
        ]);

        [$otherFamily] = $this->createTenant(910098, 'other_transfer_user');
        Account::create([
            'family_id' => $otherFamily->id,
            'name' => 'External Bank',
            'account_type' => 'bank',
            'initial_balance' => 500000.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        $sameAccountReply = $this->sendWebhookCommand(50301, 910004, '/transfer 50000 Main Cash -> main cash');
        $this->assertStringContainsString('Source and destination accounts must be different.', $sameAccountReply);

        $unknownSourceReply = $this->sendWebhookCommand(50302, 910004, '/transfer 50000 Ghost Bank -> BCA ABANG');
        $this->assertStringContainsString("Source account 'Ghost Bank' not found or inactive.", $unknownSourceReply);
        $this->assertStringContainsString('Active accounts: BCA ABANG, Main Cash', $unknownSourceReply);

        $inactiveDestReply = $this->sendWebhookCommand(50303, 910004, '/transfer 50000 Main Cash -> Frozen Bank');
        $this->assertStringContainsString("Destination account not found in 'Frozen Bank'.", $inactiveDestReply);
        $this->assertStringContainsString('Active accounts: BCA ABANG, Main Cash', $inactiveDestReply);

        $crossFamilyReply = $this->sendWebhookCommand(50304, 910004, '/transfer 50000 Main Cash -> External Bank');
        $this->assertStringContainsString("Destination account not found in 'External Bank'.", $crossFamilyReply);

        $missingArrowReply = $this->sendWebhookCommand(50305, 910004, '/transfer 50000 Main Cash BCA ABANG');
        $this->assertStringContainsString('Usage: /transfer <amount> <from_account> -> <to_account> [note]', $missingArrowReply);

        $nonNumericReply = $this->sendWebhookCommand(50306, 910004, '/transfer abc Main Cash -> BCA ABANG');
        $this->assertStringContainsString("Invalid amount 'abc'.", $nonNumericReply);

        $outOfRangeReply = $this->sendWebhookCommand(50307, 910004, '/transfer 0 Main Cash -> BCA ABANG');
        $this->assertStringContainsString('Amount must be between 0.01 and 999,999,999,999.99.', $outOfRangeReply);

        $this->assertSame(0, Transaction::where('family_id', $family->id)->count());
    }

    public function test_help_and_start_replies_document_at_account_and_transfer(): void
    {
        $this->createTenant(910005, 'docs_user');

        $startReply = $this->sendWebhookCommand(50401, 910005, '/start');
        $this->assertStringContainsString('[@account]', $startReply);
        $this->assertStringContainsString('/transfer', $startReply);

        $helpReply = $this->sendWebhookCommand(50402, 910005, '/help');
        $this->assertStringContainsString('[@account]', $helpReply);
        $this->assertStringContainsString('/transfer', $helpReply);
    }
}
