import { expect, grid, row, test } from './app.js';

const form = (page) => page.locator('.dg-form');

for (const javaScriptEnabled of [true, false]) {
    test.describe(javaScriptEnabled ? 'With JavaScript' : 'Without JavaScript', () => {
        test.use({ javaScriptEnabled });

        test('shows, sorts, searches and chooses the supplier by name', async ({ page, rows }) => {
            await page.goto('/');
            await expect(row(page, 'Café molido 1').first()).toContainText('Hilos del Sur');

            await grid(page).getByRole('link', { name: 'Proveedor' }).click();
            await grid(page).getByRole('link', { name: 'Proveedor' }).click();
            await expect(grid(page).getByRole('columnheader', { name: 'Proveedor' })).toHaveAttribute('aria-sort', 'descending');
            await expect(grid(page).locator('tbody tr').first()).toContainText('Hilos del Sur');

            await grid(page).getByRole('searchbox').fill('brisa');
            await grid(page).getByRole('button', { name: 'Buscar' }).click();
            await expect(grid(page).locator('.dg-footer')).toContainText('de 16');

            const first = grid(page).locator('tbody tr').first();
            const id = Number(await first.locator('td.dg-number').first().innerText());
            await first.getByRole('link', { name: 'Editar' }).click();
            await expect(form(page).getByLabel('Proveedor').locator('option')).toHaveText(['Elige…', 'Andes & Cía', 'Casa Brisa', 'Hilos del Sur']);
            await form(page).getByLabel('Proveedor').selectOption({ label: 'Andes & Cía' });
            await page.getByRole('button', { name: 'Guardar' }).click();
            await expect(grid(page).locator('.dg-footer')).toContainText('de 15');
            expect(rows('SELECT supplier_id FROM products WHERE id = ?', id)).toEqual([{ supplier_id: 3 }]);
        });
    });
}

test('a supplier of another store is never shown, offered or accepted', async ({ page, rows }) => {
    await page.goto('/?products[new]=1');
    expect(await page.content()).not.toContain('Ajeno');
    const token = await page.locator('.dg-form input[name="products[token]"]').inputValue();
    for (const id of ['4', '99', '1 OR 1=1', '01']) {
        const response = await page.request.post('/', {
            form: { 'products[action]': 'update', 'products[key]': '1', 'products[token]': token, 'products[data][supplier_id]': id },
        });
        expect(await response.text(), id).toContain('Revisa los campos marcados.');
    }
    expect(rows('SELECT supplier_id FROM products WHERE id = 1')).toEqual([{ supplier_id: 1 }]);
    await page.goto('/?products[q]=Ajeno');
    await expect(grid(page).getByText('No se encontraron registros.')).toBeVisible();
});

test('exports carry the name', async ({ page }) => {
    const items = await (await page.request.get('/?products[export]=json&products[sort]=id')).json();
    expect(items[0].supplier_id).toBe('Hilos del Sur');
});
