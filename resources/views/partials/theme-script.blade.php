{{--
    Dashboards only: apply the saved light/dark choice before the page paints (no flash). The choice is a
    cookie on the session domain (.lvh.me in local), so the admin and every charity dashboard share it.
    Toggled by resources/js/theme.js, which reads the cookie domain from data-theme-domain.
--}}
<script>
    (function () {
        var root = document.documentElement;
        root.setAttribute('data-theme-domain', @js((string) config('session.domain')));
        try {
            var match = document.cookie.match(/(?:^|;\s*)amanah-theme=(dark|light)/);
            var dark = match ? match[1] === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            root.setAttribute('data-theme', dark ? 'dark' : 'light');
        } catch (e) {
            root.setAttribute('data-theme', 'light');
        }
    })();
</script>
