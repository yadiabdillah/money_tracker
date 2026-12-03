@extends('layouts.app')

@section('title', 'Family & Members')
@section('page-title', 'Family & Members')

@php
    $activeUser = $user ?? auth()->user();
    $isAdmin = $activeUser && $activeUser->isAdmin();
    $totalMembers = (int) ($summary['total_members'] ?? $members->count());
    $activeMembers = (int) ($summary['active_members'] ?? 0);
    $telegramLinkedCount = (int) ($summary['telegram_linked_count'] ?? 0);
    $activeAdminsCount = (int) ($summary['active_admins_count'] ?? 0);
@endphp

@section('topbar-actions')
    @if ($isAdmin)
        <button type="button"
                id="edit-family-btn"
                class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                data-bs-toggle="modal"
                data-bs-target="#editFamilyModal">
            <i class="bi bi-pencil-square"></i>
            <span class="d-none d-sm-inline">Edit Family Name</span>
        </button>
    @endif
@endsection

@section('content')
    <div class="container-fluid px-0">
        <!-- Row 1: KPI Summary Strip -->
        <div class="row g-3 g-md-4 mb-4">
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-total-members">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Total Members</div>
                            <div class="h4 fw-bold text-dark mb-0">{{ $totalMembers }}</div>
                        </div>
                        <div class="kpi-icon bg-primary bg-opacity-10 text-primary flex-shrink-0">
                            <i class="bi bi-people fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-active-members">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Active Members</div>
                            <div class="h4 fw-bold text-success mb-0">{{ $activeMembers }}</div>
                        </div>
                        <div class="kpi-icon bg-success bg-opacity-10 text-success flex-shrink-0">
                            <i class="bi bi-check-circle fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-telegram-linked">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Telegram Linked</div>
                            <div class="h4 fw-bold text-info mb-0">{{ $telegramLinkedCount }}</div>
                        </div>
                        <div class="kpi-icon bg-info bg-opacity-10 text-info flex-shrink-0">
                            <i class="bi bi-send fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-your-role">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Your Role</div>
                            <div class="h4 fw-bold text-dark mb-1">{{ ucfirst($activeUser->role ?? 'member') }}</div>
                            <div class="text-muted small">
                                {{ $activeAdminsCount }} active {{ \Illuminate\Support\Str::plural('admin', $activeAdminsCount) }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-warning bg-opacity-10 text-warning flex-shrink-0">
                            <i class="bi bi-shield-check fs-4"></i>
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
                        <div class="fw-semibold mb-1">Unable to update family settings:</div>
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

        <!-- Row 2: Family Settings & Invite Code Card -->
        <div class="card border-0 shadow-sm mb-4" id="family-settings-card">
            <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between gap-2 flex-wrap">
                <div>
                    <h5 class="card-title fw-bold mb-0">Family Workspace &amp; Invite Code</h5>
                    <small class="text-muted">Manage household identity and member onboarding access</small>
                </div>
                @if ($isAdmin)
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <button type="button"
                                class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                                data-bs-toggle="modal"
                                data-bs-target="#editFamilyModal">
                            <i class="bi bi-pencil"></i>
                            <span>Edit Name</span>
                        </button>
                        <button type="button"
                                id="regenerate-invite-btn"
                                class="btn btn-sm btn-outline-warning d-inline-flex align-items-center gap-1"
                                data-bs-toggle="modal"
                                data-bs-target="#regenerateInviteModal">
                            <i class="bi bi-arrow-repeat"></i>
                            <span>Regenerate Code</span>
                        </button>
                    </div>
                @endif
            </div>
            <div class="card-body">
                <div class="row g-3 g-md-4 align-items-center">
                    <div class="col-12 col-md-6">
                        <div class="d-flex align-items-center gap-3">
                            <span class="kpi-icon bg-success bg-opacity-10 text-success flex-shrink-0">
                                <i class="bi bi-house-door fs-4"></i>
                            </span>
                            <div class="min-w-0">
                                <div class="text-muted small fw-semibold text-uppercase mb-1">Family Name</div>
                                <h4 class="fw-bold text-dark mb-1 text-truncate">{{ $family->name ?? 'Default Household' }}</h4>
                                <div class="small text-muted">
                                    Created {{ $family?->created_at?->format('d M Y') ?? '-' }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-md-6">
                        <div class="bg-light rounded-3 p-3">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                <span class="text-muted small fw-semibold text-uppercase">Family Invite Code</span>
                                <button type="button"
                                        id="copy-invite-btn"
                                        class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                                        data-invite-code="{{ $family->invite_code ?? '' }}"
                                        @disabled(empty($family?->invite_code))>
                                    <i class="bi bi-clipboard"></i>
                                    <span>Copy</span>
                                </button>
                            </div>
                            <div class="h4 fw-bold font-monospace text-primary mb-1" id="family-invite-code">
                                {{ $family->invite_code ?? 'N/A' }}
                            </div>
                            <small class="text-muted d-block">
                                Share this code so family members can join via registration or Telegram Bot.
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Row 3: Members Table Card -->
        <div class="card border-0 shadow-sm" id="family-members-card">
            <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between gap-2">
                <div>
                    <h5 class="card-title fw-bold mb-0">Members Directory</h5>
                    <small class="text-muted">All users belonging to this family workspace</small>
                </div>
                <span class="badge bg-light text-secondary border">
                    {{ $members->count() }} {{ \Illuminate\Support\Str::plural('member', $members->count()) }}
                </span>
            </div>

            <div class="card-body p-0">
                @if ($members->isEmpty())
                    <div class="text-center py-5 px-3 text-muted">
                        <i class="bi bi-people fs-1 d-block mb-2 opacity-50"></i>
                        <p class="fw-semibold mb-1">No family members found</p>
                        <small>Share your family invite code to onboard members.</small>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="family-members-table">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col" class="ps-3">Member</th>
                                    <th scope="col">Email</th>
                                    <th scope="col">Role</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Telegram</th>
                                    <th scope="col">Joined</th>
                                    <th scope="col" class="text-end {{ $isAdmin ? '' : 'pe-3' }}">Transactions</th>
                                    @if ($isAdmin)
                                        <th scope="col" class="text-end pe-3">Actions</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($members as $member)
                                    @php
                                        $isSelf = (int) $member->id === (int) $activeUser->id;
                                        $isMemberAdmin = $member->role === 'admin';
                                        $txCount = (int) ($member->transactions_count ?? 0);
                                    @endphp
                                    <tr data-member-id="{{ $member->id }}">
                                        <td class="ps-3">
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="fw-semibold text-dark">{{ $member->name }}</span>
                                                @if ($isSelf)
                                                    <span class="badge bg-light text-secondary border ms-1">You</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="text-muted small">{{ $member->email }}</td>
                                        <td class="text-nowrap">
                                            @if ($isMemberAdmin)
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Admin</span>
                                            @else
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Member</span>
                                            @endif
                                        </td>
                                        <td class="text-nowrap">
                                            @if ($member->is_active)
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">Active</span>
                                            @else
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Inactive</span>
                                            @endif
                                        </td>
                                        <td class="text-nowrap">
                                            @if ($member->telegram_id)
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">Linked</span>
                                            @else
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Not Linked</span>
                                            @endif
                                        </td>
                                        <td class="text-muted small text-nowrap">
                                            {{ $member->created_at?->format('d M Y') ?? '-' }}
                                        </td>
                                        <td class="text-end fw-semibold text-nowrap {{ $isAdmin ? '' : 'pe-3' }}">
                                            {{ $txCount }}
                                        </td>
                                        @if ($isAdmin)
                                            <td class="text-end pe-3 text-nowrap">
                                                @if ($isSelf)
                                                    <span class="text-muted small fst-italic">Current User</span>
                                                @else
                                                    <div class="d-inline-flex align-items-center gap-1">
                                                        <form method="POST"
                                                              action="{{ route('family.members.role', $member) }}"
                                                              class="d-inline role-toggle-form">
                                                            @csrf
                                                            @method('PATCH')
                                                            <input type="hidden" name="role" value="{{ $isMemberAdmin ? 'member' : 'admin' }}">
                                                            <button type="submit"
                                                                    class="btn btn-sm {{ $isMemberAdmin ? 'btn-outline-secondary' : 'btn-outline-primary' }}">
                                                                {{ $isMemberAdmin ? 'Make Member' : 'Make Admin' }}
                                                            </button>
                                                        </form>

                                                        <form method="POST"
                                                              action="{{ route('family.members.toggle', $member) }}"
                                                              class="d-inline member-toggle-form">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button type="submit"
                                                                    class="btn btn-sm {{ $member->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                                                                {{ $member->is_active ? 'Deactivate' : 'Activate' }}
                                                            </button>
                                                        </form>
                                                    </div>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    @if ($isAdmin)
        <!-- Edit Family Name Modal -->
        <div class="modal fade" id="editFamilyModal" tabindex="-1" aria-labelledby="editFamilyModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <form method="POST" action="{{ route('family.update') }}" id="edit-family-form">
                        @csrf
                        @method('PUT')

                        <div class="modal-header border-bottom">
                            <h5 class="modal-title fw-bold" id="editFamilyModalLabel">Edit Family Name</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body">
                            <div class="mb-0">
                                <label for="family-name-input" class="form-label fw-semibold small">
                                    Family Name <span class="text-danger">*</span>
                                </label>
                                <input type="text"
                                       name="name"
                                       id="family-name-input"
                                       class="form-control @error('name') is-invalid @enderror"
                                       value="{{ old('name', $family->name ?? '') }}"
                                       data-default-name="{{ $family->name ?? '' }}"
                                       maxlength="100"
                                       required>
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" id="edit-family-submit-btn" class="btn btn-primary">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Regenerate Invite Code Modal -->
        <div class="modal fade" id="regenerateInviteModal" tabindex="-1" aria-labelledby="regenerateInviteModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-sm">
                <div class="modal-content border-0 shadow">
                    <form method="POST" action="{{ route('family.regenerate-invite') }}" id="regenerate-invite-form">
                        @csrf

                        <div class="modal-header border-bottom">
                            <h5 class="modal-title fw-bold text-warning-emphasis" id="regenerateInviteModalLabel">Regenerate Invite Code</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body">
                            <div class="alert alert-warning small mb-0" role="alert">
                                <i class="bi bi-exclamation-triangle me-1"></i>
                                Generating a new invite code will cause the old invite code to stop working immediately.
                            </div>
                        </div>

                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" id="regenerate-invite-submit-btn" class="btn btn-sm btn-warning">Regenerate Code</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
@endsection
