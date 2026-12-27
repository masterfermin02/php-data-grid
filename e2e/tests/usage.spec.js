import { readFileSync } from 'node:fs';
import { expect, grid, mark, row, sameDocument, test } from './app.js';

test.describe('With JavaScript', () => {
    test.beforeEach(async ({ page }) => {
        await page.goto('/');
        await mark(page);
    });

    test('loads no jQuery or external files, and buttons are text only', async ({ page, app }) => {
        const requests = [];
        page.on('request', (request) => requests.push(request.url()));
        await page.reload();
        await page.waitForLoadState('networkidle');

        expect(requests.filter((url) => !url.startsWith(app.url))).toEqual([]);
        expect(await page.evaluate(() => 'jQuery' in window || '$' in window)).toBe(false);

        const buttons = page.locator('.dg :is(button, .dg-button):visible');
        expect(await buttons.count()).toBeGreaterThan(10);
        await expect(page.locator('.dg :is(button, .dg-button) :is(svg, img, i)')).toHaveCount(0);
        for (const text of await buttons.allInnerTexts()) expect(text).toMatch(/^[\p{L}][\p{L} ]+$/u);
    });

    test('sorts without reloading and keeps focus on the column', async ({ page }) => {
        const heading = grid(page).getByRole('columnheader', { name: 'Precio' });
        await heading.getByRole('link').click();
        await expect(heading).toHaveAttribute('aria-sort', 'ascending');
        await expect(heading.getByRole('link')).toBeFocused();
        await heading.getByRole('link').click();
        await expect(heading).toHaveAttribute('aria-sort', 'descending');

        const prices = (await grid(page).locator('tbody tr td:nth-child(4)').allInnerTexts()).map((p) => Number(p.replace(/[$,]/g, '')));
        expect(prices).toEqual([...prices].sort((a, b) => b - a));
        expect(await sameDocument(page)).toBe(true);
    });

    test('each grid keeps its state when another changes, also after a reload', async ({ page }) => {
        await grid(page).getByRole('link', { name: '3', exact: true }).click();
        await expect(grid(page).locator('.dg-footer')).toContainText('17–24 de 51');
        await grid(page, 'orders').getByRole('link', { name: 'Cliente' }).click();
        await expect(grid(page, 'orders').getByRole('columnheader', { name: 'Cliente' })).toHaveAttribute('aria-sort', 'ascending');
        await expect(grid(page).locator('.dg-footer')).toContainText('17–24 de 51');
        expect(await sameDocument(page)).toBe(true);

        await page.reload();
        await expect(grid(page).locator('.dg-footer')).toContainText('17–24 de 51');
        await expect(grid(page, 'orders').getByRole('columnheader', { name: 'Cliente' })).toHaveAttribute('aria-sort', 'ascending');
    });

    test('back and forward restore each state', async ({ page }) => {
        const footer = grid(page).locator('.dg-footer');
        await grid(page).getByRole('link', { name: 'Siguiente' }).click();
        await expect(footer).toContainText('9–16 de 51');
        await grid(page).getByRole('link', { name: 'Siguiente' }).click();
        await expect(footer).toContainText('17–24 de 51');
        await page.goBack();
        await expect(footer).toContainText('9–16 de 51');
        await page.goBack();
        await expect(footer).toContainText('1–8 de 51');
        await page.goForward();
        await expect(footer).toContainText('9–16 de 51');
    });

    test('searches, treats % as text and clears', async ({ page }) => {
        const search = grid(page).getByRole('searchbox');
        await search.fill('%');
        await search.press('Enter');
        await expect(grid(page).locator('tbody tr')).toHaveCount(1);
        await expect(row(page, '100% algodón_orgánico')).toBeVisible();
        await expect(search).toBeFocused();

        await search.fill('no existe');
        await grid(page).getByRole('button', { name: 'Buscar' }).click();
        await expect(grid(page).getByText('No se encontraron registros.')).toBeVisible();
        await grid(page).getByRole('link', { name: 'Limpiar' }).click();
        await expect(grid(page).locator('.dg-footer')).toContainText('de 51');
        expect(await sameDocument(page)).toBe(true);
    });

    test('a slow response never replaces a newer one', async ({ page }) => {
        await page.route(/page%5D=2|page\]=2/, async (route) => {
            await new Promise((done) => setTimeout(done, 700));
            await route.continue().catch(() => {}); // it may have been cancelled
        });
        await grid(page).getByRole('link', { name: '2', exact: true }).click();
        await grid(page).getByRole('link', { name: '3', exact: true }).click();
        await expect(grid(page).locator('.dg-footer')).toContainText('17–24');
        await page.waitForTimeout(900);
        await expect(grid(page).locator('.dg-footer')).toContainText('17–24');
        expect(await sameDocument(page)).toBe(true);
    });

    test('creates a record without reloading and shows the notice once', async ({ page, rows }) => {
        await grid(page).getByRole('link', { name: 'Agregar' }).click();
        await expect(page.locator('.dg-form').getByLabel('Nombre')).toBeFocused();
        await page.locator('.dg-form').getByLabel('Nombre').fill('Ñame & "yuca"');
        await page.locator('.dg-form').getByLabel('Categoría').selectOption('comida');
        await page.locator('.dg-form').getByLabel('Precio').fill('12.5');
        await page.locator('.dg-form').getByLabel('Activo').check();
        await page.locator('.dg-form').getByLabel('Disponible').fill('2026-12-31');
        await page.getByRole('button', { name: 'Guardar' }).click();

        await expect(grid(page).getByRole('status')).toHaveText('Cambios guardados.');
        expect(await sameDocument(page)).toBe(true);
        expect(page.url()).not.toContain('notice');
        expect(rows('SELECT name, category, price, active, available_at, notes FROM products WHERE id > 51')).toEqual([
            { name: 'Ñame & "yuca"', category: 'comida', price: 12.5, active: 1, available_at: '2026-12-31', notes: null },
        ]);
        await page.reload();
        await expect(grid(page).getByRole('status')).toHaveCount(0);
    });

    test('a validation error keeps the input and marks the field', async ({ page, rows }) => {
        await grid(page).getByRole('link', { name: 'Agregar' }).click();
        await page.locator('.dg-form').getByLabel('Nombre').fill('Incompleto');
        await page.locator('.dg-form').getByLabel('Precio').fill('3');
        await page.locator('.dg-form').evaluate((form) => { form.noValidate = true; });
        await page.getByRole('button', { name: 'Guardar' }).click();

        await expect(grid(page).getByRole('alert')).toHaveText('Revisa los campos marcados.');
        await expect(page.locator('.dg-form').getByLabel('Categoría')).toBeFocused();
        await expect(page.locator('.dg-form').getByLabel('Categoría')).toHaveAccessibleDescription('Este campo es obligatorio.');
        await expect(page.locator('.dg-form').getByLabel('Nombre')).toHaveValue('Incompleto');
        expect(rows('SELECT * FROM products WHERE id > 51')).toEqual([]);
    });

    test('edits a record and returns to the same page', async ({ page, rows }) => {
        await grid(page).getByRole('link', { name: '2', exact: true }).click();
        await row(page, 'Cuaderno 10').getByRole('link', { name: 'Editar' }).click();
        await expect(page.locator('.dg-form').getByLabel('Nombre')).toHaveValue('Cuaderno 10');
        await page.locator('.dg-form').getByLabel('Nombre').fill('Cuaderno nuevo');
        await page.getByRole('button', { name: 'Guardar' }).click();
        await expect(row(page, 'Cuaderno nuevo')).toBeVisible();
        await expect(page.locator('.dg-form')).toHaveCount(0);
        await expect(grid(page).locator('.dg-footer')).toContainText('9–16');
        expect(rows('SELECT name FROM products WHERE id = 10')).toEqual([{ name: 'Cuaderno nuevo' }]);
    });

    test('cancel closes the form without saving', async ({ page, rows }) => {
        await row(page, 'Café molido 1').first().getByRole('link', { name: 'Editar' }).click();
        await page.locator('.dg-form').getByLabel('Nombre').fill('No guardar');
        await grid(page).getByRole('link', { name: 'Cancelar' }).click();
        await expect(page.locator('.dg-form')).toHaveCount(0);
        expect(rows('SELECT name FROM products WHERE id = 1')).toEqual([{ name: 'Café molido 1' }]);
    });

    test('delete asks first and can be cancelled', async ({ page, rows }) => {
        const exists = () => rows('SELECT id FROM products WHERE id = 2').length === 1;
        const button = row(page, 'Taza de barro 2').getByRole('button', { name: 'Eliminar' });
        const dialog = page.getByRole('dialog');

        await button.click();
        await expect(dialog).toContainText('¿Eliminar este registro?');
        await expect(dialog.getByRole('button', { name: 'Cancelar' })).toBeFocused();
        await dialog.getByRole('button', { name: 'Cancelar' }).click();
        await expect(dialog).toHaveCount(0);
        await button.click();
        await page.keyboard.press('Escape');
        await expect(dialog).toHaveCount(0);
        expect(exists()).toBe(true);

        await button.click();
        await dialog.getByRole('button', { name: 'Eliminar' }).click();
        await expect(grid(page).getByRole('status')).toHaveText('Registro eliminado.');
        expect(exists()).toBe(false);
        expect(await sameDocument(page)).toBe(true);
    });

    test('a double click on save creates one record', async ({ page, rows }) => {
        await grid(page).getByRole('link', { name: 'Agregar' }).click();
        await page.locator('.dg-form').getByLabel('Nombre').fill('Una vez');
        await page.locator('.dg-form').getByLabel('Categoría').selectOption('ropa');
        await page.locator('.dg-form').getByLabel('Precio').fill('1');
        await page.getByRole('button', { name: 'Guardar' }).dblclick();
        await expect(grid(page).getByRole('status')).toBeVisible();
        expect(rows("SELECT COUNT(*) AS n FROM products WHERE name = 'Una vez'")).toEqual([{ n: 1 }]);
    });

    test('a network failure while saving is reported and keeps the input', async ({ page }) => {
        await grid(page).getByRole('link', { name: 'Agregar' }).click();
        await page.locator('.dg-form').getByLabel('Nombre').fill('Sin red');
        await page.locator('.dg-form').getByLabel('Categoría').selectOption('ropa');
        await page.locator('.dg-form').getByLabel('Precio').fill('1');
        await page.route('**/*', (route) => (route.request().method() === 'POST' ? route.abort() : route.continue()));
        await page.getByRole('button', { name: 'Guardar' }).click();
        await expect(grid(page).getByRole('alert')).toContainText('No pudimos confirmar el cambio.');
        await expect(page.locator('.dg-form').getByLabel('Nombre')).toHaveValue('Sin red');
        await expect(grid(page)).not.toHaveAttribute('aria-busy', 'true');
    });

    test('an expired session is reported, keeps the input and allows a retry', async ({ page, context, rows }) => {
        await grid(page).getByRole('link', { name: 'Agregar' }).click();
        await page.locator('.dg-form').getByLabel('Nombre').fill('Tras expirar');
        await page.locator('.dg-form').getByLabel('Categoría').selectOption('ropa');
        await page.locator('.dg-form').getByLabel('Precio').fill('1');
        await context.clearCookies();
        await page.getByRole('button', { name: 'Guardar' }).click();
        await expect(grid(page).getByRole('alert')).toHaveText('El formulario expiró. Inténtalo de nuevo.');
        await expect(page.locator('.dg-form').getByLabel('Nombre')).toHaveValue('Tras expirar');
        await page.getByRole('button', { name: 'Guardar' }).click();
        await expect(grid(page).getByRole('status')).toBeVisible();
        expect(rows("SELECT COUNT(*) AS n FROM products WHERE name = 'Tras expirar'")).toEqual([{ n: 1 }]);
    });

    test('only drafts can be edited and deleted', async ({ page }) => {
        const orders = grid(page, 'orders').locator('tbody tr');
        await expect(orders).toHaveCount(8);
        for (const order of await orders.all()) {
            const draft = (await order.innerText()).includes('Borrador') ? 1 : 0;
            await expect(order.getByRole('link', { name: 'Editar' })).toHaveCount(draft);
            await expect(order.getByRole('button', { name: 'Eliminar' })).toHaveCount(draft);
        }
    });

    test('exports the filtered rows', async ({ page }) => {
        await grid(page).getByRole('searchbox').fill('Lámpara');
        await grid(page).getByRole('searchbox').press('Enter');
        await expect(grid(page).locator('.dg-footer')).toContainText('de 8');
        const [download] = await Promise.all([page.waitForEvent('download'), grid(page).getByRole('link', { name: 'Exportar CSV' }).click()]);
        expect(download.suggestedFilename()).toBe('products.csv');
        const lines = readFileSync(await download.path(), 'utf8').trim().split('\n');
        expect(lines).toHaveLength(9);
        expect(lines.slice(1).every((line) => line.includes('Lámpara'))).toBe(true);
    });
});

