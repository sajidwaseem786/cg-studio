// Admin Panel smoke: signs in as the local admin, confirms, opens all 24 pages at desktop and phone widths,
// and records console errors / failed requests. Also checks a Studio user gets 403. No paid calls are made.
import { chromium } from 'playwright';

const base = process.env.CG_BASE_URL || 'http://127.0.0.1:8000';
const out = process.argv[2] || 'storage/app/playwright/admin';
const pages = ['overview', 'jobs', 'worlds', 'collaboration', 'exports', 'models', 'capabilities', 'recommendations', 'prompts', 'providers',
    'pricing', 'ledger', 'plans', 'wallets', 'reports', 'projects', 'presets', 'wiki', 'visual-catalogue', 'users', 'support', 'security', 'roles', 'system'];

async function login(browser, email, viewport, path = '/login') {
    const ctx = await browser.newContext({ viewport });
    const page = await ctx.newPage();
    await page.goto(base + path);
    await page.fill('input[type=email]', email);
    await page.fill('input[type=password]', 'password');
    await Promise.all([page.waitForNavigation(), page.click('main button[type=submit], form button[type=submit]')]);
    return { ctx, page };
}

const browser = await chromium.launch();
const problems = [];
for (const [label, viewport] of [['desktop', { width: 1440, height: 900 }], ['phone', { width: 390, height: 844 }]]) {
    // Separate administrator sign-in page.
    const ctx = await browser.newContext({ viewport });
    const page = await ctx.newPage();
    page.on('console', m => m.type() === 'error' && problems.push(`${label} console: ${m.text()}`));
    page.on('pageerror', e => problems.push(`${label} pageerror: ${e.message}`));
    const g = await page.goto(base + '/admin/pricing');
    if (!page.url().endsWith('/admin/login')) problems.push(`${label}: signed-out visit went to ${page.url()}`);
    await page.screenshot({ path: `${out}/${label}-admin-login.png` });
    // A Studio account is refused on the admin sign-in page.
    await page.fill('input[type=email]', 'demo@cgstudio.test');
    await page.fill('input[type=password]', 'password');
    await page.click('main button[type=submit]');
    await page.waitForSelector('.adm-error');
    await page.screenshot({ path: `${out}/${label}-admin-login-refused.png` });
    await page.fill('input[type=email]', 'admin@cgstudio.test');
    await page.fill('input[type=password]', 'password');
    await Promise.all([page.waitForURL('**/admin/pricing'), page.click('main button[type=submit]')]);
    for (const p of pages) {
        const r = await page.goto(base + '/admin/' + p);
        if (r.status() !== 200) problems.push(`${label} ${p}: HTTP ${r.status()}`);
        const h1 = await page.locator('h1').first().textContent();
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        if (overflow > 2) problems.push(`${label} ${p}: horizontal overflow ${overflow}px`);
        if (label === 'desktop' || ['overview', 'pricing', 'visual-catalogue'].includes(p)) await page.screenshot({ path: `${out}/${label}-${p}.png`, fullPage: false });
        console.log(label, p, r.status(), (h1 || '').trim());
    }
    // One dialog round-trip through Livewire (open + close, no write).
    await page.goto(base + '/admin/models');
    await page.locator('button:has-text("Inspect / configure")').first().click();
    await page.waitForSelector('dialog.adm-dialog');
    await page.screenshot({ path: `${out}/${label}-models-dialog.png` });
    await page.keyboard.press('Escape');
    await page.waitForSelector('dialog.adm-dialog', { state: 'detached' });
    await ctx.close();
}
const { ctx, page } = await login(browser, 'demo@cgstudio.test', { width: 1280, height: 800 });
const r = await page.goto(base + '/admin/pricing');
console.log('studio user /admin/pricing', r.status());
if (r.status() !== 403) problems.push('studio user not denied: ' + r.status());
await ctx.close();
await browser.close();
console.log(problems.length ? 'PROBLEMS:\n' + problems.join('\n') : 'NO PROBLEMS');
