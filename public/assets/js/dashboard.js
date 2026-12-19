(function () {
    var FAST = 5000;
    var SLOW = 30000;
    var HIDDEN = 60000;
    var MAX_BACKOFF = 300000;

    var root = document.querySelector('[data-dash]');
    var historyPage = document.querySelector('[data-dash-history]');
    var toastTimer = null;

    function toast(message, isError) {
        var box = document.querySelector('[data-dash-toast]');

        if (!box || !message) {
            return;
        }

        box.textContent = message;
        box.classList.toggle('is-error', !!isError);
        box.hidden = false;
        window.clearTimeout(toastTimer);

        toastTimer = window.setTimeout(function () {
            box.hidden = true;
        }, 3200);
    }

    function formatDuration(seconds) {
        var minutes;

        seconds = Math.max(0, Math.floor(seconds));

        if (seconds < 60) {
            return seconds + 's';
        }

        if (seconds < 3600) {
            return Math.floor(seconds / 60) + 'm' + (seconds % 60 ? ' ' + (seconds % 60) + 's' : '');
        }

        minutes = Math.floor((seconds % 3600) / 60);

        return Math.floor(seconds / 3600) + 'h' + (minutes ? ' ' + minutes + 'm' : '');
    }

    function tickDurations() {
        var now = Date.now() / 1000;

        document.querySelectorAll('.ap-dash [data-started]').forEach(function (cell) {
            var label = cell.querySelector('[data-duration]');

            if (label) {
                label.textContent = formatDuration(now - parseInt(cell.getAttribute('data-started'), 10));
            }
        });
    }

    window.setInterval(tickDurations, 1000);

    if (historyPage) {
        document.addEventListener('change', function (event) {
            if (event.target.form && event.target.form.hasAttribute('data-dash-filters')) {
                event.target.form.submit();
            }
        });
    }

    if (!root) {
        return;
    }

    var projectsBox = root.querySelector('[data-dash-projects]');
    var buildsBox = root.querySelector('[data-dash-builds]');
    var filters = root.querySelector('[data-dash-filters]');
    var search = root.querySelector('[data-dash-search]');
    var searchWrap = root.querySelector('[data-dash-search-wrap]');
    var more = root.querySelector('[data-dash-more]');
    var noMatch = root.querySelector('[data-dash-no-match]');
    var countBadge = root.querySelector('[data-dash-project-count]');
    var refreshButton = document.querySelector('[data-dash-refresh]');
    var expanded = false;
    var busy = false;
    var failures = 0;
    var timer = null;

    function filterQuery() {
        var params = new URLSearchParams();

        Array.prototype.forEach.call(filters.elements, function (field) {
            if (field.name && field.value) {
                params.set(field.name, field.value);
            }
        });

        return params.toString();
    }

    function applyProjectView() {
        var rows = projectsBox.querySelectorAll('.ap-dash-project');
        var term = search ? search.value.trim().toLowerCase() : '';
        var visible = 0;

        rows.forEach(function (row) {
            var match = !term || row.getAttribute('data-title').indexOf(term) !== -1;

            row.hidden = !match;
            visible += match ? 1 : 0;
        });

        if (countBadge) {
            countBadge.textContent = rows.length;
        }

        if (searchWrap) {
            searchWrap.hidden = rows.length <= 5;
        }

        if (more) {
            more.hidden = rows.length <= 5 || term !== '';
            more.textContent = expanded ? more.getAttribute('data-label-less') : more.getAttribute('data-label-more').replace(/\d+/, rows.length);
        }

        if (noMatch) {
            noMatch.hidden = !(term && visible === 0);
        }

        if (rows.length > 5 && !expanded && !term) {
            root.setAttribute('data-collapsed', '');
        } else {
            root.removeAttribute('data-collapsed');
        }
    }

    function buildIds(box) {
        var ids = {};

        box.querySelectorAll('[data-build-id]').forEach(function (row) {
            ids[row.getAttribute('data-build-id')] = true;
        });

        return ids;
    }

    function hasActiveRuns() {
        return !!root.querySelector('.ap-dash-dot.is-running, .ap-dash-dot.is-pending');
    }

    function interactionInside(box) {
        return !!box.querySelector('.open, [aria-expanded="true"]') || box.contains(document.activeElement);
    }

    function swap(box, html, markNew) {
        var before;

        if (box.getAttribute('data-html') === html) {
            return;
        }

        before = markNew ? buildIds(box) : null;
        box.innerHTML = html;
        box.setAttribute('data-html', html);

        if (before && Object.keys(before).length) {
            box.querySelectorAll('[data-build-id]').forEach(function (row) {
                if (!before[row.getAttribute('data-build-id')]) {
                    row.classList.add('is-new');
                }
            });
        }
    }

    function get(url) {
        return fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(function (response) {
            if (!response.ok || response.redirected) {
                throw new Error('HTTP ' + response.status);
            }

            return response.text();
        });
    }

    function schedule() {
        var delay = hasActiveRuns() ? FAST : SLOW;

        window.clearTimeout(timer);

        if (document.hidden) {
            delay = HIDDEN;
        }

        if (failures > 0) {
            delay = Math.min(SLOW * Math.pow(2, failures - 1), MAX_BACKOFF);
        }

        timer = window.setTimeout(refresh, delay);
    }

    function refresh(options) {
        var force = options && options.force;
        var query = filterQuery();

        if (busy) {
            return Promise.resolve();
        }

        busy = true;
        window.clearTimeout(timer);

        if (force) {
            buildsBox.classList.add('is-loading');
        }

        return Promise.all([
            get(root.getAttribute('data-projects-url')),
            get(root.getAttribute('data-builds-url') + (query ? '?' + query : ''))
        ]).then(function (parts) {
            if (force || !interactionInside(projectsBox)) {
                swap(projectsBox, parts[0], false);
                applyProjectView();
            }

            if (force || !interactionInside(buildsBox)) {
                swap(buildsBox, parts[1], !force);
            }

            tickDurations();
            failures = 0;
        }).catch(function () {
            failures += 1;

            if (failures === 1) {
                toast(root.getAttribute('data-msg-failed'), true);
            }
        }).then(function () {
            busy = false;
            buildsBox.classList.remove('is-loading');

            if (refreshButton) {
                refreshButton.classList.remove('is-loading');
            }

            schedule();
        });
    }

    function startBuild(link) {
        if (link.classList.contains('is-busy')) {
            return;
        }

        link.classList.add('is-busy');
        link.setAttribute('aria-busy', 'true');

        fetch(link.href, { credentials: 'same-origin' }).then(function (response) {
            var match = response.url.match(/build\/view\/(\d+)/);

            if (!response.ok || !match) {
                throw new Error('HTTP ' + response.status);
            }

            toast(root.getAttribute('data-msg-started').replace('%s', match[1]), false);
        }).catch(function () {
            toast(root.getAttribute('data-msg-start-failed'), true);
        }).then(function () {
            link.classList.remove('is-busy');
            link.removeAttribute('aria-busy');

            return refresh({ force: true });
        });
    }

    projectsBox.setAttribute('data-html', projectsBox.innerHTML);
    buildsBox.setAttribute('data-html', buildsBox.innerHTML);
    applyProjectView();

    root.addEventListener('click', function (event) {
        var build = event.target.closest('[data-dash-build]');
        var clear = event.target.closest('[data-dash-clear]');

        if (build) {
            event.preventDefault();
            startBuild(build);
        }

        if (clear) {
            filters.reset();
            Array.prototype.forEach.call(filters.elements, function (field) {
                field.value = '';
            });
            filters.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });

    filters.addEventListener('change', function () {
        var query = filterQuery();

        window.history.replaceState(null, '', window.location.pathname + (query ? '?' + query : ''));
        refresh({ force: true });
    });

    filters.addEventListener('submit', function (event) {
        event.preventDefault();
    });

    if (search) {
        search.addEventListener('input', applyProjectView);
    }

    if (more) {
        more.addEventListener('click', function () {
            expanded = !expanded;
            applyProjectView();
        });
    }

    if (refreshButton) {
        refreshButton.addEventListener('click', function () {
            refreshButton.classList.add('is-loading');
            refresh({ force: true });
        });
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            refresh();
        } else {
            schedule();
        }
    });

    schedule();
})();
