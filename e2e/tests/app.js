import { test as base, expect } from '@playwright/test';
import { execFileSync, spawn } from 'node:child_process';
import { copyFileSync, cpSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { dirname, join, resolve } from 'node:path';
import { DatabaseSync } from 'node:sqlite';
import { fileURLToPath } from 'node:url';

export { expect };

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const demo = resolve(root, '../demo');

const freePort = () => new Promise((done, fail) => {
    const server = createServer().once('error', fail);
    server.listen(0, '127.0.0.1', () => {
        const { port } = server.address();
        server.close(() => done(port));
    });
});

/**
 * Each worker runs a private copy of the demo, with its own port and database:
 * the real demo's data is never touched, and every test starts from the same rows.
 */
export const test = base.extend({
    /** Set to true for the public version of the demo, with a private copy per visitor. */
    publicDemo: [false, { option: true, scope: 'worker' }],

    app: [async ({ publicDemo }, use, worker) => {
        const dir = join(root, '.app', `${process.pid}-${worker.workerIndex}`);
        const db = join(dir, 'storage/shop.sqlite');
        const seed = join(dir, 'storage/seed.sqlite');
        rmSync(dir, { recursive: true, force: true });
        ['storage', 'vendor', 'sessions'].forEach((name) => mkdirSync(join(dir, name), { recursive: true }));
        ['public', 'src'].forEach((name) => cpSync(join(demo, name), join(dir, name), { recursive: true }));
        writeFileSync(join(dir, 'vendor/autoload.php'), `<?php
$loader = require ${JSON.stringify(resolve(root, '../vendor/autoload.php'))};
$loader->addPsr4('Demo\\\\', __DIR__.'/../src');
`);
        execFileSync('php', ['-r', 'require $argv[1]; Demo\\Database::connect();', join(dir, 'vendor/autoload.php')]);
        copyFileSync(db, seed);

        const port = await freePort();
        const php = spawn('php', [
            '-d', 'display_errors=1', '-d', 'error_reporting=-1', '-d', 'html_errors=0', '-d', `session.save_path=${join(dir, 'sessions')}`,
            '-S', `127.0.0.1:${port}`, '-t', join(dir, 'public'),
        ], { stdio: 'ignore', env: { ...process.env, TMPDIR: dir, DEMO_PUBLIC: publicDemo ? '1' : '' } });
        const url = `http://127.0.0.1:${port}`;

        try {
            for (let tries = 0; ; tries++) {
                if (await fetch(url).then((r) => r.ok, () => false)) break;
                if (tries === 50) throw new Error('The PHP server did not start.');
                await new Promise((done) => setTimeout(done, 100));
            }
            await use({ url, port, db, reset: () => copyFileSync(seed, db) });
        } finally {
            php.kill();
            rmSync(dir, { recursive: true, force: true });
        }
    }, { scope: 'worker' }],

    baseURL: async ({ app }, use) => use(app.url),

    /** Rows straight from the database, to check what was really stored. */
    rows: async ({ app }, use) => use((sql, ...values) => {
        const db = new DatabaseSync(app.db, { readOnly: true });
        try {
            return db.prepare(sql).all(...values).map((row) => ({ ...row }));
        } finally {
            db.close();
        }
    }),

    /** Runs for every test: clean data before, no script or PHP errors after. */
    guard: [async ({ app, page }, use) => {
        app.reset();
        const problems = [];
        page.on('pageerror', (error) => problems.push(`JavaScript: ${error.message}`));
        page.on('dialog', async (dialog) => {
            problems.push(`Unexpected dialog: ${dialog.message()}`);
            await dialog.dismiss();
        });
        await use();
        const text = await page.locator('body').innerText().catch(() => '');
        expect(problems).toEqual([]);
        expect(text).not.toMatch(phpError);
    }, { auto: true }],
});

export const phpError = /(Warning|Notice|Deprecated|Fatal error|Parse error): .+ in .+\.php/;

export const grid = (page, id = 'products') => page.locator(`#dg-${id}`);
export const row = (page, text, id) => grid(page, id).locator('tbody tr').filter({ hasText: text });

/** Marks the document: the mark is lost if the browser really reloads. */
export const mark = (page) => page.evaluate(() => { window.__sameDocument = true; });
export const sameDocument = (page) => page.evaluate(() => window.__sameDocument === true);
