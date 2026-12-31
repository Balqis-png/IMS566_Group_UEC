<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'UEC – UiTM Event Calendar')</title>
    <meta name="theme-color" content="#C4F044">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    @stack('styles')
    @vite(['resources/css/uec.css', 'resources/js/uec.js'])
</head>
<body>
    @php
        $dashboardRoute = null;
        $eventManagementRoute = null;
        $reportsRoute = null;
        $myRegistrationsRoute = null;
        $accountRole = null;
        $avatarUrl = null;
        $accountInitials = '';

        if (auth()->check()) {
            $authenticatedUser = auth()->user();

            if ($authenticatedUser->hasRole('system_admin')) {
                $dashboardRoute = route('admin.dashboard');
                $eventManagementRoute = route('admin.events.index');
                $reportsRoute = route('admin.reports.index');
                $accountRole = 'System Admin';
            } elseif ($authenticatedUser->hasRole('iprmsa_ketua_staff')) {
                $dashboardRoute = route('branch.dashboard');
                $eventManagementRoute = route('branch.events.index');
                $reportsRoute = route('branch.reports.index');
                $accountRole = 'IPRMSA Ketua Staff';
            } elseif ($authenticatedUser->hasRole('iprmsa_branch_staff')) {
                $dashboardRoute = route('branch.dashboard');
                $eventManagementRoute = route('branch.events.index');
                $reportsRoute = route('branch.reports.index');
                $accountRole = 'IPRMSA Staff';
            } elseif ($authenticatedUser->hasRole(['uitm_student', 'uitm_staff'])) {
                $dashboardRoute = route('dashboard');
                $accountRole = $authenticatedUser->hasRole('uitm_staff') ? 'UiTM Staff' : 'UiTM Student';
            } else {
                $accountRole = 'Authenticated User';
            }

            $participantDomain = \Illuminate\Support\Str::afterLast(\Illuminate\Support\Str::lower($authenticatedUser->email), '@');
            $hasManagementRole = $authenticatedUser->hasRole(['system_admin', 'iprmsa_branch_staff', 'iprmsa_ketua_staff']);
            $hasMatchingParticipantRole = ($participantDomain === 'student.uitm.edu.my' && $authenticatedUser->hasRole('uitm_student'))
                || ($participantDomain === 'staff.uitm.edu.my' && $authenticatedUser->hasRole('uitm_staff'));

            if ($authenticatedUser->is_active
                && $authenticatedUser->email_verified_at !== null
                && ! $hasManagementRole
                && $hasMatchingParticipantRole) {
                $myRegistrationsRoute = route('registrations.index');
            }

            $avatarPath = $authenticatedUser->avatar_path;
            $avatarScheme = is_string($avatarPath) ? parse_url($avatarPath, PHP_URL_SCHEME) : null;

            if (is_string($avatarPath) && filter_var($avatarPath, FILTER_VALIDATE_URL) && $avatarScheme === 'https') {
                $avatarUrl = $avatarPath;
            } elseif (filled($avatarPath)
                && ! str_contains($avatarPath, '..')
                && ! str_starts_with($avatarPath, '/')
                && is_file(public_path($avatarPath))) {
                $avatarUrl = asset($avatarPath);
            }

            $nameParts = preg_split('/\s+/', trim($authenticatedUser->name)) ?: [];
            $accountInitials = collect($nameParts)
                ->filter()
                ->take(2)
                ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
                ->implode('');
        }
    @endphp

    <nav class="uec-navbar sticky-top" aria-label="Site header">
        <div class="container-fluid uec-header-content d-flex align-items-center justify-content-between">
            <div class="uec-header-brand d-flex align-items-center">
                <a href="{{ url('/') }}" class="uec-brand-link d-flex align-items-center text-decoration-none" aria-label="UiTM Event Calendar home">
                    <img src="{{ asset('images/uitm.logo.webp') }}" alt="UiTM Logo" class="uec-brand-logo">
                    <span class="uec-logo-badge">UEC</span>
                    <span class="uec-brand-name fw-bold">UiTM Event Calendar</span>
                </a>
            </div>

            <button
                type="button"
                id="uecMenuOpen"
                class="uec-icon-btn uec-menu-open"
                aria-label="Open navigation menu"
                aria-expanded="false"
                aria-controls="uecDrawer"
            >
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                    <line x1="3" y1="6" x2="21" y2="6"></line>
                    <line x1="3" y1="12" x2="21" y2="12"></line>
                    <line x1="3" y1="18" x2="21" y2="18"></line>
                </svg>
            </button>

            <div class="uec-header-actions d-flex align-items-center">
                <button
                    type="button"
                    class="uec-icon-btn"
                    data-theme-toggle
                    aria-label="Switch to dark mode"
                    aria-pressed="false"
                    title="Toggle light and dark mode"
                >
                    <span aria-hidden="true">🌙</span>
                </button>

                @if ($headerCanReceiveApprovalNotifications)
                    <div class="uec-notification-control">
                        <button
                            type="button"
                            id="uecNotificationToggle"
                            class="uec-icon-btn uec-notification-toggle"
                            aria-label="Notifications{{ $headerUnreadApprovalCount > 0 ? ', '.$headerUnreadApprovalCount.' unread' : '' }}"
                            aria-haspopup="true"
                            aria-expanded="false"
                            aria-controls="uecNotificationMenu"
                            title="Approval notifications"
                        >
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>
                                <path d="M10 21h4"></path>
                            </svg>
                            @if ($headerUnreadApprovalCount > 0)
                                <span class="uec-notification-count" aria-hidden="true">{{ $headerUnreadApprovalCount > 99 ? '99+' : $headerUnreadApprovalCount }}</span>
                            @endif
                        </button>

                        <div id="uecNotificationMenu" class="uec-notification-menu" aria-labelledby="uecNotificationToggle" hidden>
                            <div class="uec-notification-menu-heading">
                                <strong>Approval notifications</strong>
                                <span>{{ $headerUnreadApprovalCount }} unread</span>
                            </div>
                            @forelse ($headerApprovalNotifications as $notification)
                                <article class="uec-notification-item {{ $notification->read_at ? '' : 'is-unread' }}">
                                    <div class="uec-notification-title-row">
                                        <strong>{{ $notification->event_title ?? $notification->title }}</strong>
                                        <span class="uec-notification-status">{{ $notification->read_at ? 'Read' : 'Unread' }}</span>
                                    </div>
                                    <p>{{ $notification->message }}</p>
                                    <time datetime="{{ $notification->created_at?->toIso8601String() }}">{{ $notification->created_at?->timezone('Asia/Kuala_Lumpur')->format('d M Y, g:i A') }} MYT</time>
                                    <div class="uec-notification-actions">
                                        <form method="POST" action="{{ route('branch.notifications.open', $notification) }}">
                                            @csrf
                                            <button type="submit" class="uec-notification-action is-primary">Open Approval</button>
                                        </form>
                                        @unless ($notification->read_at)
                                            <form method="POST" action="{{ route('branch.notifications.read', $notification) }}">
                                                @csrf
                                                <button type="submit" class="uec-notification-action">Mark as Read</button>
                                            </form>
                                        @endunless
                                    </div>
                                </article>
                            @empty
                                <p class="uec-notification-empty">No approval notifications yet.</p>
                            @endforelse
                        </div>
                    </div>
                @endif

                @guest
                    <a href="{{ route('login') }}" class="btn btn-uec-accent uec-login-link" data-login-modal-trigger>Login</a>
                @else
                    <div class="uec-account-control">
                        <button
                            type="button"
                            id="uecAccountToggle"
                            class="uec-account-toggle"
                            aria-expanded="false"
                            aria-controls="uecAccountMenu"
                            aria-label="Account menu for {{ $authenticatedUser->name }}"
                        >
                            <span class="uec-account-avatar" aria-hidden="true">
                                @if ($avatarUrl)
                                    <img src="{{ $avatarUrl }}" alt="" data-avatar-image>
                                @endif
                                <span class="uec-account-avatar-fallback" @if ($avatarUrl) hidden @endif>
                                    @if ($accountInitials !== '')
                                        {{ $accountInitials }}
                                    @else
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                            <circle cx="12" cy="8" r="3.5"></circle>
                                            <path d="M5 20c.8-3.5 3.1-5.2 7-5.2s6.2 1.7 7 5.2"></path>
                                        </svg>
                                    @endif
                                </span>
                            </span>
                            <svg class="uec-account-chevron" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="m3 6 5 5 5-5"></path>
                            </svg>
                        </button>

                        <div id="uecAccountMenu" class="uec-account-menu" aria-labelledby="uecAccountToggle" hidden>
                            <div class="uec-account-summary">
                                <strong>{{ $authenticatedUser->name }}</strong>
                                <span>{{ $accountRole }}</span>
                            </div>
                            <a href="{{ url('/') }}" class="uec-account-menu-link">Home</a>
                            @if ($dashboardRoute)
                                <a href="{{ $dashboardRoute }}" class="uec-account-menu-link">Dashboard</a>
                            @endif
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="uec-account-menu-link uec-account-signout">Sign Out</button>
                            </form>
                        </div>
                    </div>
                @endguest
            </div>
        </div>
    </nav>

    @if ($headerApprovalToast)
        <div id="uecApprovalToast" class="uec-approval-toast" role="status" aria-live="polite" data-approval-toast>
            <div>
                <strong>New event approval request{{ $headerApprovalToastCount === 1 ? '' : 's' }}</strong>
                <p>{{ $headerApprovalToastCount }} unread request{{ $headerApprovalToastCount === 1 ? '' : 's' }}. {{ $headerApprovalToast->event_title ?? $headerApprovalToast->title }}</p>
            </div>
            <button type="button" class="uec-toast-dismiss" data-approval-toast-dismiss aria-label="Dismiss notification">×</button>
        </div>
    @endif

    <div id="uecDrawerOverlay" class="uec-drawer-overlay" aria-hidden="true"></div>

    <aside
        id="uecDrawer"
        class="uec-drawer"
        role="dialog"
        aria-modal="true"
        aria-label="Main navigation"
        aria-hidden="true"
        tabindex="-1"
        inert
    >
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div class="d-flex align-items-center gap-2">
                <span class="uec-logo-badge">UEC</span>
                <span class="fw-bold">Menu</span>
            </div>
            <button type="button" id="uecMenuClose" class="uec-icon-btn" aria-label="Close navigation menu">✕</button>
        </div>

        <nav class="flex-grow-1" aria-label="Main links">
            <a href="{{ url('/') }}" class="uec-nav-link {{ request()->is('/') ? 'active' : '' }}" @if (request()->is('/')) aria-current="page" @endif>Home</a>
            <a href="{{ url('/events') }}" class="uec-nav-link {{ request()->is('events*') ? 'active' : '' }}" @if (request()->is('events*')) aria-current="page" @endif>Explore Events</a>
            <a href="{{ route('calendar.index') }}" class="uec-nav-link {{ request()->routeIs('calendar.*') ? 'active' : '' }}" @if (request()->routeIs('calendar.*')) aria-current="page" @endif>Calendar</a>

            @auth
                @if ($dashboardRoute)
                    <a href="{{ $dashboardRoute }}" class="uec-nav-link" aria-label="Open your authorized dashboard">Dashboard</a>
                @endif
                @if ($myRegistrationsRoute)
                    <a href="{{ $myRegistrationsRoute }}" class="uec-nav-link {{ request()->routeIs('registrations.*') ? 'active' : '' }}" @if (request()->routeIs('registrations.*')) aria-current="page" @endif>My Registrations</a>
                @endif
                @if ($eventManagementRoute)
                    <a href="{{ $eventManagementRoute }}" class="uec-nav-link {{ request()->routeIs('branch.events.index', 'admin.events.index') ? 'active' : '' }}" @if (request()->routeIs('branch.events.index', 'admin.events.index')) aria-current="page" @endif>Event Management</a>
                @endif
                @if ($reportsRoute)
                    <a href="{{ $reportsRoute }}" class="uec-nav-link {{ request()->routeIs('branch.reports.*', 'admin.reports.*') ? 'active' : '' }}" @if (request()->routeIs('branch.reports.*', 'admin.reports.*')) aria-current="page" @endif>Reports &amp; Analytics</a>
                @endif
            @endauth
        </nav>

        <div class="pt-3 border-top uec-drawer-footer">
            <button type="button" class="uec-nav-link uec-install-button" data-pwa-install hidden>
                Install UEC
            </button>

            @guest
                <a href="{{ route('login') }}" class="btn btn-uec-accent w-100" data-login-modal-trigger>Login</a>
            @else
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary w-100">Sign out</button>
                </form>
            @endguest

            <div class="d-flex align-items-center justify-content-between mt-3">
                <small class="uec-muted">Appearance</small>
                <button
                    type="button"
                    class="uec-icon-btn"
                    data-theme-toggle
                    aria-label="Switch to dark mode"
                    aria-pressed="false"
                    title="Toggle light and dark mode"
                >
                    <span aria-hidden="true">🌙</span>
                </button>
            </div>
        </div>
    </aside>

    <dialog id="uecPwaInstallHelp" class="uec-calendar-dialog" aria-labelledby="uecPwaInstallTitle">
        <div class="uec-calendar-dialog-header">
            <h2 id="uecPwaInstallTitle">Install UEC</h2>
            <button type="button" class="uec-icon-btn" data-pwa-install-close aria-label="Close install instructions">✕</button>
        </div>
        <p class="uec-calendar-dialog-note" data-pwa-install-guidance></p>
    </dialog>

    @guest
        @unless (request()->routeIs('login'))
            @include('auth.partials.login-modal')
        @endunless
    @endguest

    <main class="py-4 py-md-5">
        @yield('content')
    </main>

    <footer class="uec-footer py-4 mt-5">
        <div class="container d-flex flex-column flex-md-row align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2">
                <span class="uec-logo-badge">UEC</span>
                <small class="uec-muted">© {{ date('Y') }} UiTM Event Calendar. All 13 State Branches.</small>
            </div>
            <div class="d-flex gap-3">
                <a href="{{ url('/') }}" class="text-decoration-none small uec-muted">Home</a>
                <a href="{{ url('/events') }}" class="text-decoration-none small uec-muted">Explore Events</a>
                <a href="{{ route('calendar.index') }}" class="text-decoration-none small uec-muted">Calendar</a>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @stack('scripts')
</body>
</html>
