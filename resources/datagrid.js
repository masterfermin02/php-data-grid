// Optional enhancement for PHP Data Grid. Plain browser APIs, no dependencies.
(() => {
    if (window.__phpDataGrid) return;
    window.__phpDataGrid = true;

    const GRID = '[data-datagrid]';
    const FIELD = '.dg-form :is(input:not([type=hidden]), select, textarea)';
    const busy = new WeakMap(); // grid => { write, controller }
    let shown = location.pathname + location.search;

    const nameOf = (grid) => grid.id.slice(3); // "dg-orders" => "orders"
    const owns = (name, key) => key === name || key.startsWith(`${name}[`);

    // Links are printed when the page loads, so they do not know what the other
    // grids did since. Take this grid's state from the link and the rest from the address bar.
    const merge = (grid, href) => {
        const url = new URL(href, location.href);
        if (url.origin !== location.origin || url.pathname !== location.pathname) return url.href;
        const name = nameOf(grid);
        const params = new URLSearchParams();
        for (const [key, value] of new URLSearchParams(location.search)) if (!owns(name, key)) params.append(key, value);
        for (const [key, value] of url.searchParams) if (owns(name, key)) params.append(key, value);
        url.search = params;
        return url.href;
    };

    // A notice is shown once: reloading or sharing the address must not repeat it.
    const withoutNotices = (href) => {
        const url = new URL(href, location.href);
        const before = url.searchParams.size;
        document.querySelectorAll(GRID).forEach((grid) => url.searchParams.delete(`${nameOf(grid)}[notice]`));
        return url.searchParams.size === before ? href : url.href;
    };

    const remember = (href, method) => {
        history[method]({ datagrid: true }, '', withoutNotices(href));
        shown = location.pathname + location.search;
    };

    const request = async (url, options) => {
        const response = await fetch(url, { credentials: 'same-origin', ...options });
        return { response, page: new DOMParser().parseFromString(await response.text(), 'text/html') };
    };

    const swap = (grid, fresh, used = document.activeElement) => {
        const active = grid.contains(used) ? used : null;
        const heading = active?.closest('th');
        const filter = active?.closest('.dg-filters') ? active.id : '';
        const searching = active?.closest('.dg-search');
        const column = heading ? [...heading.parentNode.children].indexOf(heading) : -1;

        // Without active filters the panel arrives closed; keep it as the visitor left it.
        const panel = fresh.querySelector('.dg-filters');
        if (panel && grid.querySelector('.dg-filters')?.open) panel.open = true;

        grid.replaceWith(fresh);

        const target = fresh.querySelector('.dg-form [aria-invalid]')
            ?? fresh.querySelector(FIELD)
            ?? (filter ? fresh.ownerDocument.getElementById(filter) : null)
            ?? (searching ? fresh.querySelector('.dg-search input[type=search]') : null)
            ?? (column >= 0 ? fresh.querySelectorAll('thead th')[column]?.querySelector('a') : null)
            ?? fresh;
        target.focus({ preventScroll: true });
        fresh.dispatchEvent(new CustomEvent('datagrid:load', { bubbles: true }));
    };

    const start = (grid, write) => {
        const current = busy.get(grid);
        if (current?.write) return null; // never interrupt or repeat a save
        current?.controller.abort();
        const job = { write, controller: new AbortController() };
        busy.set(grid, job);
        grid.setAttribute('aria-busy', 'true');
        return job;
    };

    const visit = async (grid, href, used) => {
        const job = start(grid, false);
        if (!job) return;
        const url = merge(grid, href);
        try {
            const { response, page } = await request(url, { signal: job.controller.signal });
            const fresh = page.getElementById(grid.id);
            if (!response.ok || !fresh) throw new Error('Grid not found in response');
            if (busy.get(grid) !== job) return;
            remember(url, 'pushState');
            swap(grid, fresh, used);
        } catch {
            if (busy.get(grid) === job) location.assign(url); // fall back to a normal page load
        }
    };

    const fail = (grid) => {
        busy.delete(grid);
        grid.removeAttribute('aria-busy');
        grid.querySelectorAll('.dg-message').forEach((message) => message.remove());
        const message = document.createElement('p');
        message.className = 'dg-message dg-message-error';
        message.setAttribute('role', 'alert');
        message.textContent = grid.dataset.dgFailed ?? '';
        grid.prepend(message);
        message.scrollIntoView({ block: 'nearest' });
    };

    const save = async (grid, form, button) => {
        const job = start(grid, true);
        if (!job) return;
        try {
            const { response, page } = await request(merge(grid, form.action), { method: 'POST', body: new FormData(form, button) });
            const fresh = page.getElementById(grid.id);
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            if (!fresh) return location.assign(response.url); // for example, a login page
            if (response.redirected) remember(response.url, 'pushState');
            swap(grid, fresh);
        } catch {
            fail(grid); // it may have been saved: do not send it again
        }
    };

    const confirmed = (grid, question, action) => {
        if (!window.HTMLDialogElement?.prototype.showModal) return Promise.resolve(confirm(question));

        const button = (text, value, className) => {
            const element = document.createElement('button');
            Object.assign(element, { textContent: text, value, className });
            return element;
        };
        const dialog = document.createElement('dialog');
        const text = document.createElement('p');
        const choices = document.createElement('form');
        dialog.className = 'dg-dialog';
        text.id = `${grid.id}-confirm`;
        text.textContent = question;
        dialog.setAttribute('aria-labelledby', text.id);
        choices.method = 'dialog';
        choices.append(
            button(grid.dataset.dgCancel ?? 'Cancel', 'no', 'dg-button'),
            button(action, 'yes', 'dg-button dg-danger-solid'),
        );
        dialog.append(text, choices);
        grid.append(dialog);

        return new Promise((resolve) => {
            dialog.addEventListener('close', () => {
                dialog.remove();
                resolve(dialog.returnValue === 'yes');
            });
            dialog.showModal();
        });
    };

    // Ticked rows: a count, a "select all" checkbox, and buttons that wait for a selection.
    const ticks = (grid) => [...grid.querySelectorAll('td.dg-select input')];

    const count = (grid) => {
        const form = grid.querySelector('.dg-selection');
        if (!form) return;
        const rows = ticks(grid);
        const chosen = rows.filter((tick) => tick.checked).length;
        const label = form.querySelector('[data-dg-count]');
        const all = grid.querySelector('th.dg-select input');
        label.hidden = false;
        label.textContent = label.dataset.dgCount.replace('%d', chosen);
        form.querySelectorAll('button').forEach((button) => { button.disabled = chosen === 0; });
        all.disabled = rows.length === 0;
        all.checked = chosen > 0 && chosen === rows.length;
        all.indeterminate = chosen > 0 && chosen < rows.length;
    };

    const prepare = (grid) => {
        const cell = grid.querySelector('[data-dg-select-all]');
        if (cell && !cell.querySelector('input')) {
            const all = Object.assign(document.createElement('input'), { type: 'checkbox', autocomplete: 'off' });
            all.setAttribute('aria-label', cell.dataset.dgSelectAll);
            cell.replaceChildren(all);
        }
        count(grid);
    };

    document.addEventListener('change', (event) => {
        const box = event.target.closest?.(`${GRID} .dg-select input`);
        if (!box) return;
        const grid = box.closest(GRID);
        if (box.closest('th')) ticks(grid).forEach((tick) => { tick.checked = box.checked; });
        count(grid);
    });

    document.addEventListener('datagrid:load', (event) => prepare(event.target));
    window.addEventListener('pageshow', () => document.querySelectorAll(GRID).forEach(prepare));
    document.querySelectorAll(GRID).forEach(prepare);

    document.addEventListener('click', (event) => {
        const link = event.target.closest?.(`${GRID} a[data-dg-link]`);
        if (!link || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        visit(link.closest(GRID), link.href, link); // Safari does not focus a link when it is clicked
    });

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        const grid = form.closest(GRID);
        if (!grid || event.defaultPrevented) return;

        if (form.matches('.dg-search')) {
            event.preventDefault();
            const url = new URL(form.action);
            const params = [...new FormData(form)].filter(([key, value]) => value !== '' || !owns(nameOf(grid), key));
            url.search = new URLSearchParams(params);
            visit(grid, url.href);
        } else if (form.matches('.dg-form, [data-dg-confirm]')) {
            event.preventDefault();
            const question = form.dataset.dgConfirm;
            if (!question || await confirmed(grid, question, form.querySelector('[type=submit]').textContent)) save(grid, form);
        } else if (event.submitter?.matches('.dg-selection [data-dg-confirm]')) { // exports are left to the browser
            event.preventDefault();
            const button = event.submitter;
            const question = button.dataset.dgConfirm.replace('%d', ticks(grid).filter((tick) => tick.checked).length);
            if (await confirmed(grid, question, button.textContent)) save(grid, form, button);
        }
    });

    window.addEventListener('popstate', async () => {
        if (shown === location.pathname + location.search) return; // only the #hash changed
        shown = location.pathname + location.search;
        const target = shown;
        try {
            const { response, page } = await request(location.href);
            if (shown !== target) return;
            const pairs = [...document.querySelectorAll(GRID)].map((grid) => [grid, page.getElementById(grid.id)]);
            if (!response.ok || pairs.some(([, fresh]) => !fresh)) throw new Error('Grid not found in response');
            pairs.forEach(([grid, fresh]) => {
                busy.get(grid)?.controller.abort();
                busy.delete(grid);
                grid.replaceWith(fresh);
                fresh.dispatchEvent(new CustomEvent('datagrid:load', { bubbles: true }));
            });
        } catch {
            location.reload();
        }
    });

    if (withoutNotices(location.href) !== location.href) remember(location.href, 'replaceState');
})();
