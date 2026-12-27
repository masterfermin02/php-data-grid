import { readFileSync } from 'node:fs';
import { expect, grid, mark, sameDocument, test } from './app.js';

const tick = (page, id, name = 'products') => grid(page, name).getByRole('checkbox', { name: `Seleccionar ${id}`, exact: true });
const bar = (page, name) => grid(page, name).locator('.dg-selection');
const button = (page, text, name) => bar(page, name).getByRole('button', { name: text });

test('selects the page, counts, asks and deletes without reloading', async ({ page, rows }) => {
    await page.goto('/');
    await mark(page);
    await expect(button(page, 'Eliminar seleccionados')).toBeDisabled();
    const all = grid(page).getByRole('checkbox', { name: 'Seleccionar todas las filas de esta página' });
    await all.check();
    await expect(bar(page)).toContainText('Seleccionados: 8');
    await tick(page, 1).uncheck();
    await expect(bar(page)).toContainText('Seleccionados: 7');
    expect(await all.evaluate((box) => box.indeterminate)).toBe(true);

    await button(page, 'Eliminar seleccionados').click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('(7)');
    await dialog.getByRole('button', { name: 'Cancelar' }).click();
    expect(rows('SELECT COUNT(*) AS n FROM products')).toEqual([{ n: 51 }]);

    await button(page, 'Eliminar seleccionados').click();
    await dialog.getByRole('button', { name: 'Eliminar seleccionados' }).click();
    await expect(grid(page).locator('.dg-message')).toHaveText('Registros eliminados: 7.');
    await expect(bar(page)).toContainText('Seleccionados: 0');
    await expect(grid(page).locator('.dg-footer')).toContainText('de 44');
    expect(await sameDocument(page)).toBe(true);
    expect(page.url()).not.toContain('notice');
    expect(rows('SELECT id FROM products WHERE id < 10')).toEqual([{ id: 1 }, { id: 9 }]);

    // The new content works too.
    await all.check();
    await expect(bar(page)).toContainText('Seleccionados: 8');
});

test('exports the selected rows and stays on the page', async ({ page }) => {
    await page.goto('/');
    await mark(page);
    await tick(page, 2).check();
    await tick(page, 5).check();
    const [download] = await Promise.all([page.waitForEvent('download'), button(page, 'Exportar seleccionados a CSV').click()]);
    expect(download.suggestedFilename()).toBe('products.csv');
    const lines = readFileSync(await download.path(), 'utf8').trim().split('\n');
    expect(lines).toHaveLength(3);
    expect(lines[1]).toContain('Taza de barro 2');
    expect(lines[2]).toContain('Lámpara 5');
    expect(await sameDocument(page)).toBe(true);
});

test('only drafts can be selected in orders', async ({ page }) => {
    await page.goto('/');
    const orders = grid(page, 'orders').locator('tbody tr');
    for (const order of await orders.all()) {
        await expect(order.getByRole('checkbox')).toHaveCount((await order.innerText()).includes('Borrador') ? 1 : 0);
    }
});

test.describe('Without JavaScript', () => {
    test.use({ javaScriptEnabled: false });

    test('deletes, exports, and says when nothing is selected', async ({ page, rows }) => {
        await page.goto('/?products[filter][category][is]=hogar');
        await button(page, 'Eliminar seleccionados').click();
        await expect(grid(page).getByRole('alert')).toHaveText('Selecciona al menos un registro.');

        await tick(page, 2).check();
        await tick(page, 5).check();
        const [download] = await Promise.all([page.waitForEvent('download'), button(page, 'Exportar seleccionados a JSON').click()]);
        expect(JSON.parse(readFileSync(await download.path(), 'utf8')).map((item) => item.id)).toEqual([2, 5]);

        await button(page, 'Eliminar seleccionados').click();
        await expect(grid(page).locator('.dg-message')).toHaveText('Registros eliminados: 2.');
        await expect(tick(page, 2)).toHaveCount(0);
        await expect(grid(page).locator('.dg-filters summary')).toHaveText('Filtros (1)');
        expect(rows('SELECT id FROM products WHERE id IN (1, 2, 5)')).toEqual([{ id: 1 }]);
    });
});

test('forged selections respect the token, the scope and the rule of each row', async ({ page, rows }) => {
    await page.goto('/?products[new]=1');
    const token = await page.locator('.dg-form input[name="products[token]"]').inputValue();
    const [foreign] = rows("SELECT id FROM orders WHERE store_id = 2 AND status = 'draft' LIMIT 1");
    const [paid] = rows("SELECT id FROM orders WHERE store_id = 1 AND status = 'paid' LIMIT 1");
    const [draft] = rows("SELECT id FROM orders WHERE store_id = 1 AND status = 'draft' LIMIT 1");
    const send = async (name, keys, action = 'delete-selected', valid = token) => {
        const body = new URLSearchParams([[`${name}[action]`, action], [`${name}[token]`, valid], ...keys.map((key) => [`${name}[keys][]`, String(key)])]);
        return page.request.post('/', { data: body.toString(), maxRedirects: 0, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } });
    };
    const count = () => rows('SELECT (SELECT COUNT(*) FROM orders) AS orders, (SELECT COUNT(*) FROM products) AS products')[0];

    expect(await (await send('products', [1, 2], 'delete-selected', 'x')).text()).toContain('El formulario expiró.');
    expect(await (await send('orders', [foreign.id, paid.id, '1 OR 1=1', "' OR ''='"])).text()).toContain('No puedes hacer eso con este registro.');
    expect((await send('orders', [paid.id], 'export-csv')).headers()['content-type']).toContain('text/html');
    expect((await send('extensions', ['pdo'])).status()).toBe(200);
    expect(count()).toEqual({ orders: 60, products: 51 });

    const mixed = await send('orders', [foreign.id, paid.id, draft.id]);
    expect(mixed.status()).toBe(303);
    expect(mixed.headers().location).toContain('deleted-1-2');
    expect(count()).toEqual({ orders: 59, products: 51 });
    expect(rows('SELECT id FROM orders WHERE id = ?', draft.id)).toEqual([]);
});
