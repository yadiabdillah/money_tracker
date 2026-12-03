<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'><rect width='16' height='16' rx='3' fill='%232563eb'/><text x='8' y='12' font-size='10' text-anchor='middle' fill='white' font-family='sans-serif' font-weight='bold'>M</text></svg>">
    <title>@yield('title', 'Dashboard') - {{ config('app.name', 'Money Tracker') }}</title>

    <!-- Vite Assets -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body>
    @php
        $activeUser = $user ?? auth()->user();
        $familyName = $activeUser?->family?->name ?? 'Household';
        $userRole = $activeUser?->role ?? 'member';
    @endphp

    <div class="app-wrapper d-flex min-vh-100">
        <!-- Left Sidebar -->
        <aside id="sidebar" class="app-sidebar d-flex flex-column flex-shrink-0" aria-label="Main Navigation">
            <!-- Brand Header -->
            <div class="sidebar-brand d-flex align-items-center px-3">
                <a href="{{ route('dashboard') }}" class="d-flex align-items-center gap-2 text-decoration-none text-white fw-bold fs-5 text-truncate">
                    <span class="sidebar-brand-icon d-inline-flex align-items-center justify-content-center rounded-2 bg-primary bg-opacity-25 text-primary">
                        <i class="bi bi-wallet2"></i>
                    </span>
                    <span class="sidebar-brand-text text-truncate">{{ config('app.name', 'Money Tracker') }}</span>
                </a>
            </div>

            <!-- Navigation Sections -->
            <nav class="sidebar-nav flex-grow-1 overflow-y-auto py-3 px-2">
                <div class="sidebar-section-label text-uppercase small fw-semibold px-3 mb-2">Main</div>
                <ul class="nav nav-pills flex-column gap-1 mb-3">
                    <li class="nav-item">
                        <a href="{{ route('dashboard') }}"
                           class="nav-link d-flex align-items-center gap-2 {{ request()->routeIs('dashboard') ? 'active' : '' }}"
                           title="Dashboard">
                            <i class="bi bi-speedometer2"></i>
                            <span class="sidebar-nav-text">Dashboard</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('transactions.index') }}"
                           class="nav-link d-flex align-items-center gap-2 {{ request()->routeIs('transactions.*') ? 'active' : '' }}"
                           title="Transactions">
                            <i class="bi bi-arrow-left-right"></i>
                            <span class="sidebar-nav-text">Transactions</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('accounts.index') }}"
                           class="nav-link d-flex align-items-center gap-2 {{ request()->routeIs('accounts.*') ? 'active' : '' }}"
                           title="Accounts">
                            <i class="bi bi-bank"></i>
                            <span class="sidebar-nav-text">Accounts</span>
                        </a>
                    </li>
                </ul>

                <div class="sidebar-section-label text-uppercase small fw-semibold px-3 mb-2">Analytics</div>
                <ul class="nav nav-pills flex-column gap-1 mb-3">
                    <li class="nav-item">
                        <a href="{{ route('reports.index') }}"
                           class="nav-link d-flex align-items-center gap-2 {{ request()->routeIs('reports.*') ? 'active' : '' }}"
                           title="Reports">
                            <i class="bi bi-bar-chart-line"></i>
                            <span class="sidebar-nav-text">Reports</span>
                        </a>
                    </li>
                </ul>

                <div class="sidebar-section-label text-uppercase small fw-semibold px-3 mb-2">Workspace</div>
                <ul class="nav nav-pills flex-column gap-1">
                    <li class="nav-item">
                        <a href="{{ route('categories.index') }}"
                           class="nav-link d-flex align-items-center gap-2 {{ request()->routeIs('categories.*') ? 'active' : '' }}"
                           title="Categories">
                            <i class="bi bi-tags"></i>
                            <span class="sidebar-nav-text">Categories</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('family.index') }}"
                           class="nav-link d-flex align-items-center gap-2 {{ request()->routeIs('family.*') ? 'active' : '' }}"
                           title="Family & Members">
                            <i class="bi bi-people"></i>
                            <span class="sidebar-nav-text">Family &amp; Members</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('profile.edit') }}"
                           class="nav-link d-flex align-items-center gap-2 {{ request()->routeIs('profile.*') ? 'active' : '' }}"
                           title="My Profile">
                            <i class="bi bi-person-circle"></i>
                            <span class="sidebar-nav-text">My Profile</span>
                        </a>
                    </li>
                </ul>
            </nav>

            <!-- Sidebar Footer -->
            <div class="sidebar-footer p-3 border-top border-secondary border-opacity-25">
                <div class="d-flex align-items-center gap-2 text-light">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success bg-opacity-25 text-success flex-shrink-0" style="width: 34px; height: 34px;">
                        <i class="bi bi-house-door"></i>
                    </span>
                    <div class="sidebar-nav-text overflow-hidden">
                        <div class="small fw-semibold text-truncate">{{ $familyName }}</div>
                        <div class="text-white-50" style="font-size: 0.72rem;">Family Workspace</div>
                    </div>
                </div>
            </div>
        </aside>

        <!-- Mobile Backdrop -->
        <div id="sidebar-backdrop" class="app-sidebar-backdrop" aria-hidden="true"></div>

        <!-- Main Area -->
        <div class="app-main d-flex flex-column flex-grow-1 min-w-0">
            <!-- Topbar -->
            <header id="topbar" class="app-topbar bg-white border-bottom px-3 px-md-4 d-flex align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2 gap-md-3 min-w-0">
                    <button type="button"
                            id="sidebar-toggle-btn"
                            class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center"
                            aria-label="Toggle Sidebar">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                    <div class="min-w-0">
                        <h1 class="h5 fw-bold text-dark mb-0 text-truncate">@yield('page-title', 'Dashboard')</h1>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2 gap-md-3 flex-shrink-0">
                    @yield('topbar-actions')

                    @if ($activeUser)
                        <a href="{{ route('profile.edit') }}"
                           id="topbar-profile-link"
                           class="d-none d-md-flex align-items-center gap-2 border-start ps-3 text-decoration-none"
                           title="My Profile">
                            <div class="text-end lh-sm">
                                <div class="small fw-semibold text-dark">{{ $activeUser->name }}</div>
                                <div class="d-flex align-items-center justify-content-end gap-1 mt-1">
                                    <span class="badge bg-light text-secondary border">{{ $familyName }}</span>
                                    <span class="badge {{ $userRole === 'admin' ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle' }}">
                                        {{ ucfirst($userRole) }}
                                    </span>
                                </div>
                            </div>
                        </a>
                    @endif

                    <form method="POST" action="{{ route('logout') }}" id="logout-form" class="mb-0">
                        @csrf
                        <button type="submit" id="logout-btn" class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1">
                            <i class="bi bi-box-arrow-right"></i>
                            <span class="d-none d-sm-inline">Logout</span>
                        </button>
                    </form>
                </div>
            </header>

            <!-- Page Content -->
            <main class="app-content flex-grow-1 p-3 p-md-4">
                <!-- Global Alert Notifications -->
                @if (session('status'))
                    <div class="alert alert-info alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
                        <i class="bi bi-info-circle me-2"></i> {{ session('status') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
                        <i class="bi bi-check-circle me-2"></i> {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                @if (session('error'))
                    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
                        <i class="bi bi-exclamation-triangle me-2"></i> {{ session('error') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    @stack('scripts')
</body>
</html>
