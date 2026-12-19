<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'UEC – UiTM Event Calendar')</title>

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- UEC Custom Assets -->
    @vite(['resources/css/uec.css', 'resources/js/uec.js'])
</head>
<body>

<!-- Top Navigation -->
    <nav class="uec-navbar sticky-top py-3">
        <div class="container d-flex align-items-center justify-content-between">
            <!-- Kiri: Hamburger + Logo UEC -->
            <div class="d-flex align-items-center gap-3">
                <button type="button" id="uecMenuOpen" class="uec-icon-btn" aria-label="Open navigation menu" aria-expanded="false" aria-controls="uecDrawer">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
               <a href="{{ url('/') }}" class="d-flex align-items-center gap-2 text-decoration-none">
    <img src="{{ asset('images/uitm.logo.webp') }}" alt="UiTM Logo" class="uec-brand-logo">
    <span class="uec-logo-badge">UEC</span>
    <span class="fw-bold d-none d-sm-inline" style="color: var(--uec-text);">UiTM Event Calendar</span>
</a>
            </div>

            <!-- Kanan: Light/Dark Mode + Login -->
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="uec-icon-btn" data-theme-toggle title="Toggle Light/Dark Mode">🌙</button>
                <a href="{{ url('/login') }}" class="btn btn-uec-accent btn-sm d-none d-md-inline-flex align-items-center">Login</a>
            </div>
        </div>
    </nav>

    <!-- Drawer Overlay -->
    <div id="uecDrawerOverlay" class="uec-drawer-overlay"></div>

    <!-- Slide-out Navigation Drawer -->
    <aside id="uecDrawer" class="uec-drawer" aria-label="Main navigation">
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div class="d-flex align-items-center gap-2">
                <span class="uec-logo-badge">UEC</span>
                <span class="fw-bold" style="color: var(--uec-text);">Menu</span>
            </div>
            <button type="button" id="uecMenuClose" class="uec-icon-btn" aria-label="Close navigation menu">✕</button>
        </div>

        <nav class="flex-grow-1">
            <a href="{{ url('/') }}" class="uec-nav-link {{ request()->is('/') ? 'active' : '' }}">Home</a>
            <a href="{{ url('/events') }}" class="uec-nav-link {{ request()->is('events*') ? 'active' : '' }}">Explore Events</a>
            <a href="{{ url('/calendar') }}" class="uec-nav-link {{ request()->is('calendar*') ? 'active' : '' }}">Event Calendar</a>
            <a href="{{ url('/states') }}" class="uec-nav-link {{ request()->is('states*') ? 'active' : '' }}">Explore by State</a>
            <a href="{{ url('/about') }}" class="uec-nav-link {{ request()->is('about*') ? 'active' : '' }}">About UEC</a>
            <a href="{{ url('/login') }}" class="uec-nav-link mt-3 border" style="border-color: var(--uec-border) !important;">Login</a>
        </nav>

        <div class="pt-3 border-top" style="border-color: var(--uec-border) !important;">
            <div class="d-flex align-items-center justify-content-between">
                <small style="color: var(--uec-muted);">Appearance</small>
                <button type="button" class="uec-icon-btn" data-theme-toggle>🌙</button>
            </div>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="py-4 py-md-5">
        @yield('content')
    </main>

    <!-- Footer -->
    <footer class="uec-footer py-4 mt-5">
        <div class="container d-flex flex-column flex-md-row align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2">
                <span class="uec-logo-badge">UEC</span>
                <small style="color: var(--uec-muted);">© {{ date('Y') }} UiTM Event Calendar. All 13 State Branches.</small>
            </div>
            <div class="d-flex gap-3">
                <a href="{{ url('/events') }}" class="text-decoration-none small" style="color: var(--uec-muted);">Explore</a>
                <a href="{{ url('/states') }}" class="text-decoration-none small" style="color: var(--uec-muted);">States</a>
                <a href="{{ url('/about') }}" class="text-decoration-none small" style="color: var(--uec-muted);">About</a>
            </div>
        </div>
    </footer>

    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>