<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAccountRequest;
use App\Http\Requests\StoreTransferRequest;
use App\Http\Requests\UpdateAccountRequest;
use App\Models\Account;
use App\Services\AccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function __construct(
        protected AccountService $accountService
    ) {}

    /**
     * Display family financial accounts with live balances, KPIs, and filters.
     */
    public function index(Request $request): View
    {
        $filters = [
            'account_type' => in_array($request->query('account_type'), ['bank', 'ewallet', 'cash'], true)
                ? $request->query('account_type')
                : '',
            'status' => in_array($request->query('status'), ['active', 'inactive'], true)
                ? $request->query('status')
                : '',
            'search' => is_string($request->query('search')) ? trim($request->query('search')) : '',
        ];

        $user = $request->user()->load('family');
        $data = $this->accountService->getFamilyAccountsData($user, $filters);
        $activeAccounts = $user->family_id
            ? $this->accountService->getAccountsWithLiveBalances((int) $user->family_id, true)
            : collect();

        return view('accounts.index', [
            'user' => $user,
            'accounts' => $data['accounts'],
            'activeAccounts' => $activeAccounts,
            'summary' => $data['summary'],
            'filters' => $filters,
        ]);
    }

    /**
     * Store a newly created financial account.
     */
    public function store(StoreAccountRequest $request): RedirectResponse
    {
        $this->accountService->createAccount($request->user(), $request->validated());

        return redirect()
            ->route('accounts.index')
            ->with('success', 'Account created successfully.');
    }

    /**
     * Update an existing family financial account.
     */
    public function update(UpdateAccountRequest $request, Account $account): RedirectResponse
    {
        $this->accountService->updateAccount($request->user(), $account, $request->validated());

        return redirect()
            ->back()
            ->with('success', 'Account updated successfully.');
    }

    /**
     * Toggle active/inactive status of a family account.
     */
    public function toggle(Request $request, Account $account): RedirectResponse
    {
        $result = $this->accountService->toggleAccountStatus($request->user(), $account);

        return redirect()
            ->back()
            ->with($result['toggled'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Delete an unused non-default family account.
     */
    public function destroy(Request $request, Account $account): RedirectResponse
    {
        $result = $this->accountService->deleteAccount($request->user(), $account);

        return redirect()
            ->back()
            ->with($result['deleted'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Record an account-to-account transfer within the family.
     */
    public function transfer(StoreTransferRequest $request): RedirectResponse
    {
        $this->accountService->createTransfer($request->user(), $request->validated());

        return redirect()
            ->back()
            ->with('success', 'Transfer completed successfully.');
    }
}
