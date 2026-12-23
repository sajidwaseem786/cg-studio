// V1.43 AM-045I / AM-047 real-browser acceptance run (Chromium via Playwright). Local app only — no provider, no charges.
// Usage: node tests/browser/v143-check.mjs <projectId>   (BASE_URL defaults to http://127.0.0.1:8000; demo login)
import { chromium } from '@playwright/test';
import fs from 'node:fs';

const BASE = process.env.BASE_URL || 'http://127.0.0.1:8000';
const P = process.argv[2] || '10';
const OUT = process.env.OUT_DIR || 'storage/app/playwright/screenshots/v143';
fs.mkdirSync(OUT, { recursive: true });
const example = fs.readFileSync('tests/Fixtures/v143/example.txt', 'utf8');
const results = [];
const ok = (cond, msg) => { results.push(`${cond ? 'PASS' : 'FAIL'} ${msg}`); };

const browser = await chromium.launch();
for (const [name, w, h, clip] of [['desktop', 1440, 900, true], ['phone', 390, 844, false]]) {
  const ctx = await browser.newContext({ viewport: { width: w, height: h }, hasTouch: name === 'phone', isMobile: name === 'phone',
    permissions: clip ? ['clipboard-read', 'clipboard-write'] : [] });
  await ctx.tracing.start({ screenshots: true, snapshots: true });
  const page = await ctx.newPage();
  const errors = [];
  page.on('console', m => { if (m.type() === 'error') errors.push(m.text()); });
  page.on('pageerror', e => errors.push(String(e)));
  await page.goto(BASE + '/login');
  await page.fill('input[type=email]', 'demo@cgstudio.test');
  await page.fill('input[type=password]', 'password');
  await Promise.all([page.waitForURL(u => !u.toString().includes('/login')), page.click('button[type=submit]')]);

  // 1. Story & Synopsis entry → drawer with the managed block
  await page.goto(`${BASE}/projects/${P}/story`, { waitUntil: 'networkidle' });
  await page.getByRole('button', { name: 'Analyse Writing', exact: true }).first().click();
  const drawer = page.locator('.cg143-drawer');
  await drawer.waitFor();
  const box = await drawer.boundingBox();
  ok(box && box.x >= 0 && box.x + box.width <= w + 1 && box.y + box.height <= h + 1, `${name}: drawer inside the viewport (${Math.round(box.x)},${Math.round(box.y)} ${Math.round(box.width)}×${Math.round(box.height)})`);
  if (name === 'phone') ok(Math.round(box.y + box.height) >= h - 2 && box.width >= w - 2, 'phone: drawer is a bottom sheet');
  const closeBox = await drawer.locator('.cgux-close').boundingBox();
  ok(closeBox.width >= 44 && closeBox.height >= 44, `${name}: close button touch target ${Math.round(closeBox.width)}×${Math.round(closeBox.height)}`);
  let composer = await drawer.locator('[data-cg143-composer-text]').inputValue();
  ok(composer.includes('ANALYSE WRITING') && composer.includes('script supervisor'), `${name}: one click inserted the Analyse block`);

  // 2. Real paste event into the writing field (desktop: clipboard API + Ctrl+V; phone: typed fallback)
  const src = drawer.locator('textarea[wire\\:model\\.blur="source"]');
  await src.click();
  if (clip) {
    await page.evaluate(t => navigator.clipboard.writeText(t), example);
    await page.keyboard.press('Control+V');
  } else {
    await src.fill(example);
  }
  await drawer.locator('[data-cg143-composer-text]').click();   // blur → saved
  await page.waitForTimeout(600);
  ok((await src.inputValue()).includes('DOOR SLAMS.'), `${name}: writing pasted`);

  // 3. Own text + second click updates the same block, keeps the writing
  const comp = drawer.locator('[data-cg143-composer-text]');
  await comp.fill((await comp.inputValue()) + '\n\nMY NOTE: keep it under five minutes.');
  await src.click(); await page.waitForTimeout(400);
  await drawer.getByRole('button', { name: /Create Writing/ }).click(); await page.waitForTimeout(700);
  await drawer.getByRole('button', { name: /Analyse Writing/ }).click(); await page.waitForTimeout(700);
  composer = await comp.inputValue();
  ok((composer.match(/CG STUDIO MANAGED INSTRUCTIONS/g) || []).length === 1 && composer.includes('MY NOTE: keep it under five minutes.'), `${name}: repeated clicks keep one block and the director's note`);
  ok((await src.inputValue()).includes('DOOR SLAMS.'), `${name}: writing preserved across mode switches`);

  // 4. File input → attachment
  await drawer.locator('input[type=file][wire\\:model="upload"]').setInputFiles({ name: `script-${name}.txt`, mimeType: 'text/plain', buffer: Buffer.from(example) });
  await drawer.locator('.cg143-files .cg142-tag').first().waitFor({ timeout: 15000 });
  ok(await drawer.locator('.cg143-files .cg142-tag').count() >= 1, `${name}: script attached through the file input`);

  // 5. Copy: clipboard on desktop; manual-selection fallback on phone (no clipboard permission / insecure context)
  await drawer.locator('[data-cg143-copy]').first().click(); await page.waitForTimeout(400);
  if (clip) {
    const copied = await page.evaluate(() => navigator.clipboard.readText());
    ok(copied.includes('script supervisor') && copied.includes('Files to attach yourself'), 'desktop: Copy placed the prompt + attachment note on the clipboard');
  } else {
    ok(await drawer.locator('.cg143-copy textarea:not(.sr-only)').first().isVisible(), 'phone: clipboard fallback shows selectable text');
  }

  // 6. Keyboard navigation to Settings → Preview shows unresolved inputs and no placeholder
  await drawer.getByRole('tab', { name: 'Settings' }).focus();
  await page.keyboard.press('Enter'); await page.waitForTimeout(500);
  const preview = await drawer.locator('.cg143-preview').innerText();
  ok(!preview.includes('{{') && preview.includes('Output contract'), `${name}: Settings preview compiled without placeholders`);
  await page.screenshot({ path: `${OUT}/${name}-composer-settings.png` });
  await drawer.getByRole('tab', { name: 'Write' }).click(); await page.waitForTimeout(300);

  if (name === 'desktop') {
    // 7. Free extraction → preview → resolve DOOR SLAMS → Quick Fill → approve
    await Promise.all([page.waitForURL(/preparation\/\d+/), drawer.getByRole('button', { name: /Prepare from the writing field/ }).click()]);
    await page.waitForLoadState('networkidle');
    ok(await page.isVisible('text=Is this a speaker?'), 'uncertain cue queue shown for DOOR SLAMS.');
    await page.screenshot({ path: `${OUT}/desktop-preview.png`, fullPage: true });
    await page.locator('.cg143-cue').first().getByRole('button', { name: 'Action' }).click();
    await page.waitForSelector('text=Cue resolved');
    const counts = await page.locator('.cg142-table').first().innerText();
    ok(/Characters\s+2/.test(counts) && /Dialogue\s+4/.test(counts), 'department counts: 2 characters, 4 dialogue lines');
    await page.getByRole('button', { name: 'Review Missing Information' }).click(); await page.waitForTimeout(400);
    ok((await page.locator('.cg143-list li').count()) >= 1, 'Review Missing Information lists the exceptions');
    await page.getByRole('button', { name: 'Review All' }).click();
    // Owner decision 3: preset preselection is previewed with its origin; swap one in the real UI before applying.
    const presets = page.locator('[data-cg143-presets]');
    ok(await presets.isVisible(), 'decision 3: preset selections previewed before Quick Fill');
    const firstRow = presets.locator('tr[data-cg143-preset-row]').filter({ has: page.locator('select') }).first();
    const opts = await firstRow.locator('select option').evaluateAll(os => os.map(o => o.value).filter(v => v !== 'none'));
    if (opts.length) {
      const rowKey = await firstRow.getAttribute('data-cg143-preset-row');
      await firstRow.locator('select').selectOption(opts[opts.length - 1]);
      ok(await page.locator(`tr[data-cg143-preset-row="${rowKey}"]`, { hasText: 'Chosen by you' }).waitFor({ timeout: 8000 }).then(() => true).catch(() => false),
        'decision 3: swapping a preset shows its origin (Chosen by you)');
    }
    await page.screenshot({ path: `${OUT}/desktop-presets.png`, fullPage: true });
    await page.getByRole('button', { name: /Quick Fill All/ }).click();
    await page.waitForSelector('text=Quick Fill All done');
    await page.reload({ waitUntil: 'networkidle' });
    ok(await page.isVisible('text=Applied as drafts'), 'applied state persists after reload');
    const prepUrl = page.url();
    // Owner decision 1: a prepared scene is the screenplay's own scene record (same id in both views).
    await page.locator('.cg143-list li button.linklike', { hasText: 'Scene 1' }).first().click();
    const recLink = page.locator('a', { hasText: 'Screenplay scene record #' });
    await recLink.waitFor({ timeout: 8000 });
    ok(await recLink.isVisible(), 'decision 1: scene item shows its screenplay scene record');
    await Promise.all([page.waitForURL(/screenplay\/analyses\/\d+/), recLink.click()]);
    await page.waitForLoadState('networkidle');
    ok((await page.content()).includes('LIGHTHOUSE KITCHEN'), 'decision 1: the same scene appears in the screenplay module');
    await page.goto(prepUrl, { waitUntil: 'networkidle' });
    // Blocking is saved in Blocking & Camera Rehearsal and appears in the 3D World for its shot.
    await page.locator('.cg143-list li button.linklike', { hasText: 'sits alone' }).first().click();
    const blk = page.locator('a', { hasText: 'Blocking record #' });
    await blk.waitFor({ timeout: 8000 });
    await Promise.all([page.waitForURL(/\/world/), blk.click()]);
    await page.waitForLoadState('networkidle');
    ok((await page.locator('[data-cg143-cues^="blocking"]').allInnerTexts()).join(' ').includes('Maya sits alone'),
      'decision 1: blocking note appears in 3D World, Blocking & Camera Rehearsal');
    await page.screenshot({ path: `${OUT}/desktop-world-blocking.png`, fullPage: true });
    await page.goto(prepUrl, { waitUntil: 'networkidle' });
    // Owner decision 2: a character shows the selected version and assignments; the module's rules apply.
    await page.locator('.cg143-list li button.linklike', { hasText: 'Maya' }).first().click();
    await page.locator('[data-cg143-approval]').waitFor({ timeout: 8000 });
    ok(/selected version/i.test(await page.locator('[data-cg143-approval]').innerText()), 'decision 2: approval panel shows the selected version and assignments');
    await page.getByRole('button', { name: /Approve & Next/ }).click();
    ok(await page.waitForSelector('#cg143-problems >> text=/default look/', { timeout: 8000 }).then(() => true).catch(() => false)
      && (await page.locator('.cg143-item h4').innerText()).includes('Maya'), 'decision 2: same validation as Characters (default look) — focus stays on the item');
    await page.screenshot({ path: `${OUT}/desktop-approval.png`, fullPage: true });
    // Approve & Next on an eligible item (a dialogue line).
    await page.locator('.cg142-table button.linklike', { hasText: 'Dialogue' }).first().click(); await page.waitForTimeout(400);
    await page.locator('.cg143-list li button.linklike').first().click();
    await page.getByRole('button', { name: 'Next', exact: true }).click(); await page.waitForTimeout(300);
    await page.getByRole('button', { name: /Approve & Next/ }).click();
    ok(await page.waitForSelector('.note >> text=/^Approved: /', { timeout: 20000 }).then(() => true).catch(() => false), 'Approve & Next approved the current item');
    await page.getByRole('button', { name: /Approve All Eligible/ }).click();
    ok(await page.waitForSelector('.note >> text=/\\d+ approved/', { timeout: 8000 }).then(() => true).catch(() => false), 'Approve All Eligible reported its result');
    await page.screenshot({ path: `${OUT}/desktop-review.png`, fullPage: true });

    // 8. Reimport the same writing: identical → no duplicates
    await page.goto(`${BASE}/projects/${P}/story?composer=1`, { waitUntil: 'networkidle' });
    ok((await page.locator('.cg143-drawer textarea[wire\\:model\\.blur="source"]').inputValue()).includes('DOOR SLAMS.'), 'composer state persisted after navigation');
    await Promise.all([page.waitForURL(/preparation\/\d+/), page.getByRole('button', { name: /Prepare from the writing field/ }).click()]);
    await page.waitForLoadState('networkidle');
    ok(await page.isVisible('text=Identical to an earlier import'), 'reimport flagged identical (no duplicates)');
    await page.getByRole('button', { name: 'Discard preview' }).click().catch(() => {});

    // 9. Quick Load → ChatGPT prompt entry
    await page.goto(`${BASE}/projects/${P}/story`, { waitUntil: 'networkidle' });
    await page.evaluate(() => Livewire.dispatch('open-quick-load', { target: 'writing-source', type: 'any', multiple: true }));
    await page.locator('[data-cg143-ql-entry]').click();
    await page.locator('.cg143-drawer').waitFor();
    ok(true, 'Quick Load → ✦ ChatGPT prompt opens the composer');

    // 10. Denied access: another account cannot open this project's preparation.
    const other = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const op = await other.newPage();
    await op.goto(BASE + '/login');
    await op.fill('input[type=email]', 'admin@cgstudio.test');
    await op.fill('input[type=password]', 'password');
    await Promise.all([op.waitForLoadState('networkidle'), op.click('button[type=submit]')]);
    const resp = await op.goto(prepUrl);
    ok(resp && [403, 404].includes(resp.status()) || op.url().includes('/login'), `another account is refused (${resp ? resp.status() : 'no response'} ${op.url().includes('/login') ? 'login' : ''})`);
    await other.close();
  }

  // overflow and console
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  ok(overflow <= 0, `${name}: no horizontal overflow (${overflow}px)`);
  ok(errors.length === 0, `${name}: console errors ${errors.length}${errors.length ? ' — ' + errors.slice(0, 3).join(' | ') : ''}`);
  await page.screenshot({ path: `${OUT}/${name}-final.png` });
  await ctx.tracing.stop({ path: `${OUT}/${name}-trace.zip` });
  await ctx.close();
}
await browser.close();
fs.writeFileSync(`${OUT}/results.txt`, results.join('\n') + '\n');
console.log(results.join('\n'));
process.exit(results.some(r => r.startsWith('FAIL')) ? 1 : 0);
