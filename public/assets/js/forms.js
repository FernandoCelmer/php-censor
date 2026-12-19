(function () {
    function each(list, fn) {
        Array.prototype.forEach.call(list, fn);
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);

        if (className) {
            node.className = className;
        }

        if (text) {
            node.textContent = text;
        }

        return node;
    }

    function upper(text) {
        return text.charAt(0).toUpperCase() + text.slice(1);
    }

    function splitHints(form) {
        each(form.querySelectorAll('label.control-label'), function (label) {
            var match = label.textContent.trim().match(/^(.+?)\s*\(([^()]{12,})\)\s*$/);

            if (!match) {
                return;
            }

            label.textContent = match[1];
            label.parentNode.insertBefore(el('span', 'ap-hint', upper(match[2])), label.nextSibling);
        });

        each(form.querySelectorAll('label.checkbox'), function (label) {
            var node = label.lastChild;

            if (!node || node.nodeType !== 3) {
                return;
            }

            var text = node.textContent.trim();
            var match = text.length > 60 ? text.match(/^(.+?[?.:])\s+(.+)$/) : null;

            if (!match) {
                return;
            }

            node.textContent = ' ' + match[1];
            label.parentNode.insertBefore(el('span', 'ap-hint', match[2]), label.nextSibling);
        });
    }

    function groupFor(form, name) {
        var field = form.querySelector('[name="' + name + '"]');

        return field ? field.closest('.control-group') : null;
    }

    function buildSections(form) {
        if (!window.AP_FORM_SECTIONS) {
            return;
        }

        window.AP_FORM_SECTIONS.forEach(function (section) {
            var groups = section.fields.map(function (name) {
                return groupFor(form, name);
            }).filter(Boolean);

            if (!groups.length) {
                return;
            }

            var wrapper = el('section', 'ap-form-section');
            var body = el('div', 'ap-form-section-body');

            wrapper.appendChild(el('h4', 'ap-form-section-title', section.title));
            wrapper.appendChild(body);
            groups[0].parentNode.insertBefore(wrapper, groups[0]);

            groups.forEach(function (group) {
                body.appendChild(group);
            });
        });
    }

    function buildActions(form) {
        var submit = form.querySelector('input[type="submit"], button[type="submit"]');

        if (!submit) {
            return;
        }

        var bar = el('div', 'ap-form-actions');
        var cancel = el('a', 'btn btn-default', window.Lang && Lang.get ? Lang.get('confirm_cancel') : 'Cancel');

        cancel.href = document.referrer && document.referrer.indexOf(location.origin) === 0 ? document.referrer : APP_URL;
        cancel.addEventListener('click', function (event) {
            if (window.history.length > 1 && document.referrer) {
                event.preventDefault();
                window.history.back();
            }
        });

        form.appendChild(bar);
        bar.appendChild(cancel);
        bar.appendChild(submit);
    }

    function trackValidation(form) {
        form.addEventListener('focusout', function (event) {
            var group = event.target.closest ? event.target.closest('.control-group') : null;

            if (group) {
                group.classList.add('is-touched');
            }
        });

        form.addEventListener('invalid', function () {
            form.classList.add('was-validated');
        }, true);

        form.addEventListener('submit', function () {
            form.classList.add('was-validated');
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        each(document.querySelectorAll('.ap-content form'), function (form) {
            if (!form.querySelector('.control-group') || form.classList.contains('ap-inline')) {
                return;
            }

            form.classList.add('ap-form');
            splitHints(form);
            buildSections(form);
            buildActions(form);
            trackValidation(form);
        });
    });
})();
