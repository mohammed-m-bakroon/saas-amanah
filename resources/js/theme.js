/*
 * Dashboards: the moon/sun button in the top bar switches light and dark mode. The choice is kept for a
 * year in the `amanah-theme` cookie on the session domain, so the admin and every charity subdomain share
 * it; partials/theme-script applies it before the next page paints.
 */
const COOKIE = 'amanah-theme';
const ONE_YEAR = 60 * 60 * 24 * 365;

function saveTheme(theme) {
    const domain = document.documentElement.getAttribute('data-theme-domain');
    const secure = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${COOKIE}=${theme}; Max-Age=${ONE_YEAR}; Path=/; SameSite=Lax${domain ? `; Domain=${domain}` : ''}${secure}`;
}

function setupThemeToggle() {
    const buttons = document.querySelectorAll('[data-theme-toggle]');
    if (buttons.length === 0) {
        return;
    }

    const root = document.documentElement;
    const sync = () => {
        const dark = root.getAttribute('data-theme') === 'dark';
        buttons.forEach((button) => button.setAttribute('aria-pressed', dark ? 'true' : 'false'));
    };

    buttons.forEach((button) =>
        button.addEventListener('click', () => {
            const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            saveTheme(next);
            sync();
        }),
    );

    sync();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', setupThemeToggle);
} else {
    setupThemeToggle();
}
