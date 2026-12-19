document.addEventListener('DOMContentLoaded', () => {
    const html = document.documentElement;
    const themeToggleBtns = document.querySelectorAll('[data-theme-toggle]');
    const drawer = document.getElementById('uecDrawer');
    const overlay = document.getElementById('uecDrawerOverlay');
    const openBtn = document.getElementById('uecMenuOpen');
    const closeBtn = document.getElementById('uecMenuClose');

    // --- Light / Dark Mode ---
    const savedTheme = localStorage.getItem('uec-theme') || 'light';
    html.setAttribute('data-theme', savedTheme);
    updateThemeIcons(savedTheme);

    themeToggleBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            const current = html.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
            const next = current === 'dark' ? 'light' : 'dark';
            html.setAttribute('data-theme', next);
            localStorage.setItem('uec-theme', next);
            updateThemeIcons(next);
        });
    });

    function updateThemeIcons(theme) {
        themeToggleBtns.forEach(btn => {
            btn.innerHTML = theme === 'dark' ? '☀️' : '🌙';
            btn.setAttribute('aria-label', theme === 'dark' ? 'Switch to Light Mode' : 'Switch to Dark Mode');
        });
    }

    // --- Hamburger Slide-Out Drawer ---
    function openDrawer() {
        if (!drawer || !overlay) return;
        drawer.classList.add('active');
        overlay.classList.add('active');
        document.body.style.overflow = 'hidden';
        openBtn?.setAttribute('aria-expanded', 'true');
    }

    function closeDrawer() {
        if (!drawer || !overlay) return;
        drawer.classList.remove('active');
        overlay.classList.remove('active');
        document.body.style.overflow = '';
        openBtn?.setAttribute('aria-expanded', 'false');
    }

    openBtn?.addEventListener('click', openDrawer);
    closeBtn?.addEventListener('click', closeDrawer);
    overlay?.addEventListener('click', closeDrawer);

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && drawer?.classList.contains('active')) {
            closeDrawer();
        }
    });
});