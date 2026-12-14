/**
 * "Finish setting up SalesCloser": remember the dismissal for this admin, so the notice does not
 * come back on the next screen. WordPress hides the notice itself.
 */
(function () {
    'use strict';

    document.addEventListener('click', function (event) {
        var button = event.target && event.target.closest ? event.target.closest('.notice-dismiss') : null;
        var notice = button ? button.closest('[data-scw-setup-notice]') : null;
        if (!notice || !window.ajaxurl || !window.fetch) {
            return;
        }

        var body = new window.FormData();
        body.append('action', 'salescloser_widget_dismiss_setup');
        body.append('_ajax_nonce', notice.getAttribute('data-nonce') || '');
        window.fetch(window.ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' }).catch(function () {});
    });
})();
