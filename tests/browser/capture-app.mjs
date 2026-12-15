// App screenshots with the preset drawer (and the assignment) open, for comparison with the prototype captures.
import { chromium } from '@playwright/test';
const base = process.env.CG_BASE_URL || 'http://127.0.0.1:8000';
const b = await chromium.launch();
for (const [w, h] of [[1920, 1080], [768, 1024], [390, 844]]) {
    const ctx = await b.newContext({ viewport: { width: w, height: h }, storageState: 'storage/app/playwright/auth.json' });
    const page = await ctx.newPage();
    for (const [r, url] of [['03', '/create/image'], ['22', `/projects/${process.env.CG_PROJECT || '8'}/generation/shots/${process.env.CG_SHOT || '37'}?tab=video`]]) {
        await page.goto(base + url, { waitUntil: 'networkidle' });
        await page.locator('.cgux-toggle').click();
        await page.waitForTimeout(400);
        await page.screenshot({ path: `docs/ux-amendment/screenshots/app/${r}_${w}x${h}_drawer.png` });
        if (w >= 1025) { await page.locator('details.cgux-assign > summary').click(); await page.waitForTimeout(300); await page.screenshot({ path: `docs/ux-amendment/screenshots/app/${r}_${w}x${h}_drawer+assign.png` }); }
    }
    await ctx.close();
}
await b.close();
