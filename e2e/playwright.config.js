import { defineConfig, devices } from '@playwright/test';

const serverOnly = /(attacks|public-demo)\.spec/; // the browser makes no difference
const noJs = /no-javascript\.spec/;

export default defineConfig({
    testDir: 'tests',
    fullyParallel: true,
    workers: '50%', // of the CPU cores; each one gets its own PHP server and database
    forbidOnly: !!process.env.CI,
    retries: 0, // a flaky test is a bug
    timeout: 20_000,
    expect: { timeout: 5_000 },
    reporter: [['list'], ['html', { open: 'never' }]],
    use: { locale: 'es-DO', trace: 'retain-on-failure' },
    projects: [
        { name: 'chromium', use: devices['Desktop Chrome'], testIgnore: noJs },
        { name: 'firefox', use: devices['Desktop Firefox'], testIgnore: [noJs, serverOnly] },
        { name: 'webkit', use: devices['Desktop Safari'], testIgnore: [noJs, serverOnly] },
        { name: 'no-javascript', use: { ...devices['Desktop Chrome'], javaScriptEnabled: false }, testMatch: noJs },
    ],
});
