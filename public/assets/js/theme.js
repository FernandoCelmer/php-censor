(function () {
    var STORAGE_KEY = 'php-censor-theme';
    var root = document.documentElement;
    var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    function saved() {
        try {
            return localStorage.getItem(STORAGE_KEY);
        } catch (e) {
            return null;
        }
    }

    function resolve() {
        var choice = saved();

        if (choice === 'light' || choice === 'dark') {
            return choice;
        }

        return media && media.matches ? 'dark' : 'light';
    }

    function apply() {
        var choice = saved();

        if (choice === 'light' || choice === 'dark') {
            root.setAttribute('data-theme', choice);
        } else {
            root.removeAttribute('data-theme');
        }

        root.setAttribute('data-theme-resolved', resolve());
    }

    function toggle() {
        var next = resolve() === 'dark' ? 'light' : 'dark';

        try {
            localStorage.setItem(STORAGE_KEY, next);
        } catch (e) {
        }

        apply();
    }

    apply();

    if (media && media.addEventListener) {
        media.addEventListener('change', apply);
    }

    document.addEventListener('click', function (event) {
        var target = event.target.closest ? event.target.closest('[data-theme-toggle]') : null;

        if (target) {
            event.preventDefault();
            toggle();
        }
    });
})();
