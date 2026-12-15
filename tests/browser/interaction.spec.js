// V1.40 responsive UX amendment — preset application, resizing, touch and route accessibility.
import { test, expect } from '@playwright/test';
import { PROJECT } from './workspaces.js';

function watchErrors(page) {
    const errors = [];
    page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
    page.on('console', (m) => { if (m.type() === 'error') errors.push('console: ' + m.text()); });
    return errors;
}

test('C15 applying a preset is free, fills the workspace and can be undone', async ({ page }) => {
    const errors = watchErrors(page);
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/create/image', { waitUntil: 'networkidle' });
    const coins = await page.locator('#balance').textContent();
    const prompt = page.locator('.studio-screen textarea').first();
    await prompt.fill('A lighthouse keeper at dawn');
    await page.locator('.cgux-toggle').click();
    await page.locator('#cgux-drawer select[data-cgux-control=preset]').selectOption({ index: 1 });
    await expect(page.locator('#cgux-drawer .v32-status')).toContainText('Automatic input mapping');
    await page.locator('[data-cgux-apply]').click();
    await expect(page.locator('[data-cgux-status]')).toContainText('free');
    const applied = await prompt.inputValue();
    expect(applied.startsWith('A lighthouse keeper at dawn\n')).toBeTruthy(); // Merge keeps what was typed
    await page.locator('[data-cgux-undo]').click();
    await expect(prompt).toHaveValue('A lighthouse keeper at dawn');
    await page.reload({ waitUntil: 'networkidle' });
    expect(await page.locator('#balance').textContent(), 'coin balance unchanged').toBe(coins);
    expect(errors).toEqual([]);
});

test('C8 resizing desktop → tablet → phone → desktop keeps the drawer, selections and typed text', async ({ page }) => {
    const errors = watchErrors(page);
    await page.setViewportSize({ width: 1920, height: 1080 });
    await page.goto('/create/video', { waitUntil: 'networkidle' });
    const prompt = page.locator('.studio-screen textarea').first();
    await prompt.fill('Slow push towards the harbour');
    await page.locator('.cgux-toggle').click();
    await page.locator('#cgux-drawer select[data-cgux-control=mode]').selectOption('Replace');
    await page.waitForLoadState('networkidle');
    for (const [w, h] of [[1024, 768], [768, 1024], [390, 844], [320, 568], [1920, 1080]]) {
        await page.setViewportSize({ width: w, height: h });
        await page.waitForTimeout(250);
        await expect(page.locator('#cgux-drawer')).toBeVisible();
        await expect(page.locator('#cgux-drawer select[data-cgux-control=mode]')).toHaveValue('Replace');
        await expect(prompt).toHaveValue('Slow push towards the harbour');
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1), `no horizontal scroll at ${w}`).toBeTruthy();
    }
    expect(errors).toEqual([]);
});

test('C10 touch: tap opens the bottom sheet and the assignment on a phone', async ({ browser, browserName }) => {
    test.skip(browserName === 'firefox', 'Firefox does not support mobile touch emulation in Playwright');
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true, storageState: 'storage/app/playwright/auth.json' });
    const page = await context.newPage();
    const errors = watchErrors(page);
    await page.goto('/create/sound', { waitUntil: 'networkidle' });
    await page.locator('.cgux-toggle').tap();
    const d = await page.locator('#cgux-drawer').boundingBox();
    expect(Math.round(d.y + d.height)).toBeGreaterThanOrEqual(843);
    await page.locator('#cgux-drawer .cgux-close').tap();
    await expect(page.locator('#cgux-drawer')).toBeHidden();
    await page.locator('details.cgux-assign > summary').tap();
    await expect(page.locator('details.cgux-assign')).toHaveAttribute('open', '');
    expect(errors).toEqual([]);
    await context.close();
});

test('C17 I10 annotation and I11 dialogue screens still load', async ({ page }) => {
    const errors = watchErrors(page);
    for (const url of [`/projects/${PROJECT}/shots/${process.env.CG_SHOT || '37'}/dialogue-studio`, `/projects/${PROJECT}/shots/${process.env.CG_SHOT || '37'}?tab=frames`]) {
        const r = await page.goto(url, { waitUntil: 'networkidle' });
        expect(r.status(), url).toBe(200);
    }
    expect(errors).toEqual([]);
});

test('C18 every sidebar route of the Project and Quick Creation areas opens', async ({ page }) => {
    test.setTimeout(600_000);
    const errors = watchErrors(page);
    const seen = new Set();
    const failures = [];
    for (const start of [`/projects/${PROJECT}`, '/create']) {
        await page.goto(start, { waitUntil: 'networkidle' });
        const links = await page.$$eval('#primary-navigation a[href]', (as) => as.map((a) => a.href));
        for (const href of links) {
            const u = new URL(href);
            if (u.origin !== new URL(page.url()).origin || seen.has(u.pathname + u.search) || u.pathname === '/logout') continue;
            seen.add(u.pathname + u.search);
            const r = await page.goto(href, { waitUntil: 'networkidle' });
            if (!r || r.status() !== 200) failures.push(`${r?.status()} ${u.pathname}`);
        }
    }
    console.log(`C18 routes opened: ${seen.size}`);
    expect(failures).toEqual([]);
    expect(errors).toEqual([]);
});

test('C4 regression: expanding the docked assignment never covers the open drawer (2560×1440)', async ({ page }) => {
    // WebKit once measured the assignment one frame late, so the drawer overlapped it (5 failures, 15 Dec 2026).
    await page.setViewportSize({ width: 2560, height: 1440 });
    for (const url of ['/create/image', '/create/sound', `/projects/${PROJECT}/generation/shots/${process.env.CG_SHOT || '37'}?tab=video`]) {
        await page.goto(url, { waitUntil: 'networkidle' });
        await page.locator('.cgux-toggle').click();
        await page.locator('details.cgux-assign > summary').click();
        const r = await page.evaluate(() => new Promise((ok) => requestAnimationFrame(() => {
            const d = document.querySelector('#cgux-drawer').getBoundingClientRect(), a = document.querySelector('details.cgux-assign').getBoundingClientRect();
            ok({ drawerBottom: d.bottom, assignTop: a.top, assignHeight: a.height });
        })));
        expect(r.assignHeight, url).toBeGreaterThan(60);
        expect(r.drawerBottom, url).toBeLessThanOrEqual(r.assignTop + 1);
    }
});
