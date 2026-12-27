import http from 'node:http';
import { expect, grid, phpError, row, test } from './app.js';

const SQL = ["' OR 1=1 --", "1; DROP TABLE products", "1' UNION SELECT * FROM orders --", 'id); DELETE FROM products; --', '1 OR 1=1'];
const XSS = ['<script>window.__pwned=1</script>', '"><img src=x onerror="window.__pwned=1">', "' autofocus onfocus='window.__pwned=1", 'javascript:window.__pwned=1'];

const pwned = (page) => page.evaluate(() => '__pwned' in window);
const everything = (rows) => ({ products: rows('SELECT * FROM products'), orders: rows('SELECT * FROM orders') });

/** Sends what a browser never would. page.request shares the page's session cookie. */
const forge = (page, id, fields, url = '/') => page.request.post(url, {
    maxRedirects: 0,
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    data: new URLSearchParams(Object.entries(fields).map(([key, value]) => [key.startsWith('[') ? `${id}${key}` : `${id}[${key}]`, value])).toString(),
});
const token = async (page) => {
    await page.goto('/?products[new]=1');
    return page.locator('.dg-form input[name="products[token]"]').inputValue();
};

test('SQL in the URL changes no data and breaks no page', async ({ page, rows }) => {
    const before = everything(rows);
    for (const attack of SQL) {
        for (const name of ['q', 'sort', 'dir', 'page', 'edit', 'export']) {
            const response = await page.request.get(`/?products[${name}]=${encodeURIComponent(attack)}`);
            const body = await response.text();
            expect(response.status(), `${name}=${attack}`).toBe(200);
            expect(body, `${name}=${attack}`).not.toMatch(phpError);
            expect(body, `${name}=${attack}`).not.toMatch(/SQLSTATE|syntax error/i);
            if (name === 'q') expect(body).toContain('No se encontraron registros.');
            if (name === 'edit') expect(body).not.toContain('class="dg-form"');
        }
    }
    expect(everything(rows)).toEqual(before);
});

test('SQL in forms is stored as text or rejected', async ({ page, rows }) => {
    const valid = await token(page);
    const before = everything(rows);
    for (const attack of SQL) {
        await forge(page, 'products', { action: 'delete', key: attack, token: valid });
        await forge(page, 'products', { action: 'update', key: attack, token: valid, '[data][name]': 'x' });
    }
    expect(everything(rows)).toEqual(before);

    await forge(page, 'products', { action: 'update', key: '1', token: valid, '[data][name]': SQL[1], "[data][name = 'x' --]": 'y' });
    expect(rows('SELECT name FROM products WHERE id = 1')).toEqual([{ name: SQL[1] }]);
    expect(rows('SELECT COUNT(*) AS n FROM products')).toEqual([{ n: 51 }]);
});

test('stored HTML shows as text in the table and the form', async ({ page }) => {
    for (const attack of XSS) {
        await page.goto('/?products[new]=1');
        await page.locator('.dg-form').getByLabel('Nombre').fill(attack);
        await page.locator('.dg-form').getByLabel('Notas').fill(`</textarea>${attack}`);
        await page.locator('.dg-form').getByLabel('Categoría').selectOption('hogar');
        await page.locator('.dg-form').getByLabel('Precio').fill('1');
        await page.getByRole('button', { name: 'Guardar' }).click();
        await expect(grid(page).getByRole('status')).toBeVisible();
    }
    await page.goto('/?products[sort]=id&products[dir]=desc');
    for (const attack of XSS) await expect(row(page, attack).first()).toBeVisible();
    for (const id of [52, 53, 54, 55]) {
        await page.goto(`/?products[edit]=${id}`);
        await expect(page.locator('.dg-form').getByLabel('Nombre')).toHaveValue(XSS[id - 52]);
        await expect(page.locator('.dg-form').getByLabel('Notas')).toHaveValue(`</textarea>${XSS[id - 52]}`);
    }
    expect(await pwned(page)).toBe(false);
});

