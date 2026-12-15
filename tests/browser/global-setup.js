import { chromium } from '@playwright/test';
import fs from 'node:fs';

// Signs in once as the local demo user and stores the session for every test.
export default async function globalSetup(config) {
    const baseURL = config.projects[0].use.baseURL;
    fs.mkdirSync('storage/app/playwright', { recursive: true });
    const browser = await chromium.launch();
    const page = await browser.newPage();
    await page.goto(baseURL + '/login');
    await page.fill('input[type=email]', process.env.CG_TEST_EMAIL || 'demo@cgstudio.test');
    await page.fill('input[type=password]', process.env.CG_TEST_PASSWORD || 'password');
    await page.click('button[type=submit]');
    await page.waitForURL('**/projects');
    await page.context().storageState({ path: 'storage/app/playwright/auth.json' });
    await browser.close();
}
