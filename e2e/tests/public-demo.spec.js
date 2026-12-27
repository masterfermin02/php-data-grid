import { utimesSync } from 'node:fs';
import { expect, grid, row, test } from './app.js';

test.use({ publicDemo: true });

const add = async (page, name) => {
    await page.goto('/?products[new]=1');
    const form = grid(page).locator('.dg-form');
    await form.locator('[name="products[data][name]"]').fill(name);
    await form.locator('[name="products[data][category]"]').selectOption('hogar');
    await form.locator('[name="products[data][price]"]').fill('5');
    await form.locator('button[type=submit]').click();
    await expect(grid(page).getByRole('status')).toBeVisible();
};
const find = (page, name) => page.goto(`/?products[q]=${name}`);

test('a visitor\'s changes are private and can be reset', async ({ page, browser, baseURL, rows }) => {
    const other = await (await browser.newContext({ baseURL })).newPage();
    await other.goto('/');
    await add(page, 'Privado');

    await find(page, 'Privado');
    await expect(row(page, 'Privado')).toHaveCount(1);
    await find(other, 'Privado');
    await expect(row(other, 'Privado')).toHaveCount(0);
    expect(rows("SELECT * FROM products WHERE name = 'Privado'")).toEqual([]);

    await page.getByRole('button', { name: 'Volver a los datos iniciales' }).click();
    await find(page, 'Privado');
    await expect(row(page, 'Privado')).toHaveCount(0);
    await other.context().close();
});

test('new sample data replaces older copies', async ({ page, app }) => {
    await page.goto('/');
    await add(page, 'Antiguo');
    await find(page, 'Antiguo');
    await expect(row(page, 'Antiguo')).toHaveCount(1);

    const later = new Date(Date.now() + 5_000);
    utimesSync(app.db, later, later);
    await find(page, 'Antiguo');
    await expect(row(page, 'Antiguo')).toHaveCount(0);
});

test('proxies must not store or rewrite the page', async ({ request }) => {
    const response = await request.get('/');
    expect(response.headers()['cache-control']).toBe('private, no-store, no-transform');
});
