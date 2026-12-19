(function () {
    var body = document.body;

    function setOpen(open) {
        body.classList.toggle('ap-sidebar-open', open);

        var button = document.querySelector('[data-sidebar-open]');

        if (button) {
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    }

    document.addEventListener('click', function (event) {
        if (!event.target.closest) {
            return;
        }

        if (event.target.closest('[data-sidebar-open]')) {
            setOpen(true);
        } else if (event.target.closest('[data-sidebar-close]')) {
            setOpen(false);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            setOpen(false);
        }
    });
})();
