// V1.40 responsive UX amendment — browser acceptance tests (tests/browser).
// Runs against a local server only: CG_BASE_URL (default http://127.0.0.1:8000) with `php artisan serve`
// and `npm run dev` (or a `npm run build`) already running. No provider calls are made by these tests.
import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: 'tests/browser',
    outputDir: 'storage/app/playwright/results',
    timeout: 120_000,
    workers: 1, // php artisan serve is single-threaded on Windows
    retries: 0, // a failure is reported, never hidden by a retry
    reporter: [['list'], ['json', { outputFile: 'storage/app/playwright/results.json' }]],
    use: {
        baseURL: process.env.CG_BASE_URL || 'http://127.0.0.1:8000',
        storageState: 'storage/app/playwright/auth.json',
        trace: 'off',
    },
    globalSetup: './tests/browser/global-setup.js',
    projects: [
        { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
        { name: 'firefox', use: { ...devices['Desktop Firefox'] } },
        { name: 'webkit', use: { ...devices['Desktop Safari'] } },
    ],
});
