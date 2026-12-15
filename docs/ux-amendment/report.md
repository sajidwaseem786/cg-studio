# CG Studio V1.40 — Responsive UX Amendment: implementation & acceptance report

**Date:** 15 Dec 2026
**Source:** `CG_Studio_Studio_Master_v1_40_Sticky_Preset_Assignment.html` (the authoritative visual and functional reference) and the "Fix the layout for desktop, Tablet and phone" prompt.
**Scope:** Quick Creation 03–08 and Project 16, 17, 19, 20, 21, 22, world, multicam, continuity, 23 and 24. The Admin Panel is unchanged (it is still deferred).

## 1. What was implemented

| Requirement | Implementation |
|---|---|
| Sticky "Apply an existing preset" launcher | `x-cgux-bar`, placed after the page header (and after the "How it works" guide) in the 17 workspaces. Its markup and text are taken from the prototype. It is sticky under the header from 1025 px wide; the header height is measured live (`--cgux-header-height`). |
| Collapsible preset drawer | `aside.cgux-drawer` in the layout, holding the Livewire component `Presets\Drawer`. Desktop: a right-side panel under the header that ends above the docked assignment. Tablet: a right overlay. Phone (≤ 740 px): a bottom sheet (86 dvh, safe-area inset, 16 px inputs so iOS does not zoom). Its content scrolls on its own (`overflow-y:auto; overscroll-behavior:contain`). Escape closes it and focus returns to the launcher. Opening and closing never resets its selections, and its open state survives navigation. |
| Same Universal Preset Manager | The drawer reads the central `library_presets`, filtered to the categories compatible with the workspace (`App\Support\Workspaces`), with the Category, Library, Choose preset and Merge / Replace / Selective controls. Visual cards in Quick Creation. "ⓘ Learn selected preset" opens the Mini Wiki. "⚙ AI model" shows the AI Generation Presets choice for the workspace's task. No second preset system. |
| Automatic input mapping | A preset fills the page's own preset loader for its field, or else the first free-text field. "Undo application" restores the previous values. Applying is free and saves or generates nothing (decision 27). |
| Sticky "Assign to production" | `x-cgux-assign` (`details.cgux-assign`), collapsed by default. On desktop `resources/js/cgux.js` docks it at the bottom of the workspace column: the prototype's dock script, adapted to change only attributes and CSS variables so Livewire updates are unaffected. When it is expanded, it grows upwards and the drawer ends above it. Placed on 03–08 (unassigned, Quick Creation never writes project data), 19 (the existing Script / Character / Scene / Shot fields), and 20 and 22 (read-only current shot context). |
| Prototype CSS | `#cgux-responsive-drawer-style` and `#cgux-sticky-assignment-style` appended verbatim to `resources/css/studio.css`. No existing rule was changed. |
| QC-SVG hotfix | The prototype's new Quick Creation artwork (hub tiles, styles, frames, camera motions, character and environment views, performance moves, audio presets) is in `App\Support\QuickArt`, copied verbatim. The hub has the "Universal Preset Manager" panel with "Open Preset Settings". |

## 2. Acceptance criteria (§6)

All results below are from executed tests. "Browser" means Playwright on Chromium 1259, Firefox and WebKit, measuring real bounding rectangles.

