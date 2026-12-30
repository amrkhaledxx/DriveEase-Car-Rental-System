
/* DRIVEEASE TOAST NOTIFICATIONS V1 */

document.addEventListener('DOMContentLoaded', function () {

    const successSelector = [
        '.alert-success',
        '.register-success',
        '.booking-success',
        '.message.success',
        '.alert.success',
        'div.success',
        'p.success'
    ].join(',');

    const errorSelector = [
        '.alert-error',
        '.alert-danger',
        '.register-error',
        '.booking-error',
        '.message.error',
        '.alert.error',
        'div.error',
        'p.error',
        '[role="alert"]'
    ].join(',');

    const container = document.createElement('div');

    container.className = 'de-toast-container';

    container.setAttribute(
        'aria-label',
        'Notifications'
    );

    document.body.appendChild(container);

    const shownMessages = new Set();

    function showToast(message, type) {

        const key = type + ':' + message;

        if (!message || shownMessages.has(key)) {
            return;
        }

        shownMessages.add(key);

        const toast = document.createElement('div');

        toast.className =
            'de-toast de-toast-' + type;

        const icon = document.createElement('div');

        icon.className = 'de-toast-icon';

        icon.textContent =
            type === 'success' ? '\u2713' : '!';

        icon.setAttribute('aria-hidden', 'true');

        const content = document.createElement('div');

        content.className = 'de-toast-content';

        const title = document.createElement('div');

        title.className = 'de-toast-title';

        title.textContent =
            type === 'success'
            ? 'Success'
            : 'Request Failed';

        const text = document.createElement('div');

        text.className = 'de-toast-message';

        text.textContent = message;

        const close = document.createElement('button');

        close.className = 'de-toast-close';

        close.type = 'button';

        close.textContent = '\u00D7';

        close.setAttribute(
            'aria-label',
            'Close notification'
        );

        let timer = null;

        let closing = false;

        function dismiss() {

            if (closing) {
                return;
            }

            closing = true;

            clearTimeout(timer);

            toast.classList.add(
                'de-toast-leaving'
            );

            setTimeout(function () {

                toast.remove();

            }, 300);
        }

        close.addEventListener('click', dismiss);

        content.append(title, text);

        toast.append(icon, content, close);

        container.appendChild(toast);

        if (type === 'success') {

            const progress =
                document.createElement('div');

            progress.className =
                'de-toast-progress';

            toast.appendChild(progress);

            timer = setTimeout(dismiss, 6000);

            function keepOpen() {

                clearTimeout(timer);

                progress.remove();
            }

            toast.addEventListener(
                'mouseenter',
                keepOpen
            );

            toast.addEventListener(
                'focusin',
                keepOpen
            );
        }
    }

    const messages = document.querySelectorAll(
        successSelector + ',' + errorSelector
    );

    messages.forEach(function (element) {

        if (
            element.getClientRects().length === 0
        ) {
            return;
        }

        const message =
            element.textContent.trim();

        const type =
            element.matches(successSelector)
            ? 'success'
            : 'error';

        showToast(message, type);
    });
});
