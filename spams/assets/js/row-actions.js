(function () {
    'use strict';

    var actionHeaderPattern = /^(actions|options)$/i;
    var tooltipInstances = new WeakMap();

    function actionLabel(element) {
        var control = element.tagName === 'FORM'
            ? element.querySelector('button[type="submit"], button:not([type]), input[type="submit"]')
            : element;
        var label = (element.getAttribute('aria-label') || element.getAttribute('title') || '').trim();
        if (!label && control) {
            label = (control.getAttribute('aria-label') || control.getAttribute('title') || control.textContent || control.value || '').trim();
        }
        if (!label) {
            label = (element.getAttribute('data-action') || element.getAttribute('name') || element.getAttribute('value') || '').trim();
        }
        if (!label) {
            var icon = element.querySelector('i[class*="bi-"], svg[aria-label]');
            var iconClasses = icon ? icon.getAttribute('class') || '' : '';
            var iconLabels = [
                [/bi-eye/, 'View'], [/bi-pencil|bi-pen/, 'Edit'], [/bi-trash|bi-x-circle/, 'Delete'],
                [/bi-printer/, 'Print'], [/bi-download/, 'Download'], [/bi-calendar/, 'Extend'],
                [/bi-check/, 'Approve'], [/bi-box-arrow-in-down/, 'Receive'], [/bi-box-arrow-up-right/, 'Open']
            ];
            iconLabels.some(function (mapping) {
                if (mapping[0].test(iconClasses)) {
                    label = mapping[1];
                    return true;
                }
                return false;
            });
        }
        if (!label && element.tagName === 'A') {
            try {
                var actionUrl = new URL(element.href, window.location.href);
                label = actionUrl.searchParams.get('action') || '';
                if (!label) {
                    var pathAction = actionUrl.pathname.match(/(?:^|\/)(view|show|edit|update|delete|remove|cancel|print|receive|receiving|issue|distribute|transfer|extend|approve)(?:\.php)?$/i);
                    label = pathAction ? pathAction[1] : '';
                }
            } catch (error) {
                label = '';
            }
        }
        if (!label && element.tagName === 'FORM') {
            var actionInput = element.querySelector('input[name="action"]');
            label = actionInput ? actionInput.value : '';
        }
        if (!label) {
            label = 'Action';
        }
        return label.replace(/\s+/g, ' ');
    }

    function actionKind(label) {
        var value = label.toLowerCase().replace(/[_-]+/g, ' ');
        if (/\b(delete|remove|cancel|deactivate|revoke|void|archive|reject)\b/.test(value)) {
            return { primary: false, rank: 90, icon: /cancel|void|reject/.test(value) ? 'bi-x-circle' : 'bi-trash3' };
        }
        if (/\b(view|review|details?|open|inspect|receipt)\b/.test(value)) {
            return { primary: true, rank: 10, icon: 'bi-eye' };
        }
        if (/\b(edit|update|modify)\b/.test(value)) {
            return { primary: true, rank: 20, icon: 'bi-pencil-square' };
        }
        if (/\b(receiv(e|ing)|accept|complete|approve|process)\b/.test(value)) {
            return { primary: true, rank: 30, icon: 'bi-box-arrow-in-down' };
        }
        if (/\b(issue|distribut(e|ion)|transfer|assign)\b/.test(value)) {
            return { primary: true, rank: 30, icon: 'bi-box-arrow-up-right' };
        }
        if (/\b(print|iar|par|ics|ris)\b/.test(value)) {
            return { primary: true, rank: 30, icon: 'bi-printer' };
        }
        if (/\b(extend|renew)\b/.test(value)) {
            return { primary: true, rank: 30, icon: 'bi-calendar-plus' };
        }
        return { primary: false, rank: 100, icon: 'bi-box-arrow-up-right' };
    }

    function collectControls(cell) {
        var candidates = Array.from(cell.querySelectorAll('form, a, button, input[type="submit"], input[type="button"]')).filter(function (element) {
            if (element.matches('[data-bs-toggle="dropdown"]') || element.closest('[data-row-actions-generated]')) {
                return false;
            }
            if (element.matches('a, button, input[type="submit"], input[type="button"]') && element.closest('form')) {
                return false;
            }
            return true;
        });

        var seen = new Set();
        return candidates.filter(function (element) {
            if (seen.has(element)) {
                return false;
            }
            seen.add(element);
            return actionLabel(element) !== '';
        }).map(function (element, index) {
            var label = actionLabel(element);
            var kind = actionKind(label);
            return { element: element, label: label, kind: kind, index: index };
        });
    }

    function primaryIconControl(entry) {
        var element = entry.element;
        var control = element.tagName === 'FORM'
            ? element.querySelector('button[type="submit"], button:not([type]), input[type="submit"]')
            : element;
        if (!control || control.tagName === 'INPUT') {
            return null;
        }

        if (element.tagName === 'FORM') {
            element.classList.add('spams-row-action-form');
        }
        control.classList.add('spams-row-action-icon');
        control.classList.remove('dropdown-item');
        control.setAttribute('aria-label', entry.label);
        control.setAttribute('title', entry.label);
        control.setAttribute('data-bs-placement', 'top');
        control.replaceChildren();

        var icon = document.createElement('i');
        icon.className = 'bi ' + entry.kind.icon;
        icon.setAttribute('aria-hidden', 'true');
        control.appendChild(icon);
        return element;
    }

    function overflowItem(entry) {
        var element = entry.element;
        var control = element.tagName === 'FORM'
            ? element.querySelector('button[type="submit"], button:not([type]), input[type="submit"]')
            : element;
        if (control) {
            control.setAttribute('aria-label', entry.label);
            control.setAttribute('title', entry.label);
            control.classList.add('dropdown-item');
        }

        var item = document.createElement('li');
        item.appendChild(element);
        return item;
    }

    function initTooltip(control) {
        if (!window.bootstrap || !bootstrap.Tooltip || tooltipInstances.has(control)) {
            return;
        }
        tooltipInstances.set(control, new bootstrap.Tooltip(control, {
            container: 'body',
            boundary: 'window',
            trigger: 'hover focus'
        }));
    }

    function enhanceCell(cell) {
        if (!cell || cell.getAttribute('data-row-actions-initialized') === '1') {
            return;
        }

        var entries = collectControls(cell);
        if (entries.length === 0) {
            cell.setAttribute('data-row-actions-initialized', '1');
            return;
        }

        var primary = entries.filter(function (entry) { return entry.kind.primary; })
            .sort(function (a, b) { return a.kind.rank - b.kind.rank || a.index - b.index; })
            .slice(0, 3);
        var primarySet = new Set(primary);
        var overflow = entries.filter(function (entry) { return !primarySet.has(entry); });
        var group = document.createElement('div');
        group.className = 'spams-row-actions';
        group.setAttribute('data-row-actions-generated', '1');

        primary.forEach(function (entry) {
            var iconControl = primaryIconControl(entry);
            if (iconControl) {
                group.appendChild(iconControl);
            } else {
                overflow.push(entry);
            }
        });

        if (overflow.length > 0) {
            var dropdown = document.createElement('div');
            dropdown.className = 'dropdown spams-row-actions-overflow';

            var toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'btn btn-sm btn-outline-secondary spams-row-action-icon dropdown-toggle';
            toggle.setAttribute('data-bs-toggle', 'dropdown');
            toggle.setAttribute('data-bs-strategy', 'fixed');
            toggle.setAttribute('data-bs-popper-config', '{"strategy":"fixed"}');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-label', 'More actions');
            toggle.setAttribute('title', 'More actions');
            toggle.setAttribute('data-bs-placement', 'top');
            var dots = document.createElement('i');
            dots.className = 'bi bi-three-dots';
            dots.setAttribute('aria-hidden', 'true');
            toggle.appendChild(dots);

            var menu = document.createElement('ul');
            menu.className = 'dropdown-menu dropdown-menu-end';
            overflow.forEach(function (entry) {
                menu.appendChild(overflowItem(entry));
            });
            dropdown.appendChild(toggle);
            dropdown.appendChild(menu);
            group.appendChild(dropdown);
            initTooltip(toggle);
        }

        cell.replaceChildren(group);
        group.querySelectorAll('[title]').forEach(initTooltip);
        cell.setAttribute('data-row-actions-initialized', '1');
    }

    function enhanceTable(table) {
        if (!table) {
            return;
        }

        var headerRows = Array.from(table.querySelectorAll('thead tr'));
        var actionIndex = -1;
        headerRows.some(function (row) {
            var headers = Array.from(row.children).filter(function (cell) { return cell.matches('th,td'); });
            var found = headers.findIndex(function (header) {
                return actionHeaderPattern.test((header.textContent || '').replace(/\s+/g, ' ').trim());
            });
            if (found >= 0) {
                actionIndex = found;
                return true;
            }
            return false;
        });

        if (actionIndex < 0) {
            return;
        }

        table.querySelectorAll('tbody tr').forEach(function (row) {
            if (row.cells[actionIndex]) {
                enhanceCell(row.cells[actionIndex]);
            }
        });
        table.setAttribute('data-row-actions-table', '1');
    }

    function init(root) {
        var context = root || document;
        if (context.matches && context.matches('table')) {
            enhanceTable(context);
        }
        if (context.querySelectorAll) {
            context.querySelectorAll('table').forEach(enhanceTable);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { init(document); });
    } else {
        init(document);
    }

    var observer = new MutationObserver(function (mutations) {
        mutations.forEach(function (mutation) {
            mutation.addedNodes.forEach(function (node) {
                if (node instanceof HTMLElement) {
                    var parentTable = node.closest('table');
                    if (parentTable) {
                        enhanceTable(parentTable);
                    }
                    init(node);
                }
            });
        });
    });
    observer.observe(document.documentElement, { childList: true, subtree: true });
})();
