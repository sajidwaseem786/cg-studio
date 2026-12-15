// Screenshots of the approved prototype (CG_Studio_Studio_Master_v1_40_Sticky_Preset_Assignment.html) for the
// visual comparison in docs/ux-amendment. Usage: node tests/browser/capture-prototype.mjs <path-to-prototype.html>
import { chromium } from '@playwright/test';
import path from 'node:path';
const file = 'file:///' + path.resolve(process.argv[2] || 'CG_Studio_Studio_Master_v1_40_Sticky_Preset_Assignment.html').replace(/\\/g, '/');
const b = await chromium.launch();
for (const [w, h] of [[1920, 1080], [768, 1024], [390, 844]]) {
    const page = await b.newPage({ viewport: { width: w, height: h } });
    await page.goto(file, { waitUntil: 'load', timeout: 120000 });
    for (const r of ['03', '22']) {
        await page.evaluate((r) => { const btn = document.querySelector(`[data-go="${r}"]`); if (btn) btn.click(); }, r);
        await page.waitForTimeout(600);
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({ path: `docs/ux-amendment/screenshots/prototype/${r}_${w}x${h}_closed.png` });
        const t = page.locator(`#page-${r} .cgux-toggle`);
        if (await t.count()) { await t.click(); await page.waitForTimeout(400); await page.screenshot({ path: `docs/ux-amendment/screenshots/prototype/${r}_${w}x${h}_drawer.png` }); await t.click().catch(() => page.keyboard.press('Escape')); }
    }
    await page.close();
}
await b.close();
