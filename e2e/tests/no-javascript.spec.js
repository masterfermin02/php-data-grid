import { expect, grid, row, test } from './app.js';

test.beforeEach(async ({ page }) => {
    await page.goto('/');
});

test('sorts, paginates and searches with plain links and forms', async ({ page }) => {
    await grid(page).getByRole('link', { name: 'Precio' }).click();
    await expect(grid(page).getByRole('columnheader', { name: 'Precio' })).toHaveAttribute('aria-sort', 'ascending');
    await grid(page).getByRole('link', { name: 'Siguiente' }).click();
    await expect(grid(page).locator('.dg-footer')).toContainText('9–16 de 51');

    await grid(page, 'orders').getByRole('link', { name: '2', exact: true }).click();
    await expect(grid(page, 'orders').locator('.dg-footer')).toContainText('9–16 de 30');
    await expect(grid(page).locator('.dg-footer')).toContainText('9–16 de 51');

    await grid(page).getByRole('searchbox').fill('_');
    await grid(page).getByRole('button', { name: 'Buscar' }).click();
    await expect(grid(page).locator('tbody tr')).toHaveCount(1);
    await expect(grid(page).getByRole('columnheader', { name: 'Precio' })).toHaveAttribute('aria-sort', 'ascending');
    await expect(grid(page, 'orders').locator('.dg-footer')).toContainText('9–16 de 30');
});

test('creates, fixes an error, edits and deletes', async ({ page, rows }) => {
    await grid(page).getByRole('link', { name: 'Agregar' }).click();
    await page.getByLabel('Nombre').fill('   ');
    await page.getByLabel('Categoría').selectOption('hogar');
    await page.getByLabel('Precio').fill('9');
    await page.getByRole('button', { name: 'Guardar' }).click();
    await expect(grid(page).getByRole('alert')).toHaveText('Revisa los campos marcados.');
    await expect(page.getByLabel('Categoría')).toHaveValue('hogar');

    await page.getByLabel('Nombre').fill('Sin script');
    await page.getByRole('button', { name: 'Guardar' }).click();
    await expect(grid(page).getByRole('status')).toHaveText('Cambios guardados.');
    expect(rows('SELECT name, active FROM products WHERE id = 52')).toEqual([{ name: 'Sin script', active: 0 }]);

    await grid(page).getByRole('searchbox').fill('Sin script');
    await grid(page).getByRole('button', { name: 'Buscar' }).click();
    await row(page, 'Sin script').getByRole('link', { name: 'Editar' }).click();
    await page.getByLabel('Activo').check();
    await page.getByRole('button', { name: 'Guardar' }).click();
    await expect(row(page, 'Sin script')).toContainText('Sí');

    await row(page, 'Sin script').getByRole('button', { name: 'Eliminar' }).click();
    await expect(grid(page).getByRole('status')).toHaveText('Registro eliminado.');
    expect(rows('SELECT * FROM products WHERE id = 52')).toEqual([]);
});

test('reloading after a save does not send it again', async ({ page, rows }) => {
    await grid(page).getByRole('link', { name: 'Agregar' }).click();
    await page.getByLabel('Nombre').fill('Una sola vez');
    await page.getByLabel('Categoría').selectOption('hogar');
    await page.getByLabel('Precio').fill('9');
    await page.getByRole('button', { name: 'Guardar' }).click();
    await expect(grid(page).getByRole('status')).toBeVisible(); // reloading during the redirect fails
    await page.reload();
    expect(rows("SELECT COUNT(*) AS n FROM products WHERE name = 'Una sola vez'")).toEqual([{ n: 1 }]);
});

test('exports', async ({ page }) => {
    const [download] = await Promise.all([page.waitForEvent('download'), grid(page).getByRole('link', { name: 'Exportar JSON' }).click()]);
    expect(download.suggestedFilename()).toBe('products.json');
});