for (const colorScheme of ['light', 'dark']) {
    test(`text has enough contrast in ${colorScheme} mode`, async ({ page }) => {
        await page.emulateMedia({ colorScheme, reducedMotion: 'reduce' });
        await page.goto('/?products[new]=1&products[notice]=saved');
        const low = await page.evaluate(() => {
            const context = Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true });
            const paint = (colors) => {
                context.clearRect(0, 0, 1, 1);
                colors.forEach((color) => { context.fillStyle = color; context.fillRect(0, 0, 1, 1); });
                return [...context.getImageData(0, 0, 1, 1).data];
            };
            const light = ([r, g, b]) => [r, g, b].map((c) => c / 255)
                .map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4))
                .reduce((sum, c, i) => sum + c * [0.2126, 0.7152, 0.0722][i], 0);
            const canvas = matchMedia('(prefers-color-scheme: dark)').matches ? '#121212' : '#fff';
            const found = [];
            for (const element of document.querySelectorAll('.dg :is(th, td, a, button, label, p, input, select, .dg-footer span)')) {
                const layers = [];
                for (let node = element; node; node = node.parentElement) layers.unshift(getComputedStyle(node).backgroundColor);
                const back = [canvas, ...layers];
                const [a, b] = [light(paint(back)), light(paint([...back, getComputedStyle(element).color]))].sort((x, y) => y - x);
                const ratio = (a + 0.05) / (b + 0.05);
                if (ratio < 4.5) found.push(`${element.className || element.tagName}: ${ratio.toFixed(2)}`);
            }
            return [...new Set(found)];
        });
        expect(low).toEqual([]);
    });
}

test('fits a phone, with the search box and its buttons on one line', async ({ page }) => {
    await page.setViewportSize({ width: 360, height: 740 });
    await page.goto('/?products[new]=1&products[q]=a');
    const middles = await grid(page).locator('.dg-search > :not([type=hidden])').evaluateAll((items) => items.map((item) => {
        const { top, height } = item.getBoundingClientRect();
        return Math.round(top + height / 2);
    }));
    expect(middles).toHaveLength(3);
    expect(Math.max(...middles) - Math.min(...middles)).toBeLessThanOrEqual(1);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(360);
});
