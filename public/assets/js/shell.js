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
        } else if (event.target.closest('[data-sidebar-close]') || event.target.closest('.ap-rail-link, .ap-panel-link, .ap-user-item')) {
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

    var RAIL_KEY = '[';

    function typingTarget(target) {
        if (!target || !target.tagName) {
            return false;
        }

        return target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(target.tagName) !== -1;
    }

    function setRail(expanded) {
        body.classList.toggle('ap-rail-expanded', expanded);
        document.cookie = 'ap_rail=' + (expanded ? 'expanded' : 'collapsed') + '; path=/; max-age=31536000; samesite=lax';

        var toggle = document.querySelector('[data-rail-toggle]');

        if (toggle) {
            var label = toggle.getAttribute(expanded ? 'data-label-collapse' : 'data-label-expand');

            toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            toggle.setAttribute('aria-label', label);
            toggle.setAttribute('data-tooltip', label);
        }

        hideTooltip();
    }

    document.addEventListener('click', function (event) {
        if (event.target.closest && event.target.closest('[data-rail-toggle]')) {
            setRail(!body.classList.contains('ap-rail-expanded'));
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== RAIL_KEY || event.metaKey || event.ctrlKey || event.altKey || event.defaultPrevented || typingTarget(event.target)) {
            return;
        }

        if (desktop && !desktop.matches) {
            return;
        }

        setRail(!body.classList.contains('ap-rail-expanded'));
    });

    var menu = document.querySelector('[data-user-menu]');

    if (menu) {
        var button = menu.querySelector('.ap-user-button');
        var popover = menu.querySelector('.ap-user-popover');
        var items = popover.querySelectorAll('[role="menuitem"]');

        var closeMenu = function (returnFocus) {
            if (popover.hidden) {
                return;
            }

            popover.hidden = true;
            button.setAttribute('aria-expanded', 'false');

            if (returnFocus) {
                button.focus();
            }
        };

        var openMenu = function () {
            hideTooltip();
            popover.hidden = false;
            button.setAttribute('aria-expanded', 'true');

            if (items.length) {
                items[0].focus();
            }
        };

        button.addEventListener('click', function () {
            if (popover.hidden) {
                openMenu();
            } else {
                closeMenu(false);
            }
        });

        document.addEventListener('mousedown', function (event) {
            if (!menu.contains(event.target)) {
                closeMenu(false);
            }
        });

        menu.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !popover.hidden) {
                event.stopPropagation();
                closeMenu(true);

                return;
            }

            if (popover.hidden || (event.key !== 'ArrowDown' && event.key !== 'ArrowUp')) {
                return;
            }

            event.preventDefault();

            var list = Array.prototype.slice.call(items);
            var index = list.indexOf(document.activeElement);
            var next = event.key === 'ArrowDown' ? index + 1 : index - 1;

            list[(next + list.length) % list.length].focus();
        });

        popover.addEventListener('focusout', function (event) {
            if (event.relatedTarget && !menu.contains(event.relatedTarget)) {
                closeMenu(false);
            }
        });
    }

    var tip = null;

    function hideTooltip() {
        if (tip && tip.parentNode) {
            tip.parentNode.removeChild(tip);
        }

        tip = null;
    }

    function showTooltip(anchor) {
        var text = anchor.getAttribute('data-tooltip');
        var collapsed = desktop && desktop.matches && !body.classList.contains('ap-rail-expanded');
        var label = anchor.querySelector('.ap-rail-text, .ap-user-name');
        var truncated = label && label.scrollWidth > label.clientWidth;

        if (!text || !(collapsed || truncated)) {
            return;
        }

        hideTooltip();

        tip = document.createElement('span');
        tip.className = 'ap-tooltip';
        tip.setAttribute('role', 'tooltip');
        tip.textContent = text;

        var key = anchor.getAttribute('data-tooltip-key');

        if (key) {
            var kbd = document.createElement('kbd');

            kbd.textContent = key;
            tip.appendChild(kbd);
        }

        document.body.appendChild(tip);

        var rect = anchor.getBoundingClientRect();

        tip.style.top = rect.top + rect.height / 2 + 'px';
        tip.style.left = rect.right + 10 + 'px';
    }

    function tooltipAnchor(event) {
        return event.target.closest ? event.target.closest('[data-tooltip]') : null;
    }

    document.addEventListener('mouseover', function (event) {
        var anchor = tooltipAnchor(event);

        if (anchor && !(menu && menu.contains(anchor) && !document.querySelector('.ap-user-popover').hidden)) {
            showTooltip(anchor);
        }
    });

    document.addEventListener('mouseout', function (event) {
        if (tooltipAnchor(event)) {
            hideTooltip();
        }
    });

    document.addEventListener('focusin', function (event) {
        var anchor = tooltipAnchor(event);

        if (anchor) {
            showTooltip(anchor);
        }
    });

    document.addEventListener('focusout', hideTooltip);
})();