| # | Criterion | How it was verified | Result |
|---|---|---|---|
| 1 | Launcher visible at top / middle / bottom | Bar rectangle inside the viewport and under the header at three scroll positions; desktop sizes (≥ 1025 px) | **Passed** (3 browsers). On tablet and phone the launcher stays in the page flow, as in the prototype CSS (decision 28) |
| 2 | Assignment visible at every scroll position | Docked rectangle inside the viewport at three positions; inline below 1025 px | **Passed** |
| 3 | Both panels open and close | Drawer open / close / Escape; assignment summary toggle | **Passed** |
| 4 | Both open without overlapping | Drawer and assignment rectangles do not intersect, plus a regression test right after expanding | **Passed** after the fix in §4 |
| 5 | Drawer scrolls independently | `overflow-y:auto`; scrolling the drawer leaves the page scroll unchanged | **Passed** |
| 6 | All content accessible | No horizontal overflow; primary action reachable; drawer and assignment inside the viewport | **Passed** |
| 7 | Selections intact | Library filter kept after close and reopen | **Passed** |
| 8 | Resizing keeps data | 1920 → 1024 → 768 → 390 → 320 → 1920 with the drawer open: mode, typed text and drawer all kept | **Passed** |
| 9 | Phone: bottom drawer | Drawer bottom = viewport bottom, full width, at 430 / 390 / 375 / 320 | **Passed** |
| 10 | Touch and keyboard | Tap (Chromium, WebKit with touch emulation); Enter on the focused launcher | **Passed**. Firefox touch **not executed** (Playwright has no Firefox mobile emulation) |
| 11 | Escape closes and restores focus | Focus is on `.cgux-toggle` after Escape | **Passed** |
| 12 | No horizontal scroll | `scrollWidth ≤ clientWidth` at three scroll positions, 10 sizes | **Passed** |
| 13 | Generate / Save / Review accessible | First primary or submit action scrolled to the centre; `elementFromPoint` hits it (not covered by the dock) | **Passed** |
| 14 | Quick Creation does not modify project data | PHP: the Quick drawer creates or reads no project; the Project library is hidden; assignment fields are read-only | **Passed** |
| 15 | Preset application is free | PHP: balance unchanged, no AI generation, no preset rows; browser: balance unchanged after apply | **Passed** |
| 16 | Paid generation still needs a confirmed quote | Unchanged code paths; the existing quote tests are in the PHP suite | **Passed** (existing tests) |
| 17 | I10 / I11 still work | Existing I10 / I11 PHP tests; the dialogue studio and frames screens load without errors in 3 browsers | **Passed** |
| 18 | All routes accessible | Browser: every sidebar link of the Project and Quick Creation areas (46 routes) returns 200 in 3 browsers. PHP suite route tests | **Passed** for the routes that exist in the app. The 24 Admin Panel routes are deferred, so they were **not executed** |
| 19 | No console errors | Console and page errors collected on every page load | **Passed** |
| 20 | Design unchanged | Only additive CSS; side-by-side screenshots against the prototype (`screenshots/prototype` vs `screenshots/app`) | **Passed** (visual review). See §5 |

## 3. Test runs

| Suite | Executed | Passed | Failed | Skipped / not executed |
|---|---|---|---|---|
| PHP (`php artisan test`, full suite before the last drawer-view edit; PresetDrawerTest + VoiceStudioTest re-run after it: 21 passed) | 125 | 125 | 0 | 0 |
| — of which new `PresetDrawerTest` | 9 | 9 | 0 | 0 |
| Playwright final run (3 browsers): `responsive.spec.js` 17 × 10 × 3 = 510, plus `interaction.spec.js` 6 × 3 = 18 | 528 | 526 | 1 | 1 skipped (Firefox touch) |
| Re-run of the 1 failure plus drawer interactions (Chromium) | 3 | 3 | 0 | 0 |

- The single failure in the final run (Chromium, 08 Sound & Music, 1920×1080) was "Execution context was destroyed … navigation". I edited a Blade view during the run, and the Vite dev server reloaded the open page. The test passed when re-run; it was not an application defect.
- Per-size results (2,086 rectangle checks per browser, 0 failed) are in `responsive-acceptance-matrix.md`.

## 4. Defects found and fixed (§7 fix loop)

| Defect | Reproduction | Root cause | Fix | Regression test |
|---|---|---|---|---|
| WebKit at 2560×1440: the expanded assignment overlapped the open drawer (5 failures in the first WebKit run) | `node storage/app/playwright/dbg.mjs` with the Desktop Safari profile: the height variable sometimes stayed at the collapsed 49 px after the assignment opened | The dock measured the assignment only on the next animation frame, which WebKit sometimes delays | Measure immediately on the `toggle` event and in the mutation callback (`resources/js/cgux.js`) | `interaction.spec.js` "C4 regression …" (3 browsers, passing) |
| Dialogue & Performance listed "Character voice presets" while I12 was switched off | `VoiceStudioTest::test_disabling_i12_hides_it_and_keeps_existing_workflow_and_data` | The drawer did not respect the I12 flag | The `character_voice` category is hidden when Voice Studio is off | the existing test |