test('HTML in the URL never runs, even after a JavaScript update', async ({ page }) => {
    for (const attack of XSS) {
        const value = encodeURIComponent(attack);
        for (const url of [`/?products[q]=${value}`, `/?tab=${value}`, `/?${value}=1`, `/?products[sort]=${value}&products[notice]=${value}`, `/?x[${value}]=1`]) {
            await page.goto(url);
            await grid(page, 'orders').getByRole('link', { name: 'Cliente' }).click();
            await expect(grid(page, 'orders').getByRole('columnheader', { name: 'Cliente' })).toHaveAttribute('aria-sort', 'ascending');
            expect(await pwned(page), url).toBe(false);
        }
    }
});

test('CSRF: nothing is written without the token of this session', async ({ page, browser, app, rows }) => {
    const valid = await token(page);
    const before = everything(rows);
    const other = await browser.newContext({ baseURL: app.url });
    const stolen = await token(await other.newPage());
    await other.close();
    expect(stolen).not.toBe(valid);

    for (const bad of ['', 'x', stolen, valid.toUpperCase() + '0', '0']) {
        for (const fields of [{ action: 'delete', key: '1' }, { action: 'update', key: '1', '[data][name]': 'x' }, { action: 'create', '[data][name]': 'x' }]) {
            const response = await forge(page, 'products', { ...fields, token: bad });
            expect(response.status()).toBe(200);
            expect(await response.text()).toContain('El formulario expiró.');
        }
    }
    await forge(page, 'products', { action: 'delete', key: '1' }); // no token at all
    await forge(page, 'products', { action: 'delete', key: '1', '[token][]': valid });
    await page.request.get(`/?products[action]=delete&products[key]=1&products[token]=${valid}`);
    expect(everything(rows)).toEqual(before);
});

test('only editable columns are written', async ({ page, rows }) => {
    const valid = await token(page);
    await forge(page, 'orders', {
        action: 'update', key: '1', token: valid,
        '[data][customer]': 'Permitido', '[data][store_id]': '2', '[data][total]': '0', '[data][id]': '999', '[data][created_at]': '2000-01-01',
    });
    const [order] = rows('SELECT * FROM orders WHERE id = 1');
    expect(order).toMatchObject({ customer: 'Permitido', store_id: 1, total: 15 });
    expect(order.created_at).not.toBe('2000-01-01');
});

test('orders of another store cannot be seen, edited or deleted', async ({ page, rows }) => {
    const valid = await token(page);
    const [foreign] = rows("SELECT * FROM orders WHERE store_id = 2 AND status = 'draft' LIMIT 1");
    const before = everything(rows);

    await page.goto(`/?orders[edit]=${foreign.id}`);
    await expect(page.locator('.dg-form')).toHaveCount(0);
    await page.goto(`/?orders[q]=${foreign.email}`);
    await expect(grid(page, 'orders').getByText('No se encontraron registros.')).toBeVisible();

    for (const action of ['update', 'delete']) {
        const response = await forge(page, 'orders', { action, key: String(foreign.id), token: valid, '[data][customer]': 'x' });
        expect(await response.text()).toContain('No puedes hacer eso con este registro.');
    }
    expect(everything(rows)).toEqual(before);
});

test('row rules hold against forged requests', async ({ page, rows }) => {
    const valid = await token(page);
    const [paid] = rows("SELECT id FROM orders WHERE store_id = 1 AND status = 'paid' LIMIT 1");
    const before = everything(rows);
    await page.goto(`/?orders[edit]=${paid.id}`);
    await expect(page.locator('.dg-form')).toHaveCount(0);
    await forge(page, 'orders', { action: 'update', key: String(paid.id), token: valid, '[data][status]': 'draft' });
    await forge(page, 'orders', { action: 'delete', key: String(paid.id), token: valid });
    await forge(page, 'orders', { action: 'create', token: valid, '[data][customer]': 'x', '[data][status]': 'draft' });
    await forge(page, 'extensions', { action: 'delete', key: 'pdo', token: valid });
    expect(everything(rows)).toEqual(before);
});

test('impossible values are rejected on the server', async ({ page, rows }) => {
    const valid = await token(page);
    const before = everything(rows);
    for (const [field, value] of [['category', 'admin'], ['price', '1e999x'], ['price', 'abc'], ['active', '2'], ['available_at', '2026-02-31'], ['name', '']]) {
        const response = await forge(page, 'products', { action: 'update', key: '1', token: valid, [`[data][${field}]`]: value });
        expect(await response.text(), `${field}=${value}`).toContain('Revisa los campos marcados.');
    }
    expect(everything(rows)).toEqual(before);
});

