(function (window, document) {
    'use strict';

    var page = document.querySelector('.ap-builds-page');

    if (!page) {
        return;
    }

    var table = page.querySelector('[data-builds-table]');
    var body = table.querySelector('tbody');
    var footer = page.querySelector('[data-builds-footer]');
    var search = page.querySelector('[data-builds-search]');
    var columnsKey = page.getAttribute('data-columns-key');
    var buildsUrl = page.getAttribute('data-builds-url');
    var baseUrl = page.getAttribute('data-base-url');
    var active = '1' === page.getAttribute('data-active');
    var request = null;
    var searchTimer = null;
    var pollTimer = null;
    var pollInterval = 10000;

    function currentParams() {
        return new URLSearchParams(window.location.search);
    }

    function formatDuration(seconds) {
        seconds = Math.max(0, Math.floor(seconds));

        if (seconds < 60) {
            return seconds + 's';
        }

        if (seconds < 3600) {
            return Math.floor(seconds / 60) + 'm ' + (seconds % 60) + 's';
        }

        return Math.floor(seconds / 3600) + 'h ' + Math.floor((seconds % 3600) / 60) + 'm';
    }

    function tickDurations() {
        var now = Date.now() / 1000;

        body.querySelectorAll('[data-running-since]').forEach(function (node) {
            node.textContent = formatDuration(now - parseInt(node.getAttribute('data-running-since'), 10));
        });
    }

    function showSkeleton() {
        var visible = table.querySelectorAll('thead th').length;
        var rows = '';

        for (var i = 0; i < 5; i++) {
            rows += '<tr class="ap-skeleton" aria-hidden="true">';

            for (var j = 0; j < visible; j++) {
                rows += '<td><span></span></td>';
            }

            rows += '</tr>';
        }

        body.innerHTML = rows;
        body.setAttribute('aria-busy', 'true');
    }

    function showError() {
        var cell = document.createElement('td');
        var row = document.createElement('tr');

        cell.colSpan = 13;
        cell.textContent = page.getAttribute('data-load-error');
        row.className = 'ap-builds-error';
        row.appendChild(cell);
        body.innerHTML = '';
        body.appendChild(row);
        body.removeAttribute('aria-busy');
    }

    function schedulePoll() {
        clearTimeout(pollTimer);

        if (active && (typeof window.REALTIME_UI === 'undefined' || window.REALTIME_UI)) {
            pollTimer = setTimeout(function () {
                load(currentParams(), {silent: true});
            }, pollInterval);
        }
    }

    function load(params, options) {
        options = options || {};

        if (request) {
            request.abort();
        }

        if (!options.silent) {
            if (window.ApUi) {
                window.ApUi.hideTooltip(null);
            }

            showSkeleton();
        }

        request = new AbortController();

        fetch(buildsUrl + '?' + params.toString(), {
            credentials: 'same-origin',
            headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
            signal: request.signal
        }).then(function (response) {
            if (!response.ok) {
                throw new Error(String(response.status));
            }

            return response.json();
        }).then(function (data) {
            var query = new URLSearchParams(data.query || {}).toString();

            if (window.ApUi) {
                window.ApUi.hideTooltip(null);
                window.ApUi.closeMenu(false);
            }

            body.innerHTML = data.rows;
            footer.innerHTML = data.footer;
            body.removeAttribute('aria-busy');
            active = !!data.active;

            if (options.push) {
                window.history.pushState(null, '', baseUrl + (query ? '?' + query : ''));
            }

            tickDurations();
            schedulePoll();
        }).catch(function (error) {
            if ('AbortError' === error.name) {
                return;
            }

            if (!options.silent) {
                showError();
            }

            schedulePoll();
        });
    }

    function navigate(href) {
        var url = new URL(href, window.location.href);

        load(url.searchParams, {push: true});
        syncControls(url.searchParams);
    }

    function syncControls(params) {
        if (search && document.activeElement !== search) {
            search.value = params.get('q') || '';
        }
    }

    function refreshPage(params) {
        window.location.href = baseUrl + (params.toString() ? '?' + params.toString() : '');
    }

    if (search) {
        search.addEventListener('input', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                var params = currentParams();
                var value = search.value.trim();

                value ? params.set('q', value) : params.delete('q');
                params.delete('page');
                load(params, {push: true});
            }, 300);
        });

        search.form.addEventListener('submit', function (event) {
            event.preventDefault();
        });
    }

    page.addEventListener('click', function (event) {
        var pager = event.target.closest('.ap-pager a[data-page]');

        if (pager) {
            event.preventDefault();
            navigate(pager.href);
            table.scrollIntoView({block: 'nearest'});

            return;
        }

        var link = event.target.closest('[data-builds-link], [data-builds-clear]');

        if (link) {
            event.preventDefault();
            refreshPage(new URL(link.href, window.location.href).searchParams);
        }
    });

    window.addEventListener('popstate', function () {
        refreshPage(currentParams());
    });

    function readColumns() {
        try {
            return JSON.parse(window.localStorage.getItem(columnsKey) || 'null');
        } catch (error) {
            return null;
        }
    }

    function applyColumns(state) {
        page.querySelectorAll('[data-column-toggle]').forEach(function (input) {
            var visible = state && Object.prototype.hasOwnProperty.call(state, input.value)
                ? !!state[input.value]
                : '1' === input.getAttribute('data-default');

            input.checked = visible;
            table.classList.toggle('hide-' + input.value, !visible);
        });
    }

    page.querySelectorAll('[data-column-toggle]').forEach(function (input) {
        input.addEventListener('change', function () {
            var state = {};

            page.querySelectorAll('[data-column-toggle]').forEach(function (other) {
                state[other.value] = other.checked;
            });

            try {
                window.localStorage.setItem(columnsKey, JSON.stringify(state));
            } catch (error) {
            }

            applyColumns(state);
        });
    });

    var reset = page.querySelector('[data-columns-reset]');

    if (reset) {
        reset.addEventListener('click', function () {
            try {
                window.localStorage.removeItem(columnsKey);
            } catch (error) {
            }

            applyColumns(null);
        });
    }

    page.querySelectorAll('.ap-columns-menu').forEach(function (menu) {
        menu.addEventListener('click', function (event) {
            event.stopPropagation();
        });
    });

    page.querySelectorAll('[data-accordion] .ap-accordion-toggle').forEach(function (toggle) {
        toggle.addEventListener('click', function () {
            var panel = document.getElementById(toggle.getAttribute('aria-controls'));
            var open = 'true' !== toggle.getAttribute('aria-expanded');

            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            panel.hidden = !open;
        });
    });

    applyColumns(readColumns());
    tickDurations();
    setInterval(tickDurations, 1000);
    schedulePoll();
})(window, document);
