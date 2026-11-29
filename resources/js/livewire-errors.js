/*
 * Failed Livewire requests: show a short message in the page instead of
 * Livewire's default modal (which renders the whole error page in an iframe).
 *
 * - 419 (session expired): reload, which leads to the login page if needed.
 * - 5xx in local debug mode: keep Livewire's modal so the stack trace is visible.
 *
 * Messages come from <body data-error-messages> so they follow the page language.
 */

function messages() {
    try {
        return JSON.parse(document.body.dataset.errorMessages || '{}');
    } catch {
        return {};
    }
}

function showError(status) {
    const text = messages()[status] || messages().default || 'Something went wrong.';

    let box = document.getElementById('app-error');

    if (!box) {
        box = document.createElement('div');
        box.id = 'app-error';
        box.setAttribute('role', 'alert');
        box.className =
            'fixed inset-x-4 top-4 z-50 mx-auto flex max-w-lg items-start gap-3 rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800 shadow-lg';

        const message = document.createElement('p');
        message.className = 'flex-1';

        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'font-bold text-red-700 hover:text-red-900';
        close.setAttribute('aria-label', messages().close || 'Close');
        close.textContent = '×';
        close.addEventListener('click', () => box.remove());

        box.append(message, close);
        document.body.append(box);
    }

    box.querySelector('p').textContent = text;
}

document.addEventListener('livewire:init', () => {
    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            const debug = document.body.dataset.debug === '1';

            if (status >= 500 && debug) {
                return;
            }

            preventDefault();

            if (status === 419) {
                window.location.reload();
                return;
            }

            showError(status);
        });
    });
});
