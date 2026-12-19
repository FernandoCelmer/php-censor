(function () {
    var body = document.body;
    var desktop = window.matchMedia ? window.matchMedia('(min-width: 1024px)') : null;

    function isOpen() {
        return body.classList.contains('ap-sidebar-open');
    }

    function setOpen(open) {
        if (open === isOpen()) {
            return;
        }

        body.classList.toggle('ap-sidebar-open', open);

        var opener = document.querySelector('[data-sidebar-open]');
        var closer = document.querySelector('.ap-sidebar-close');

        if (opener) {
            opener.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        if (open && closer) {
            closer.focus();
        } else if (!open && opener && document.activeElement && document.activeElement.closest('#ap-sidebar')) {
            opener.focus();
        }
    }

    document.addEventListener('click', function (event) {
        if (!event.target.closest) {
            return;
        }

        if (event.target.closest('[data-sidebar-open]')) {
            setOpen(true);
        } else if (event.target.closest('[data-sidebar-close]') || event.target.closest('.ap-nav-link, .ap-user-link')) {
            setOpen(false);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            setOpen(false);
        }
    });

    if (desktop && desktop.addEventListener) {
        desktop.addEventListener('change', function (event) {
            if (event.matches) {
                setOpen(false);
            }
        });
    }
})();