## 5. Visual regression

- `resources/css/studio.css`: the diff only appends the two prototype blocks. No existing selector was changed.
- Markup added to the existing pages: the launcher (after the page header), the drawer (layout), the assignment wrapper, the Quick tile artwork and the hub panel. No existing control was removed or renamed. On 19 Production Assets, the existing Script / Character / Scene / Shot fields now sit inside the collapsible "Assign to production" panel, as in the prototype.
- Side-by-side captures at 1920×1080, 768×1024 and 390×844 for 03 and 22: `screenshots/prototype/*` (the client HTML) and `screenshots/app/*`.
- Screenshots of all 17 workspaces: `screenshots/app/desktop` (1920×1080), `screenshots/app/tablet` (768×1024) and `screenshots/app/mobile` (390×844). The full set of 170 per browser run is written to `storage/app/playwright/screenshots` (not committed).

## 6. Limitations and items to confirm

- Decisions 26, 27, 29 and 30 in `docs/decisions.md` are **to confirm**: the empty "Project" library filter; the input mapping rules; read-only and unassigned assignment content; and screens with no preset input (23, 24, world, multicam).
- The prototype's AI-preset reference slots, demo quotation and "Attach creative configuration" in the drawer are demonstration features without a backend equivalent. Generation and quotes stay on each page, where the confirmed-quote flow already exists.
- The tests ran on Windows against the local demo data (project 8, shot 37, asset 201) and the local `php artisan serve`, without parallel workers. Real devices (an iPhone, an Android tablet) and real virtual keyboards were **not tested**; only emulation was.
- The supplied HTML is the updated Studio Master. It is kept in the project root and is not committed (4.9 MB client file); `reference/` was not changed.

## 7. How to run

```
php artisan serve            # and: npm run dev
npx playwright install       # first time only
npx playwright test          # all browsers; --project=chromium for one
node tests/browser/report.mjs  # rebuilds responsive-acceptance-matrix.md
php artisan test
```

## 8. Modified and new files

**New:**
- PHP: `app/Livewire/Presets/Drawer.php`, `app/Support/Workspaces.php`, `app/Support/QuickArt.php`
- Views: `resources/views/livewire/presets/drawer.blade.php`, `resources/views/components/cgux-bar.blade.php`, `resources/views/components/cgux-assign.blade.php`, `resources/views/livewire/quick/partials/assign.blade.php`, `resources/views/partials/cgux-shot-context.blade.php`
- JS: `resources/js/cgux.js`
- Tests: `tests/Feature/PresetDrawerTest.php`, `tests/browser/*`, `playwright.config.js`
- Docs: `docs/ux-amendment/*`

**Changed:**
- Layout and components: `resources/views/layouts/app.blade.php`, `resources/views/components/{pagehead,preset-field,quick-art,quick-media}.blade.php`
- Assets: `resources/css/studio.css` (append only), `resources/js/app.js` (import)
- Quick Creation views: hub, image, video, character, environment, performance, sound, partials/head
- Project views: storyboards/{board,panel}, shots/{show,bridges,tabs/frames}, assets/{library,show}, generation/{index,voices,workspace,tabs/video,tabs/takes}, world/previz, post/{index,proxies,review-player,review-queue,scene-player,titles}
- Other: `package.json` / `package-lock.json` (dev dependency `@playwright/test`), `docs/decisions.md`, `docs/implementation-status.md`, `docs/risks.md`

## 9. Git and rollback

- Branch: `ux-amendment-responsive`, based on `main` at `9dde8f6`. The commit reference is given in the hand-over message.
- Roll back by not merging the branch, or after merging with `git revert <commit>`. No migration or data change is involved, so a code revert is enough. Then run `npm run build` (or restart `npm run dev`).
