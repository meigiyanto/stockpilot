// Responsive workspace sidebar: drawer on mobile, static from md up.
const sidebar = document.querySelector('[data-sidebar]');
const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
const sidebarClose = document.querySelector('[data-sidebar-close]');
const sidebarOverlay = document.querySelector('[data-sidebar-overlay]');
const desktopQuery = window.matchMedia('(min-width: 768px)');

if (sidebar && sidebarToggle && sidebarOverlay) {
    let sidebarOpen = false;

    const setSidebar = (open, { focusToggle = false } = {}) => {
        sidebarOpen = open && !desktopQuery.matches;
        sidebar.classList.toggle('-translate-x-full', !sidebarOpen);
        sidebar.dataset.open = String(sidebarOpen);
        sidebarOverlay.classList.toggle('opacity-0', !sidebarOpen);
        sidebarOverlay.classList.toggle('pointer-events-none', !sidebarOpen);
        sidebarToggle.setAttribute('aria-expanded', String(sidebarOpen));
        document.body.classList.toggle('overflow-hidden', sidebarOpen);

        if (sidebarOpen) {
            sidebarClose?.focus();
        } else if (focusToggle) {
            sidebarToggle.focus();
        }
    };

    sidebarToggle.addEventListener('click', () => setSidebar(true));
    sidebarClose?.addEventListener('click', () =>
        setSidebar(false, { focusToggle: true }),
    );
    sidebarOverlay.addEventListener('click', () =>
        setSidebar(false, { focusToggle: true }),
    );
    sidebar
        .querySelectorAll('a')
        .forEach((link) =>
            link.addEventListener('click', () => setSidebar(false)),
        );
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && sidebarOpen) {
            setSidebar(false, { focusToggle: true });
        }
    });
    desktopQuery.addEventListener('change', () => setSidebar(false));
}

// Collapsible desktop sidebar: icon rail from md up, choice persisted in
// localStorage (shared by the workspace and platform sidebars) and applied
// before first paint by the inline script in the layout head.
const sidebarCollapse = document.querySelector('[data-sidebar-collapse]');

if (sidebarCollapse) {
    const storageKey = 'stockpilot.sidebar.collapsed';

    const syncCollapseButton = () => {
        const collapsed =
            document.documentElement.classList.contains('sidebar-collapsed');
        sidebarCollapse.setAttribute('aria-expanded', String(!collapsed));
        sidebarCollapse.setAttribute(
            'aria-label',
            collapsed ? 'Expand sidebar' : 'Collapse sidebar',
        );
    };

    syncCollapseButton();
    sidebarCollapse.addEventListener('click', () => {
        const collapsed =
            document.documentElement.classList.toggle('sidebar-collapsed');
        try {
            localStorage.setItem(storageKey, collapsed ? '1' : '0');
        } catch (e) {}
        syncCollapseButton();
    });
}
