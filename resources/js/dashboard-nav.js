/*
 * Dashboard sidebar on small screens: the menu button opens it, the close button,
 * the backdrop and Escape close it. While closed it is `invisible`, so its links
 * are out of the tab order. Focus moves into the menu on open and back on close.
 */
function setupSidebar() {
    const sidebar = document.querySelector('[data-sidebar]');
    const openButton = document.querySelector('[data-sidebar-open]');
    if (!sidebar || !openButton) {
        return;
    }

    const backdrop = document.querySelector('[data-sidebar-backdrop]');
    const closeButton = sidebar.querySelector('[data-sidebar-close]');

    const open = () => {
        sidebar.setAttribute('data-open', '');
        backdrop?.removeAttribute('hidden');
        openButton.setAttribute('aria-expanded', 'true');
        (closeButton ?? sidebar.querySelector('a, button'))?.focus();
    };

    const close = () => {
        if (!sidebar.hasAttribute('data-open')) {
            return;
        }
        sidebar.removeAttribute('data-open');
        backdrop?.setAttribute('hidden', '');
        openButton.setAttribute('aria-expanded', 'false');
        openButton.focus();
    };

    openButton.addEventListener('click', open);
    closeButton?.addEventListener('click', close);
    backdrop?.addEventListener('click', close);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            close();
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', setupSidebar);
} else {
    setupSidebar();
}
