import './bootstrap';

/*
 * The only shared behaviour in the application: the navigation drawer, the
 * confirm-before-submit guard, and column sorting on already-rendered tables.
 *
 * Nothing here observes scrolling or viewport visibility — every component is
 * rendered and interactive the moment the page arrives.
 */

/** Mobile navigation: a drawer sliding in over the content, never a header panel. */
function initDrawer() {
    const drawer = document.querySelector('[data-drawer]');
    const scrim = document.querySelector('[data-drawer-scrim]');

    if (!drawer || !scrim) {
        return;
    }

    const setOpen = (open) => {
        drawer.dataset.open = String(open);
        scrim.dataset.open = String(open);
        drawer.setAttribute('aria-hidden', String(!open));
        document.body.style.overflow = open ? 'hidden' : '';

        if (open) {
            drawer.querySelector('a, button')?.focus();
        }
    };

    document.querySelectorAll('[data-drawer-open]').forEach((trigger) => {
        trigger.addEventListener('click', () => setOpen(true));
    });

    document.querySelectorAll('[data-drawer-close]').forEach((trigger) => {
        trigger.addEventListener('click', () => setOpen(false));
    });

    scrim.addEventListener('click', () => setOpen(false));

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && drawer.dataset.open === 'true') {
            setOpen(false);
        }
    });
}

/**
 * Confirmation for destructive submits. `data-confirm` holds the question, so
 * the wording lives next to the action rather than in a generic handler.
 */
function initConfirms() {
    document.addEventListener('submit', (event) => {
        const message = event.target.dataset?.confirm;

        if (message && !window.confirm(message)) {
            event.preventDefault();
        }
    });
}

/**
 * Sort a rendered table by a column. Opt in with `data-sortable` on the table
 * and `data-sort` on the headers; `data-sort="num"` compares numerically.
 */
function initSortableTables() {
    document.querySelectorAll('table[data-sortable]').forEach((table) => {
        const headers = Array.from(table.querySelectorAll('th[data-sort]'));
        const body = table.querySelector('tbody');

        if (!body) {
            return;
        }

        headers.forEach((header, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'inline-flex items-center gap-1 text-left';
            button.innerHTML = header.innerHTML + '<span data-arrow class="text-ink-3">↕</span>';
            header.innerHTML = '';
            header.append(button);

            button.addEventListener('click', () => {
                const numeric = header.dataset.sort === 'num';
                const ascending = header.dataset.direction !== 'asc';

                headers.forEach((other) => {
                    delete other.dataset.direction;
                    const arrow = other.querySelector('[data-arrow]');
                    if (arrow) arrow.textContent = '↕';
                });

                header.dataset.direction = ascending ? 'asc' : 'desc';
                const arrow = header.querySelector('[data-arrow]');
                if (arrow) arrow.textContent = ascending ? '↑' : '↓';

                const rows = Array.from(body.rows);

                rows.sort((a, b) => {
                    const left = a.cells[index]?.textContent.trim() ?? '';
                    const right = b.cells[index]?.textContent.trim() ?? '';

                    if (numeric) {
                        const l = parseFloat(left.replace(/[^0-9.-]/g, '')) || 0;
                        const r = parseFloat(right.replace(/[^0-9.-]/g, '')) || 0;

                        return ascending ? l - r : r - l;
                    }

                    return ascending
                        ? left.localeCompare(right, undefined, { sensitivity: 'base' })
                        : right.localeCompare(left, undefined, { sensitivity: 'base' });
                });

                rows.forEach((row) => body.append(row));
            });
        });
    });
}

/** Dismissable flash messages. */
function initDismiss() {
    document.querySelectorAll('[data-dismiss]').forEach((button) => {
        button.addEventListener('click', () => {
            button.closest('[data-dismissable]')?.remove();
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initDrawer();
    initConfirms();
    initSortableTables();
    initDismiss();
});
