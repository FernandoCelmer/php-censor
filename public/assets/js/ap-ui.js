(function (window, document) {
    'use strict';

    var tooltip = null;
    var openMenu = null;

    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }

        return new Promise(function (resolve, reject) {
            var area = document.createElement('textarea');
            area.value = text;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();

            try {
                document.execCommand('copy') ? resolve() : reject(new Error('copy'));
            } catch (error) {
                reject(error);
            }

            document.body.removeChild(area);
        });
    }

    function flashCopied(element) {
        var label = element.querySelector('[data-ap-copy-label]');

        element.classList.add('is-copied');
        clearTimeout(element.apCopyTimer);

        if (label) {
            if (undefined === label.apCaption) {
                label.apCaption = label.textContent;
            }

            label.textContent = label.getAttribute('data-ap-copied') || 'Copied';
        }

        element.apCopyTimer = setTimeout(function () {
            element.classList.remove('is-copied');

            if (label) {
                label.textContent = label.apCaption;
            }
        }, 1500);
    }

    function showTooltip(target) {
        var text = target.getAttribute('data-ap-tooltip');

        if (!text) {
            return;
        }

        if (!tooltip) {
            tooltip = document.createElement('div');
            tooltip.className = 'ap-tooltip';
            tooltip.setAttribute('role', 'tooltip');
            tooltip.id = 'ap-tooltip';
            document.body.appendChild(tooltip);
        }

        tooltip.textContent = text;
        tooltip.hidden = false;
        target.setAttribute('aria-describedby', 'ap-tooltip');

        var rect = target.getBoundingClientRect();
        var box = tooltip.getBoundingClientRect();
        var left = Math.min(Math.max(8, rect.left), window.innerWidth - box.width - 8);
        var top = rect.bottom + 6;

        if (top + box.height > window.innerHeight - 8) {
            top = rect.top - box.height - 6;
        }

        tooltip.style.left = left + 'px';
        tooltip.style.top = top + 'px';
    }

    function hideTooltip(target) {
        if (tooltip) {
            tooltip.hidden = true;
        }

        if (target && target.removeAttribute) {
            target.removeAttribute('aria-describedby');
        }
    }

    function menuItems(list) {
        return Array.prototype.slice.call(list.querySelectorAll('[role="menuitem"]'));
    }

    function closeMenu(focusToggle) {
        if (!openMenu) {
            return;
        }

        var current = openMenu;
        openMenu = null;
        current.list.hidden = true;
        current.toggle.setAttribute('aria-expanded', 'false');

        if (focusToggle) {
            current.toggle.focus();
        }
    }

    function positionMenu(toggle, list) {
        var rect = toggle.getBoundingClientRect();
        var box = list.getBoundingClientRect();
        var left = Math.max(8, rect.right - box.width);
        var top = rect.bottom + 4;

        if (top + box.height > window.innerHeight - 8) {
            top = Math.max(8, rect.top - box.height - 4);
        }

        list.style.left = left + 'px';
        list.style.top = top + 'px';
    }

    function openRowMenu(toggle) {
        var list = document.getElementById(toggle.getAttribute('aria-controls'));

        if (!list) {
            return;
        }

        closeMenu(false);
        list.hidden = false;
        positionMenu(toggle, list);
        toggle.setAttribute('aria-expanded', 'true');
        openMenu = {toggle: toggle, list: list};

        var items = menuItems(list);

        if (items.length) {
            items[0].focus();
        }
    }

    document.addEventListener('click', function (event) {
        var toggle = event.target.closest('.ap-row-menu-toggle');

        if (toggle) {
            event.preventDefault();

            if (openMenu && openMenu.toggle === toggle) {
                closeMenu(false);
            } else {
                openRowMenu(toggle);
            }

            return;
        }

        var copy = event.target.closest('[data-ap-copy]');

        if (copy) {
            event.preventDefault();
            copyText(copy.getAttribute('data-ap-copy')).then(function () {
                flashCopied(copy);
            });

            return;
        }

        var remove = event.target.closest('[data-ap-delete-build]');

        if (remove && typeof window.confirmDelete === 'function') {
            event.preventDefault();
            closeMenu(false);
            window.confirmDelete(remove.href).onCloseConfirmed = function () {
                window.location.reload();
            };

            return;
        }

        if (openMenu && !openMenu.list.contains(event.target)) {
            closeMenu(false);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (!openMenu) {
            return;
        }

        var items = menuItems(openMenu.list);
        var index = items.indexOf(document.activeElement);

        if ('Escape' === event.key) {
            event.preventDefault();
            closeMenu(true);
        } else if ('ArrowDown' === event.key || 'ArrowUp' === event.key) {
            event.preventDefault();
            index = 'ArrowDown' === event.key ? index + 1 : index - 1;
            items[(index + items.length) % items.length].focus();
        } else if ('Tab' === event.key) {
            closeMenu(false);
        }
    });

    window.addEventListener('scroll', function () {
        closeMenu(false);
        hideTooltip(null);
    }, true);

    window.addEventListener('resize', function () {
        closeMenu(false);
    });

    ['mouseover', 'focusin'].forEach(function (type) {
        document.addEventListener(type, function (event) {
            var target = event.target.closest && event.target.closest('[data-ap-tooltip]');

            if (target) {
                showTooltip(target);
            }
        });
    });

    ['mouseout', 'focusout'].forEach(function (type) {
        document.addEventListener(type, function (event) {
            var target = event.target.closest && event.target.closest('[data-ap-tooltip]');

            if (target && !target.contains(event.relatedTarget)) {
                hideTooltip(target);
            }
        });
    });

    window.ApUi = {
        copy: copyText,
        flashCopied: flashCopied,
        closeMenu: closeMenu,
        hideTooltip: hideTooltip
    };
})(window, document);
