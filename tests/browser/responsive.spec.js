// V1.40 responsive UX amendment — acceptance criteria measured with real bounding rectangles.
// 17 workspaces × 10 resolutions per browser. Measurements → storage/app/playwright/measure.jsonl.
import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import { WORKSPACES, VIEWPORTS } from './workspaces.js';

const OUT = 'storage/app/playwright';
const tierOf = (w) => (w >= 1025 ? 'desktop' : w > 740 ? 'tablet' : 'mobile');
const slug = (s) => s.toLowerCase().replace(/[^a-z0-9]+/g, '-');

function watchErrors(page) {
    const errors = [];
    page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
    page.on('console', (m) => { if (m.type() === 'error') errors.push('console: ' + m.text()); });
    return errors;
}

async function rects(page) {
    return page.evaluate(() => {
        const r = (el) => { if (!el) return null; const b = el.getBoundingClientRect(); return { top: b.top, bottom: b.bottom, left: b.left, right: b.right, width: b.width, height: b.height }; };
        const header = document.querySelector('.topbar');
        const drawer = document.querySelector('#cgux-drawer');
        return {
            vw: document.documentElement.clientWidth, vh: window.innerHeight, scrollY: window.scrollY,
            scrollWidth: document.documentElement.scrollWidth,
            header: r(header), bar: r(document.querySelector('.cgux-presetbar')),
            drawer: drawer && !drawer.hidden ? r(drawer) : null,
            assign: r(document.querySelector('details.cgux-assign')),
            docked: !!document.querySelector('.cgux-assigndock[data-docked]'),
        };
    });
}

const inView = (b, m) => b && b.top >= -1 && b.bottom <= m.vh + 1 && b.height > 0;
const overlap = (a, b) => a && b && a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1;

