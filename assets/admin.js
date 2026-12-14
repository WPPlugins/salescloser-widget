/**
 * SalesCloser plugin page. Progressive enhancement over plain forms:
 * - shows only the options of the chosen embed style and keeps the preview in step;
 * - saves through admin-ajax with inline "Saving", "Saved" and error states;
 * - marks unsaved changes, copies the shortcode, and asks before "Disconnect store";
 * - loads the credits and the agent activity after the first paint, with a retry.
 * Without this script the forms post as usual and the page reloads with the message.
 */
(function () {
    'use strict';

    // The dashboard can take up to 15 s per call. After this, the page shows "Try again".
    var OVERVIEW_TIMEOUT_MS = 12000;

    function checkedValue(root, name) {
        var input = root.querySelector('input[name="' + name + '"]:checked');
        return input ? input.value : '';
    }

    function syncStyle(form) {
        var mode = checkedValue(form, 'salescloser_mode') || 'floating';
        var groups = form.querySelectorAll('[data-sc-mode-option]');
        for (var i = 0; i < groups.length; i++) {
            groups[i].hidden = groups[i].getAttribute('data-sc-mode-option') !== mode;
        }

        var preview = form.querySelector('[data-scw-preview]');
        if (!preview) {
            return;
        }
        var open = form.querySelector('input[name="salescloser_open_by_default"]');
        preview.setAttribute('data-mode', mode);
        preview.setAttribute('data-position', checkedValue(form, 'salescloser_position_' + mode));
        preview.setAttribute('data-open', open && open.checked ? 'true' : 'false');
    }

    function syncAgent(form) {
        var agent = form.querySelector('input[name="salescloser_agent"]:checked');
        var name = agent ? agent.getAttribute('data-name') || '' : '';
        var names = form.querySelectorAll('[data-scw-preview-name]');
        var initials = form.querySelectorAll('[data-scw-preview-initial]');
        for (var i = 0; i < names.length; i++) {
            names[i].textContent = name;
        }
        for (var j = 0; j < initials.length; j++) {
            initials[j].textContent = name.charAt(0).toUpperCase();
        }
        var preview = form.querySelector('[data-scw-preview]');
        if (preview && agent) {
            preview.setAttribute('data-pill', agent.getAttribute('data-pill') === 'false' ? 'false' : 'true');
        }
    }

    function setSaveState(form, state, text) {
        var status = form.querySelector('[data-scw-save-status]');
        if (status) {
            status.setAttribute('data-state', state);
            status.textContent = text;
        }
    }

    function updateSiteStatus(status) {
        var strip = document.querySelector('[data-scw-status]');
        if (!strip || !status || !status.state) {
            return;
        }
        strip.setAttribute('data-state', status.state);
        strip.querySelector('[data-scw-status-label]').textContent = status.label;
        strip.querySelector('[data-scw-status-detail]').textContent = status.detail;
    }

    function save(form, event) {
        var url = form.getAttribute('data-ajax-url');
        if (!url || !window.fetch || !window.FormData) {
            return;
        }
        event.preventDefault();

        var button = form.querySelector('[data-scw-save]');
        var labels = form.getAttribute('data-labels') ? JSON.parse(form.getAttribute('data-labels')) : {};
        button.setAttribute('aria-busy', 'true');
        button.disabled = true;
        setSaveState(form, 'saving', labels.saving || 'Saving...');

        window.fetch(url, { method: 'POST', body: new window.FormData(form), credentials: 'same-origin' })
            .then(function (response) {
                return response.json().catch(function () {
                    return { success: false, data: {} };
                });
            })
            .then(function (body) {
                var data = body && body.data ? body.data : {};
                if (body && body.success) {
                    setSaveState(form, 'success', data.message || '');
                    updateSiteStatus(data.status);
                    updateAgentTags(form, data.status);
                    form.removeAttribute('data-dirty');
                    return;
                }
                setSaveState(form, 'error', data.message || labels.failed || 'The changes were not saved. Try again.');
            })
            .catch(function () {
                setSaveState(form, 'error', labels.offline || 'The changes were not saved. Check your connection and try again.');
            })
            .then(function () {
                button.removeAttribute('aria-busy');
                button.disabled = false;
            });
    }

    function bootForm(form) {
        var labels = form.getAttribute('data-labels') ? JSON.parse(form.getAttribute('data-labels')) : {};

        form.addEventListener('change', function (event) {
            var name = event.target && event.target.name ? event.target.name : '';
            if (name === 'salescloser_agent') {
                syncAgent(form);
            }
            syncStyle(form);
            form.setAttribute('data-dirty', 'true');
            setSaveState(form, 'dirty', labels.dirty || 'You have unsaved changes.');
        });
        form.addEventListener('input', function (event) {
            if (event.target && event.target.classList.contains('scw-input')) {
                form.setAttribute('data-dirty', 'true');
                setSaveState(form, 'dirty', labels.dirty || 'You have unsaved changes.');
            }
        });
        form.addEventListener('submit', function (event) {
            save(form, event);
        });
        window.addEventListener('beforeunload', function (event) {
            if (form.hasAttribute('data-dirty')) {
                event.preventDefault();
                event.returnValue = '';
            }
        });

        syncStyle(form);
    }

    // After a save, only the chosen agent carries the site state tag.
    function updateAgentTags(form, status) {
        var tagLabels = form.getAttribute('data-tag-labels') ? JSON.parse(form.getAttribute('data-tag-labels')) : {};
        var cards = form.querySelectorAll('.scw-agent');
        for (var i = 0; i < cards.length; i++) {
            var input = cards[i].querySelector('.scw-agent-input');
            var tag = cards[i].querySelector('[data-scw-agent-tag]');
            if (!tag) {
                continue;
            }
            var state = input && input.checked && status ? status.state : '';
            tag.setAttribute('data-state', state);
            tag.hidden = !tagLabels[state];
            tag.querySelector('[data-scw-agent-tag-label]').textContent = tagLabels[state] || '';
        }
    }

    // The fragments are HTML that the plugin escaped on the server (SalesCloser_Widget_Overview_View).
    function fillOverview(strip, data) {
        var credits = strip.querySelector('[data-scw-credits]');
        if (credits && data.credits) {
            credits.innerHTML = data.credits;
        }

        var agents = data.agents || {};
        var slots = document.querySelectorAll('[data-scw-agent-stats]');
        for (var i = 0; i < slots.length; i++) {
            var uuid = slots[i].getAttribute('data-scw-agent-stats');
            if (Object.prototype.hasOwnProperty.call(agents, uuid)) {
                slots[i].innerHTML = agents[uuid];
                continue;
            }
            var note = document.createElement('p');
            note.className = 'scw-stats-empty';
            note.textContent = strip.getAttribute('data-unavailable') || '';
            slots[i].replaceChildren(note);
        }
    }

    function showUnavailable(strip) {
        var unavailable = strip.querySelector('[data-scw-credits-unavailable]');
        strip.setAttribute('data-state', 'unavailable');
        fillOverview(strip, { credits: unavailable ? unavailable.innerHTML : '', agents: {} });
    }

    function loadOverview(strip) {
        var url = strip.getAttribute('data-ajax-url');
        if (!url || !window.fetch || !window.URLSearchParams) {
            showUnavailable(strip);
            return;
        }

        strip.setAttribute('data-state', 'loading');
        var query = new window.URLSearchParams({ action: strip.getAttribute('data-action'), _ajax_nonce: strip.getAttribute('data-nonce') });
        var options = { credentials: 'same-origin', headers: { Accept: 'application/json' } };
        if (window.AbortController) {
            var controller = new window.AbortController();
            options.signal = controller.signal;
            window.setTimeout(function () {
                controller.abort();
            }, OVERVIEW_TIMEOUT_MS);
        }
        window.fetch(url + '?' + query.toString(), options)
            .then(function (response) {
                return response.json().catch(function () {
                    return { success: false, data: {} };
                });
            })
            .catch(function () {
                return { success: false, data: {} };
            })
            .then(function (body) {
                if (body && body.success && body.data) {
                    strip.setAttribute('data-state', 'ready');
                    fillOverview(strip, body.data);
                    return;
                }
                showUnavailable(strip);
            });
    }

    function bootOverview(strip) {
        strip.addEventListener('click', function (event) {
            if (event.target && event.target.closest('[data-scw-overview-retry]')) {
                loadOverview(strip);
            }
        });
        if (strip.getAttribute('data-state') === 'loading') {
            loadOverview(strip);
        }
    }

    function bootCopy(button) {
        button.addEventListener('click', function () {
            var source = document.querySelector(button.getAttribute('data-scw-copy'));
            if (!source || !navigator.clipboard) {
                return;
            }
            var label = button.textContent;
            navigator.clipboard.writeText(source.textContent.trim()).then(function () {
                button.textContent = button.getAttribute('data-copied') || label;
                window.setTimeout(function () {
                    button.textContent = label;
                }, 1600);
            });
        });
    }

    function boot() {
        var form = document.querySelector('[data-sc-embed-form]');
        if (form) {
            bootForm(form);
        }

        var strip = document.querySelector('[data-scw-overview]');
        if (strip) {
            bootOverview(strip);
        }

        var copies = document.querySelectorAll('[data-scw-copy]');
        for (var i = 0; i < copies.length; i++) {
            bootCopy(copies[i]);
        }

        var confirms = document.querySelectorAll('[data-scw-confirm]');
        for (var j = 0; j < confirms.length; j++) {
            confirms[j].addEventListener('submit', function (event) {
                if (!window.confirm(event.currentTarget.getAttribute('data-scw-confirm'))) {
                    event.preventDefault();
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
