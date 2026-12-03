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
    </div>
@endsection
