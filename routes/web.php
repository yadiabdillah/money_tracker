<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TransactionController;

/*
|--------------------------------------------------------------------------
| Web Routes - Authentication & Core Navigation
|--------------------------------------------------------------------------
*/

// Public landing / redirection
Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
});

// Guest-only routes (redirects authenticated users to /dashboard)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:3,1')
        ->name('register.store');
});

// Authenticated routes (redirects unauthenticated guests to /login)
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::resource('transactions', TransactionController::class)
        ->only(['index', 'store', 'update', 'destroy']);

    Route::resource('categories', CategoryController::class)
        ->only(['index', 'store', 'update', 'destroy']);
    Route::patch('/categories/{category}/toggle', [CategoryController::class, 'toggle'])
        ->name('categories.toggle');

    Route::resource('accounts', AccountController::class)
        ->only(['index', 'store', 'update', 'destroy']);
    Route::patch('/accounts/{account}/toggle', [AccountController::class, 'toggle'])
        ->name('accounts.toggle');
    Route::post('/accounts/transfer', [AccountController::class, 'transfer'])
        ->name('accounts.transfer');

    Route::get('/family', [FamilyController::class, 'index'])
        ->name('family.index');
    Route::put('/family', [FamilyController::class, 'update'])
        ->name('family.update');
    Route::post('/family/regenerate-invite', [FamilyController::class, 'regenerateInvite'])
        ->name('family.regenerate-invite');
    Route::patch('/family/members/{user}/role', [FamilyController::class, 'updateMemberRole'])
        ->name('family.members.role');
    Route::patch('/family/members/{user}/toggle', [FamilyController::class, 'toggleMember'])
        ->name('family.members.toggle');

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::post('/profile/telegram/link-code', [ProfileController::class, 'generateTelegramLinkCode'])
        ->name('profile.telegram.link-code');
    Route::delete('/profile/telegram/unlink', [ProfileController::class, 'unlinkTelegram'])
        ->name('profile.telegram.unlink');
    Route::post('/profile/api-tokens', [ProfileController::class, 'storeApiToken'])
        ->name('profile.api-tokens.store');
    Route::delete('/profile/api-tokens/{apiToken}', [ProfileController::class, 'destroyApiToken'])
        ->name('profile.api-tokens.destroy');
});
