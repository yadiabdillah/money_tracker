@extends('layouts.app')

@section('title', 'My Profile')
@section('page-title', 'My Profile')

@php
    $isAdmin = $user->role === 'admin';
    $familyName = $family?->name ?? 'Household';
@endphp

@section('content')
    <div class="container-fluid px-0">
        <!-- Row 1: Profile Summary Card -->
        <div class="card border-0 shadow-sm mb-4" id="profile-summary-card">
            <div class="card-body p-3 p-md-4">
                <div class="row g-3 g-md-4 align-items-center">
                    <div class="col-12 col-lg-6">
                        <div class="d-flex align-items-center gap-3">
                            <span class="kpi-icon bg-primary bg-opacity-10 text-primary flex-shrink-0">
                                <i class="bi bi-person-circle fs-3"></i>
                            </span>
                            <div class="min-w-0">
                                <h4 class="fw-bold text-dark mb-1 text-truncate">{{ $user->name }}</h4>
                                <div class="text-muted small mb-2 text-truncate">{{ $user->email }}</div>
                                <div class="d-flex align-items-center flex-wrap gap-2">
                                    @if ($isAdmin)
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Admin</span>
                                    @else
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Member</span>
                                    @endif

                                    @if ($user->is_active)
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">Active</span>
                                    @else
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Inactive</span>
                                    @endif

                                    @if ($telegram_linked)
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">
                                            <i class="bi bi-send me-1"></i>Linked
                                        </span>
                                    @else
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                            <i class="bi bi-send me-1"></i>Not Linked
                                        </span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-lg-6">
                        <div class="row g-3">
                            <div class="col-12 col-sm-6">
                                <div class="bg-light rounded-3 p-3 h-100">
                                    <div class="text-muted small fw-semibold text-uppercase mb-1">Family Workspace</div>
                                    <div class="fw-bold text-dark text-truncate">{{ $familyName }}</div>
                                </div>
                            </div>
                            <div class="col-12 col-sm-6">
                                <div class="bg-light rounded-3 p-3 h-100">
                                    <div class="text-muted small fw-semibold text-uppercase mb-1">Member Since</div>
                                    <div class="fw-bold text-dark">{{ $user->created_at?->format('d M Y') ?? '-' }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Validation Error Banner -->
        @if ($errors->any())
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                <div class="d-flex align-items-start gap-2">
                    <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                    <div>
                        <div class="fw-semibold mb-1">Please fix the following errors:</div>
                        <ul class="mb-0 ps-3 small">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <!-- Row 2: Two-Column Forms -->
        <div class="row g-3 g-md-4">
            <!-- Left: Update Profile Info Card -->
            <div class="col-12 col-lg-6">
                <div class="card border-0 shadow-sm h-100" id="profile-info-card">
                    <div class="card-header bg-white border-bottom py-3">
                        <h5 class="card-title fw-bold mb-0">Profile Information</h5>
                        <small class="text-muted">Update your account display name and email address</small>
                    </div>

                    <div class="card-body">
                        <form method="POST" action="{{ route('profile.update') }}" id="profile-info-form">
                            @csrf
                            @method('PUT')

                            <div class="mb-3">
                                <label for="profile-name-input" class="form-label fw-semibold small">
                                    Full Name <span class="text-danger">*</span>
                                </label>
                                <input type="text"
                                       name="name"
                                       id="profile-name-input"
                                       class="form-control @error('name') is-invalid @enderror"
                                       value="{{ old('name', $user->name) }}"
                                       maxlength="100"
                                       required
                                       autocomplete="name">
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="mb-4">
                                <label for="profile-email-input" class="form-label fw-semibold small">
                                    Email Address <span class="text-danger">*</span>
                                </label>
                                <input type="email"
                                       name="email"
                                       id="profile-email-input"
                                       class="form-control @error('email') is-invalid @enderror"
                                       value="{{ old('email', $user->email) }}"
                                       maxlength="255"
                                       required
                                       autocomplete="email">
                                @error('email')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="d-flex justify-content-end">
                                <button type="submit" id="profile-info-submit-btn" class="btn btn-primary d-inline-flex align-items-center gap-1">
                                    <i class="bi bi-check2"></i>
                                    <span>Save Profile</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Right: Change Password Card -->
            <div class="col-12 col-lg-6">
                <div class="card border-0 shadow-sm h-100" id="profile-password-card">
                    <div class="card-header bg-white border-bottom py-3">
                        <h5 class="card-title fw-bold mb-0">Change Password</h5>
                        <small class="text-muted">Ensure your account uses a strong password of at least 8 characters</small>
                    </div>

                    <div class="card-body">
                        <form method="POST" action="{{ route('profile.password.update') }}" id="profile-password-form">
                            @csrf
                            @method('PUT')

                            <div class="mb-3">
                                <label for="current-password-input" class="form-label fw-semibold small">
                                    Current Password <span class="text-danger">*</span>
                                </label>
                                <div class="input-group has-validation">
                                    <input type="password"
                                           name="current_password"
                                           id="current-password-input"
                                           class="form-control @error('current_password') is-invalid @enderror"
                                           required
                                           autocomplete="current-password">
                                    <button type="button"
                                            class="btn btn-outline-secondary toggle-password-btn"
                                            data-target="#current-password-input"
                                            aria-label="Toggle current password visibility">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    @error('current_password')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="new-password-input" class="form-label fw-semibold small">
                                    New Password <span class="text-danger">*</span>
                                </label>
                                <div class="input-group has-validation">
                                    <input type="password"
                                           name="password"
                                           id="new-password-input"
                                           class="form-control @error('password') is-invalid @enderror"
                                           minlength="8"
                                           required
                                           autocomplete="new-password">
                                    <button type="button"
                                            class="btn btn-outline-secondary toggle-password-btn"
                                            data-target="#new-password-input"
                                            aria-label="Toggle new password visibility">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    @error('password')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <div class="mb-4">
                                <label for="confirm-password-input" class="form-label fw-semibold small">
                                    Confirm New Password <span class="text-danger">*</span>
                                </label>
                                <div class="input-group has-validation">
                                    <input type="password"
                                           name="password_confirmation"
                                           id="confirm-password-input"
                                           class="form-control"
                                           minlength="8"
                                           required
                                           autocomplete="new-password">
                                    <button type="button"
                                            class="btn btn-outline-secondary toggle-password-btn"
                                            data-target="#confirm-password-input"
                                            aria-label="Toggle confirm password visibility">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="d-flex justify-content-end">
                                <button type="submit" id="profile-password-submit-btn" class="btn btn-primary d-inline-flex align-items-center gap-1">
                                    <i class="bi bi-shield-lock"></i>
                                    <span>Update Password</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Row 3: Telegram Bot Linking & REST API Tokens -->
        <div class="row g-3 g-md-4 mt-1">
            <!-- Left: Telegram Bot Card -->
            <div class="col-12 col-lg-6">
                <div class="card border-0 shadow-sm h-100" id="profile-telegram-card">
                    <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between gap-2 flex-wrap">
                        <div>
                            <h5 class="card-title fw-bold mb-0">Telegram Bot</h5>
                            <small class="text-muted">Link your Telegram account to track expenses and check balances via chat</small>
                        </div>
                        @if ($telegram_linked)
                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                <i class="bi bi-send me-1"></i>Linked
                            </span>
                        @else
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                <i class="bi bi-send me-1"></i>Not Linked
                            </span>
                        @endif
                    </div>

                    <div class="card-body d-flex flex-column">
                        @if (session('telegram_link_code'))
                            @php
                                $linkCommand = '/link ' . session('telegram_link_code');
                                $linkExpiresAt = session('telegram_link_expires_at')
                                    ? \Illuminate\Support\Carbon::parse(session('telegram_link_expires_at'))
                                    : null;
                            @endphp
                            <div class="alert alert-info border-0 bg-info-subtle text-info-emphasis mb-3" role="alert" id="telegram-link-code-box">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                    <span class="fw-semibold small">
                                        <i class="bi bi-key me-1"></i>One-Time Telegram Link Command
                                    </span>
                                    @if ($linkExpiresAt)
                                        <span class="small">Expires at {{ $linkExpiresAt->format('H:i') }}</span>
                                    @endif
                                </div>
                                <div class="input-group input-group-sm mb-2">
                                    <input type="text"
                                           id="telegram-link-command-input"
                                           class="form-control font-monospace bg-white"
                                           value="{{ $linkCommand }}"
                                           readonly
                                           aria-label="Telegram link command">
                                    <button type="button"
                                            id="copy-telegram-link-btn"
                                            class="btn btn-outline-primary d-inline-flex align-items-center gap-1"
                                            data-copy-text="{{ $linkCommand }}">
                                        <i class="bi bi-clipboard"></i>
                                        <span>Copy</span>
                                    </button>
                                </div>
                                <div class="small mb-0">
                                    Send this exact command to the Money Tracker Telegram bot within 15 minutes.
                                </div>
                            </div>
                        @endif

                        @if ($telegram_linked)
                            <div class="bg-light rounded-3 p-3 mb-3">
                                <div class="text-muted small fw-semibold text-uppercase mb-2">Connected Telegram Account</div>
                                <div class="d-flex flex-column gap-1 small">
                                    <div>
                                        <span class="text-muted">Username:</span>
                                        <span class="fw-semibold text-dark">
                                            {{ $telegram_username ? '@' . ltrim((string) $telegram_username, '@') : 'Not set' }}
                                        </span>
                                    </div>
                                    <div>
                                        <span class="text-muted">Telegram ID:</span>
                                        <span class="fw-semibold text-dark font-monospace">{{ $user->telegram_id }}</span>
                                    </div>
                                    @if ($telegram_linked_at)
                                        <div>
                                            <span class="text-muted">Linked At:</span>
                                            <span class="fw-semibold text-dark">{{ \Illuminate\Support\Carbon::parse($telegram_linked_at)->format('d M Y, H:i') }}</span>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <p class="text-muted small mb-3">
                                Available bot commands: <code>/balance</code>, <code>/expense</code>, <code>/income</code>, <code>/summary</code>, <code>/categories</code>, <code>/help</code>.
                            </p>

                            <div class="d-flex justify-content-end gap-2 mt-auto">
                                <form method="POST" action="{{ route('profile.telegram.unlink') }}" id="telegram-unlink-form" class="mb-0">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" id="telegram-unlink-btn" class="btn btn-outline-danger d-inline-flex align-items-center gap-1">
                                        <i class="bi bi-link-45deg"></i>
                                        <span>Unlink Telegram</span>
                                    </button>
                                </form>
                            </div>
                        @else
                            <div class="bg-light rounded-3 p-3 mb-3">
                                <div class="text-muted small fw-semibold text-uppercase mb-2">How to Link</div>
                                <ol class="small text-muted mb-0 ps-3">
                                    <li class="mb-1">Click <strong>Generate Link Code</strong> below to create a one-time 8-character code.</li>
                                    <li class="mb-1">Open the Money Tracker bot in Telegram and send <code>/link &lt;CODE&gt;</code>.</li>
                                    <li>Start logging expenses and checking balances directly from Telegram.</li>
                                </ol>
                            </div>

                            <div class="d-flex justify-content-end mt-auto">
                                <form method="POST" action="{{ route('profile.telegram.link-code') }}" id="telegram-link-code-form" class="mb-0">
                                    @csrf
                                    <button type="submit" id="telegram-link-code-btn" class="btn btn-primary d-inline-flex align-items-center gap-1">
                                        <i class="bi bi-key"></i>
                                        <span>Generate Link Code</span>
                                    </button>
                                </form>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Right: REST API Tokens Card -->
            <div class="col-12 col-lg-6">
                <div class="card border-0 shadow-sm h-100" id="profile-api-tokens-card">
                    <div class="card-header bg-white border-bottom py-3">
                        <h5 class="card-title fw-bold mb-0">REST API Tokens</h5>
                        <small class="text-muted">Create personal Bearer tokens for shortcuts, scripts, and integrations</small>
                    </div>

                    <div class="card-body d-flex flex-column">
                        @if (session('plain_api_token'))
                            <div class="alert alert-success border-0 bg-success-subtle text-success-emphasis mb-3" role="alert" id="plain-api-token-alert">
                                <div class="fw-semibold small mb-2">
                                    <i class="bi bi-shield-check me-1"></i>Copy your new Bearer token now — it will only be displayed once.
                                </div>
                                <div class="input-group input-group-sm">
                                    <input type="text"
                                           id="plain-api-token-input"
                                           class="form-control font-monospace bg-white"
                                           value="{{ session('plain_api_token') }}"
                                           readonly
                                           aria-label="New API Bearer token">
                                    <button type="button"
                                            id="copy-api-token-btn"
                                            class="btn btn-outline-success d-inline-flex align-items-center gap-1"
                                            data-copy-text="{{ session('plain_api_token') }}">
                                        <i class="bi bi-clipboard"></i>
                                        <span>Copy</span>
                                    </button>
                                </div>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('profile.api-tokens.store') }}" id="api-token-create-form" class="mb-3">
                            @csrf
                            <label for="api-token-name-input" class="form-label fw-semibold small">
                                Token Name <span class="text-danger">*</span>
                            </label>
                            <div class="input-group has-validation">
                                <input type="text"
                                       name="name"
                                       id="api-token-name-input"
                                       class="form-control"
                                       maxlength="80"
                                       placeholder="e.g., iOS Shortcut, Home Server"
                                       required>
                                <button type="submit" id="api-token-create-btn" class="btn btn-primary d-inline-flex align-items-center gap-1">
                                    <i class="bi bi-plus-lg"></i>
                                    <span>Create Token</span>
                                </button>
                            </div>
                        </form>

                        @php
                            $tokens = $api_tokens ?? collect();
                        @endphp

                        @if ($tokens->isEmpty())
                            <div class="bg-light rounded-3 p-3 text-center text-muted small mt-auto" id="api-tokens-empty-state">
                                <i class="bi bi-key d-block fs-4 mb-1 opacity-50"></i>
                                No API tokens created yet.
                            </div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0" id="api-tokens-table">
                                    <thead class="table-light">
                                        <tr>
                                            <th scope="col" class="small fw-semibold">Name</th>
                                            <th scope="col" class="small fw-semibold">Created</th>
                                            <th scope="col" class="small fw-semibold">Last Used</th>
                                            <th scope="col" class="small fw-semibold text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($tokens as $token)
                                            <tr>
                                                <td class="fw-semibold text-dark small">{{ $token->name }}</td>
                                                <td class="text-muted small">{{ $token->created_at?->format('d M Y') ?? '-' }}</td>
                                                <td class="text-muted small">
                                                    {{ $token->last_used_at ? $token->last_used_at->diffForHumans() : 'Never' }}
                                                </td>
                                                <td class="text-end">
                                                    <form method="POST"
                                                          action="{{ route('profile.api-tokens.destroy', $token) }}"
                                                          class="d-inline api-token-revoke-form">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit"
                                                                class="btn btn-sm btn-outline-danger btn-revoke-token d-inline-flex align-items-center gap-1"
                                                                title="Revoke token"
                                                                aria-label="Revoke token {{ $token->name }}">
                                                            <i class="bi bi-trash"></i>
                                                            <span class="d-none d-sm-inline">Revoke</span>
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
