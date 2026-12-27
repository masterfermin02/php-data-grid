import { expect, grid, mark, phpError, row, sameDocument, test } from './app.js';

const footer = (page, id) => grid(page, id).locator('.dg-footer');
const panel = (page, id) => grid(page, id).locator('.dg-filters');
const apply = (page, id) => panel(page, id).getByRole('button', { name: 'Aplicar filtros' });

for (const javaScriptEnabled of [true, false]) {
    test.describe(javaScriptEnabled ? 'With JavaScript' : 'Without JavaScript', () => {
        test.use({ javaScriptEnabled });

        test('combines filters, keeps them while moving around, and clears them', async ({ page, rows }) => {
            await page.goto('/');
            await panel(page).locator('summary').click();
            await panel(page).getByLabel('Categoría').selectOption('hogar');
            await panel(page).getByLabel('Activo').selectOption('1');
            await apply(page).click();

            const [{ n }] = rows("SELECT COUNT(*) AS n FROM products WHERE category = 'hogar' AND active = 1");
            await expect(footer(page)).toContainText(`de ${n}`);
            await expect(panel(page).locator('summary')).toHaveText('Filtros (2)');
            await expect(panel(page).getByLabel('Categoría')).toHaveValue('hogar');

            await grid(page).getByRole('link', { name: 'Siguiente' }).click();
            await expect(footer(page)).toContainText('9–');
            await grid(page).getByRole('link', { name: 'Precio' }).click();
            await expect(grid(page).getByRole('columnheader', { name: 'Precio' })).toHaveAttribute('aria-sort', 'ascending');
            await expect(footer(page)).toContainText(`de ${n}`);

            await grid(page).getByRole('searchbox').fill('Lámpara');
            await grid(page).getByRole('button', { name: 'Buscar' }).click();
            await expect(grid(page).locator('tbody tr').first()).toContainText('Lámpara');
            await expect(panel(page).getByLabel('Categoría')).toHaveValue('hogar');

            await panel(page).getByRole('link', { name: 'Quitar filtros' }).click();
            await expect(panel(page).locator('summary')).toHaveText('Filtros');
            await expect(grid(page).getByRole('searchbox')).toHaveValue('Lámpara');
        });
    });
}

test('price and date ranges include both ends', async ({ page, rows }) => {
    const [{ price, available_at: day }] = rows('SELECT price, available_at FROM products WHERE id = 5');
    await page.goto('/');
    await mark(page);
    await panel(page).locator('summary').click();
    const prices = panel(page).getByRole('group', { name: 'Precio' });
    await prices.getByLabel('Desde').fill(String(price));
    await prices.getByLabel('Hasta').fill(String(price));
    const dates = panel(page).getByRole('group', { name: 'Disponible' });
    await dates.getByLabel('Desde').fill(day);
    await dates.getByLabel('Hasta').fill(day);
    await dates.getByLabel('Hasta').press('Enter');
    await expect(grid(page).locator('tbody tr')).toHaveCount(1);
    await expect(row(page, 'Lámpara 5')).toBeVisible();
    expect(await sameDocument(page)).toBe(true);
    expect(page.url()).not.toMatch(/=(&|$)/);
});

test('arrays filter by text, and exports follow the filters', async ({ page }) => {
    await page.goto('/?extensions[filter][version][is]=zzz');
    await expect(grid(page, 'extensions').getByText('No se encontraron registros.')).toBeVisible();
    const items = await (await page.request.get('/?products[export]=json&products[filter][category][is]=ropa')).json();
    expect(items.length).toBeGreaterThan(0);
    for (const item of items) expect(item.category).toBe('ropa');
});

test('filters from the URL never run as SQL or HTML, nor reach other columns', async ({ page }) => {
    const count = async (query) => {
        const response = await page.request.get(`/?${query}`);
        const body = await response.text();
        expect(response.status(), query).toBe(200);
        expect(body, query).not.toMatch(phpError);
        expect(body, query).not.toContain('<b>x');
        return body.match(/id="dg-products"[\s\S]*?dg-footer"><span>[^<]* de (\d+)/)?.[1];
    };
    for (const value of ["' OR 1=1 --", '1; DROP TABLE products', '"><b>x</b>', '%00', '%FF', '1e999']) {
        const text = value.startsWith('%') ? value : encodeURIComponent(value);
        for (const column of ['category', 'active', 'price', 'available_at', 'notes', 'id', 'x) OR (1=1']) {
            for (const part of ['is', 'from', 'to', 'sql']) {
                expect(await count(`products[filter][${encodeURIComponent(column)}][${part}]=${text}`), `${column} ${part} ${value}`).toBe('51');
            }
        }
        await count(`extensions[filter][version][is]=${text}`);
    }
    for (const query of ['products[filter]=x', 'products[filter][]=x', 'products[filter][category]=x', 'products[filter][category][is][]=ropa']) {
        expect(await count(query), query).toBe('51');
    }
});