test('malformed parameters cause no errors', async ({ page, rows }) => {
    const valid = await token(page);
    const before = everything(rows);
    const queries = [
        'products=x', 'products[]=x', 'products[q][]=x', 'products[sort][a][b]=x', 'products[page]=-1', 'products[page]=99999999999999999999',
        'products[page]=1e9', 'products[q]=%00', 'products[q]=%FF%FE', 'products[edit]=%00', 'products[edit][]=1', 'products[export]=php',
        `products[q]=${'a'.repeat(4000)}`, 'products[%FF]=1', '%FF=1',
    ];
    for (const query of queries) {
        const response = await page.request.get(`/?${query}`);
        expect(response.status(), query.slice(0, 60)).toBe(200);
        expect(await response.text(), query.slice(0, 60)).not.toMatch(phpError);
    }
    for (const data of ['products=x', `products[token]=${valid}`, `products[token]=${valid}&products[action][]=delete`, `products[token]=${valid}&products[action]=delete&products[key][]=1`,
        `products[token]=${valid}&products[action]=update&products[key]=1&products[data]=x`, `products[token]=${valid}&products[action]=create&products[data][name][]=x`]) {
        const response = await page.request.post('/', { data, maxRedirects: 0, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } });
        expect([200, 303], data).toContain(response.status());
        expect(await response.text(), data).not.toMatch(phpError);
    }
    expect(everything(rows)).toEqual(before);
});

test('exports neutralise formulas and leak no hidden columns', async ({ page }) => {
    const valid = await token(page);
    const formulas = ['=HYPERLINK("http://evil.test")', '+1+1', '-1+1', '@SUM(A1)'];
    for (const name of formulas) await forge(page, 'products', { action: 'create', token: valid, '[data][name]': name, '[data][category]': 'hogar', '[data][price]': '1' });
    const response = await page.request.get('/?products[export]=csv');
    const csv = await response.text();
    expect(response.headers()['x-content-type-options']).toBe('nosniff');
    expect(csv).not.toMatch(/(^|,)"?[=+@]/m);
    expect(csv).not.toMatch(/(^|,)"?-(?![\d.]+"?(,|$))/m);
    for (const name of formulas) expect(csv).toContain(`'${name.replaceAll('"', '""')}`);
    expect(csv).not.toContain('Debe verse como texto');
    expect(await (await page.request.get('/?products[export]=json')).json()).not.toContainEqual(expect.objectContaining({ notes: expect.anything() }));
    expect((await page.request.get('/?orders[export]=csv')).headers()['content-type']).toContain('text/html');
});

test('the path cannot redirect to another site or inject headers', async ({ page, app }) => {
    const valid = await token(page);
    const cookie = (await page.context().cookies()).map((c) => `${c.name}=${c.value}`).join('; ');
    const send = (path, method, body) => new Promise((done, fail) => { // fetch would tidy the path up
        const request = http.request({ host: '127.0.0.1', port: app.port, path, method, headers: { Cookie: cookie, 'Content-Type': 'application/x-www-form-urlencoded' } }, (response) => {
            let text = '';
            response.on('data', (chunk) => { text += chunk; }).on('end', () => done({ status: response.statusCode, headers: response.headers, text }));
        });
        request.on('error', fail).end(body);
    });

    for (const path of ['//evil', '///evil', '/\\evil', '/%0d%0aX-Evil:%201']) {
        const get = await send(path, 'GET');
        expect(get.status, path).toBe(200);
        expect(get.text, path).not.toMatch(/(href|action)="(\/\/|\/\\|https?:)/);
        const post = await send(path, 'POST', `products[action]=update&products[key]=1&products[token]=${valid}&products[data][name]=ok`);
        expect(post.status, path).toBe(303);
        expect(post.headers.location, path).toMatch(/^\/(?![/\\])/);
        expect(post.headers['x-evil'], path).toBeUndefined();
    }
});