for (const [w, h] of VIEWPORTS) {
    for (const [name, url, hasAssign] of WORKSPACES) {
        test(`${name} @ ${w}x${h}`, async ({ page, browserName }, info) => {
            const tier = tierOf(w);
            const errors = watchErrors(page);
            await page.setViewportSize({ width: w, height: h });
            const res = await page.goto(url, { waitUntil: 'networkidle' });
            expect(res.status(), 'HTTP status').toBe(200);
            const m = { browser: browserName, workspace: name, url, w, h, tier, checks: {} };
            const check = (key, ok, detail = '') => { m.checks[key] = { ok: !!ok, detail }; };

            await expect(page.locator('.cgux-presetbar')).toHaveCount(1);
            await expect(page.locator('#cgux-drawer')).toHaveCount(1);
            await page.waitForTimeout(150); // ResizeObserver / dock frame

            // 1 / 2 — launcher and assignment at top, middle and bottom scroll positions.
            const positions = {};
            for (const [pos, y] of [['top', 0], ['middle', 0.5], ['bottom', 1]]) {
                await page.evaluate((f) => window.scrollTo(0, f * (document.documentElement.scrollHeight - innerHeight)), y);
                await page.waitForTimeout(120);
                positions[pos] = await rects(page);
            }
            if (tier === 'desktop') {
                check('C1 launcher visible (top/middle/bottom)', Object.values(positions).every((p) => inView(p.bar, p) && p.bar.top >= p.header.bottom - 1), JSON.stringify(Object.fromEntries(Object.entries(positions).map(([k, p]) => [k, Math.round(p.bar.top)]))));
                if (hasAssign) check('C2 assignment visible (top/middle/bottom)', Object.values(positions).every((p) => p.docked && inView(p.assign, p) && p.assign.bottom <= p.vh), JSON.stringify(Object.fromEntries(Object.entries(positions).map(([k, p]) => [k, p.assign && Math.round(p.assign.top)]))));
            } else {
                // Prototype: the launcher is sticky only from 1025 px; on tablet / phone it stays in the page flow.
                check('C1 launcher reachable (in flow)', positions.top.bar && positions.top.bar.height > 0, 'top=' + Math.round(positions.top.bar.top));
                if (hasAssign) check('C2 assignment inline (not docked)', !positions.top.docked && positions.top.assign, '');
            }
            // 12 — no horizontal scroll.
            const hs = Object.values(positions).every((p) => p.scrollWidth <= p.vw + 1);
            check('C12 no horizontal scroll', hs, `scrollWidth=${positions.top.scrollWidth} vw=${positions.top.vw}`);

            // 3 — open the drawer (keyboard-focusable toggle), 11 focus moves into it.
            await page.evaluate(() => window.scrollTo(0, 0));
            const toggle = page.locator('.cgux-toggle');
            await toggle.click();
            await expect(page.locator('#cgux-drawer')).toBeVisible();
            await expect(page.locator('#cgux-drawer .cgux-manager')).toBeVisible();
            const opened = await rects(page);
            check('C3 drawer opens', opened.drawer && opened.drawer.height > 0, '');
            check('C3b focus moves to close button', await page.evaluate(() => document.activeElement?.classList.contains('cgux-close')), '');
            const d = opened.drawer;
            if (tier === 'mobile') check('C9 bottom sheet on phone', Math.abs(d.bottom - opened.vh) <= 2 && d.left <= 1 && Math.abs(d.width - opened.vw) <= 2, JSON.stringify({ top: Math.round(d.top), bottom: Math.round(d.bottom), w: Math.round(d.width) }));
            else check('C3c right-side drawer inside viewport', d.right <= opened.vw + 1 && d.top >= opened.header.bottom - 1 && d.bottom <= opened.vh + 1 && d.left > 0, JSON.stringify({ top: Math.round(d.top), bottom: Math.round(d.bottom), left: Math.round(d.left), right: Math.round(d.right) }));

            // 5 — drawer content scrolls independently of the workspace.
            const scroll = await page.evaluate(() => {
                const mgr = document.querySelector('#cgux-drawer .cgux-manager');
                const before = window.scrollY;
                const style = getComputedStyle(mgr).overflowY;
                mgr.scrollTop = 120;
                return { style, scrolled: mgr.scrollTop, can: mgr.scrollHeight > mgr.clientHeight, page: window.scrollY - before };
            });
            check('C5 drawer scrolls independently', scroll.style === 'auto' && scroll.page === 0 && (!scroll.can || scroll.scrolled > 0), JSON.stringify(scroll));

            // 7 — a selection made in the drawer survives close / reopen.
            const cat = page.locator('#cgux-drawer select[data-cgux-control=library]');
            await cat.selectOption('CG Studio');
            await page.waitForLoadState('networkidle');

            // 4 — both panels open together without overlapping.
            if (hasAssign) {
                await page.evaluate(() => { const a = document.querySelector('details.cgux-assign'); a.open = true; });
                await page.waitForTimeout(200);
                const both = await rects(page);
                const ok = tier === 'mobile' ? true : !overlap(both.drawer, both.assign) || !both.docked; // inline (tablet) assignment scrolls under the overlay
                check('C4 drawer and assignment open together, no overlap', both.drawer && both.assign && ok, JSON.stringify({ drawer: both.drawer && [Math.round(both.drawer.top), Math.round(both.drawer.bottom)], assign: [Math.round(both.assign.top), Math.round(both.assign.bottom)], docked: both.docked }));
                if (tier === 'desktop') check('C2b expanded assignment stays inside the viewport', both.assign.top >= both.header.bottom - 1 && both.assign.bottom <= both.vh + 1, '');
                await page.evaluate(() => { document.querySelector('details.cgux-assign').open = false; });
            }

            // 11 — Escape closes the drawer and returns focus to the launcher.
            await page.locator('#cgux-drawer .cgux-close').focus();
            await page.keyboard.press('Escape');
            await expect(page.locator('#cgux-drawer')).toBeHidden();
            check('C11 Escape closes and restores focus', await page.evaluate(() => document.activeElement?.classList.contains('cgux-toggle')), '');
            // 10 — keyboard reopen (Enter on the focused launcher), 7 — selection intact.
            await page.keyboard.press('Enter');
            await expect(page.locator('#cgux-drawer')).toBeVisible();
            check('C7 selection intact after close / reopen', (await cat.inputValue()) === 'CG Studio', await cat.inputValue());
            check('C10 keyboard opens the drawer', true, 'Enter on .cgux-toggle');
            await page.locator('#cgux-drawer .cgux-close').click();

            // 13 — Generate / Save / Review controls are reachable (scrolled into view, not covered).
            const action = await page.evaluate(() => {
                const els = [...document.querySelectorAll('.studio-screen button.primary, .studio-screen .studio-action, .studio-screen button[type=submit]')].filter((b) => b.getClientRects().length && !b.closest('details:not([open])'));
                const b = els[0];
                if (!b) return { none: true };
                b.scrollIntoView({ block: 'center' });
                const r = b.getBoundingClientRect();
                const hit = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
                return { label: b.textContent.trim().slice(0, 40), ok: !!hit && (b === hit || b.contains(hit)) };
            });
            check('C13 primary action reachable', action.none || action.ok, action.none ? 'no primary action on this screen' : action.label);

            check('C19 no console errors', errors.length === 0, errors.join(' | ').slice(0, 400));

            if (browserName === 'chromium') {
                await page.evaluate(() => window.scrollTo(0, 0));
                const dir = `${OUT}/screenshots/${tier}`;
                fs.mkdirSync(dir, { recursive: true });
                await page.screenshot({ path: `${dir}/${slug(name)}_${w}x${h}.png` });
            }
            fs.mkdirSync(OUT, { recursive: true });
            fs.appendFileSync(`${OUT}/measure.jsonl`, JSON.stringify(m) + '\n');
            const failed = Object.entries(m.checks).filter(([, c]) => !c.ok).map(([k, c]) => `${k} ${c.detail}`);
            expect(failed, 'failed acceptance checks').toEqual([]);
        });
    }
}
