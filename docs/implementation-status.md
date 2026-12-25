# Implementation status — V1.40 update (11 Dec 2026)

Source authority: `reference/v1.40/` (see CLAUDE.md). Quick Creation was built on 13 Dec 2026 and the Admin Panel on 15 Dec 2026 (see the end of this file).

## Built in this update
| V1.40 area | Route | Status |
|---|---|---|
| Sidebar regrouped to V1.40 groups (missing routes show SOON) | — | Done |
| Coin Wallet (starter vs purchased lots, team allocations, coin requests, ledger) | `/wallet` | Done — **simulated** top-ups |
| Subscriptions (Free/Basic/Professional/Studio, retention, storage) | `/subscriptions` | Done — **simulated** plan change, no payment |
| Scene Explanation (scope selector, versions) | `/projects/{p}/scene-explanation` | Done — AI suggestion is a local draft |
| Story Protection & Department Briefs | `/projects/{p}/story-protection` | Done (paid plans) |
| Collaboration (invites, assignments, section locks, force unlock) | `/projects/{p}/collaboration` | Done — single-user local; invites not emailed |
| Spending Watch | `/projects/{p}/spending` | Done |
| Production Overview | `/projects/{p}/generation/overview` | Done — batch generation with one combined quote + confirmation |
| Tips & Learn wiki (719 catalogue entries, 1263 aliases) | `/wiki` | Done — 225 definitions from the studio glossary, pending client review |
| Release notes | `/release-notes` | Done |
| Camera Movement Library (66 cards, "Use movement") | `/camera-movements` | Done |
| I10 Frame Review & Annotation (11 tools, findings, Square X mask PNG) | `/projects/{p}/shots/{s}/review/{frame}` | Done — Square X correction runs on FLUX.1 [pro] Fill with the mask (quoted, confirmed) |
| I11 Dialogue Studio (≤5 speakers, anchors, readiness) | `/projects/{p}/shots/{s}/dialogue-studio` | Done — Kling LipSync, one approved line per request (quoted, confirmed) |
| Multi-Camera Studio (master lock, 2–5 cameras, cut list, JSON/CSV export) | `/projects/{p}/multicam` | Done — Seedance reference video per camera (quoted, confirmed) |

## Deferred
- Nothing deferred any more: Quick Creation was built on 13 Dec 2026, the Admin Panel on 15 Dec 2026.

## Tests
`php artisan test` → all passing (includes `tests/Feature/V140FeaturesTest.php`). No test calls fal.ai.

## V1.40.1 — I12 Character Voice Studio (13 Dec 2026)
| Area | Route | Status |
|---|---|---|
| 12-step voice wizard (identity, authorization, method, room, scripts, record/upload, validation, coverage, configure, confirm, test, review/presets) | `/projects/{p}/voice-studio/{profile?}` | Done; flag `CGSTUDIO_I12` |
| Instant cloning (MiniMax voice-clone) + test lines (speech-02-hd) + STS (Chatterbox) | — | Wired; quoted and confirmed; clone + test line **live-tested 13 Dec 2026** (~$1.53); STS untested live |
| Professional training (ElevenLabs) | — | **Not connected**, shown as unavailable |
| Voice presets (identity / performance / combined, 12 standard performance presets) | `/presets` | Done |
| Integrations: Characters & Voices, Audio tab, I11, Review player, Overview readiness | — | Done |
| Speaker authorization + revocation enforced on every generation path | — | Done |

Full package: [docs/v1.40.1/README.md](v1.40.1/README.md). Tests: 104 passed.

## Quick Creation — routes 02–08 + My creations (13 Dec 2026)
Built at the Product Owner's request (previously deferred). Flag `CGSTUDIO_QUICK` (default on).

| Route | Path | Status |
|---|---|---|
| 02 Quick Creation | `/create` | Done (prototype page-02) |
| 03 Image Creation | `/create/image` | Done; FLUX.2 [pro] / [pro] Edit, quoted and confirmed; **real call untested** |
| 04 Video Creation | `/create/video` | Done; Kling 2.5 Turbo Pro / Kling O3 / Veo 3.1 Fast from a start (+ end) frame; **real call untested** |
| 05 Character Creation | `/create/character` | Done (free, versioned, explicit approval) |
| 06 Environment Creation | `/create/environment` | Done (free, "Approve location" saves a new approved version) |
| 07 Voice & Human Performance | `/create/performance` | Done; reference ≤ 30 s + consent → Recast / Wan Animate; **real call untested** |
| 08 Sound & Music | `/create/sound` | Done; ElevenLabs SFX V2, Stable Audio 2.5, ElevenLabs Music; **real call untested** |
| My creations | `/create/library` | Done (filter, inspect, approve / reject, reuse, download; import "Coming soon") |

Storage: one hidden workspace per user (`projects.kind = quick`), table `quick_creations`. Tests: `tests/Feature/QuickCreationTest.php` (12). Full suite 116 passed.

## V1.40 responsive UX amendment — sticky preset launcher + "Assign to production" (15 Dec 2026)
Source: `CG_Studio_Studio_Master_v1_40_Sticky_Preset_Assignment.html` (client file, project root, not committed) and the "Fix the layout for desktop, Tablet and phone" prompt. Report: `docs/ux-amendment/report.md`.
- **Sticky "Apply an existing preset" launcher** (`x-cgux-bar`) after the page header of the 6 Quick Creation and 11 Project workspaces. It is sticky under the header from 1025 px wide.
- **Preset drawer** (`aside.cgux-drawer` in the layout + Livewire `Presets\Drawer`): the right-side panel on desktop, a right overlay on tablet and a bottom sheet on phones up to 740 px. Escape closes it and focus returns to the launcher; the open state survives `wire:navigate`. It holds the same Universal Preset Manager (central presets, compatible categories, Merge / Replace / Selective, AI model choice). Applying is free and fills the page's inputs; it can be undone.
- **"Assign to production"** (`x-cgux-assign`): collapsed details on 03–08, 19, 20 and 22, docked at the bottom on desktop (`resources/js/cgux.js`).
- Prototype CSS appended verbatim to `resources/css/studio.css`. The QC-SVG Quick Creation artwork is in `App\Support\QuickArt`. The hub has a "Universal Preset Manager" panel.
- Tests: `tests/Feature/PresetDrawerTest.php` (9) and Playwright `tests/browser` (17 workspaces × 10 resolutions × Chromium / Firefox / WebKit, plus interaction and route tests). Run them with `npx playwright test` while `php artisan serve` and `npm run dev` are running.
- Decisions 26–30 (`docs/decisions.md`); 26, 27, 29 and 30 are to confirm.


## V1.40 Admin Panel (15 Dec 2026, prompt W)
Separate backend at `/admin` (24 routes + `/admin/confirm`), styled from `CG_Studio_Admin_Panel_v1_40.html`. Report: `docs/admin-panel/report.md`.

| Area | Pages | Status |
|---|---|---|
| Access | all | Done: separate sign-in page `/admin/login` (admins only, decision 40), admin roles (`users.admin_role`), 403 for Studio users (TE-05), password re-confirmation every 30 min (decision 31), suspended accounts signed out |
| Operations | Overview, Generation jobs, 3D world sessions, Collaboration & locks, Resolve exports | Done: live data. Jobs can be stopped with a reason. Worlds, locks and exports are read-only |
| AI & creative system | Model catalogue, capabilities, recommendations, prompt templates, provider connections | Done: enable/disable endpoints (the Studio hides disabled ones), schema-review notes, default model per task. Prompt templates are read-only (decision 32). Provider page shows only whether the key is configured |
| Commercial | Pricing, ledger, plans, wallets, reports | Done: versioned price revisions with reason and effective date (FI-04), audited credit adjustments, plan/top-up/retention overrides, read-only wallets, measured reports + CSV exports |
| Content | Projects, presets & moderation, Mini Wiki, Visual Catalogue | Done: metadata-only projects, moderation queue (PR-10), official presets, text drafts, visual revisions with atomic publish and rollback (VC-04/05) |
| Account & control | Users, support, security, roles & audit, platform settings | Done: suspend/reactivate, roles (Super Admin only), support cases, security policy, append-only audit + export, emergency stop, public-sharing switch |

## V1.41 Enhanced Production Workflow (18 Dec 2026)
Branch `v1.41`. Source: `reference/v1.41/` (AM-001 – AM-017, checklist R01–R20).

**Built**
- **Generation pipeline:** server quotes in coins (input hash, 15-minute expiry, used once), idempotency key per job, coin reserve / settle / release exactly once (debit switch off, decision 44), Job IDs `JOB-YYYYMM-000001` (atomic, never reused), 8 persisted progress stages, dependent jobs (end frame → video).
- **Providers:** `ProviderAdapter` with fal.ai and Runware adapters, `ProviderRouter` (single / balanced / cost / speed, category preference, daily limits, safe failover), separate queues `ai-fal` and `ai-runware`.
- **Quick Creation (03 / 04):** instant review with filmstrip, rejected results kept for reuse, Quick Load with compare (slider, side-by-side, toggle, fullscreen, synced zoom), inline start / end frames with swap and frame generation, 5–30 s durations, 66 visual camera movements, composition guides, gear menu.
- **My creations:** environment tabs (Quick Creation / each project), universal search, three card views with field toggles, ratings, pre-name and pagination, copy / validated move, import (128 MB), job history with month groups, filters, auto-deletion toggle and Delete All.
- **Projects:** Job queue shows Job IDs, month groups, Job ID / month / model filters, retention toggle and Delete All; Post export targets DaVinci Resolve or InVideo AI, includes subtitles / script / markers / metadata, validated timelines only, and reimport as a new Pending version.
- **Coins only for filmmakers (AM-013):** every generation estimate, confirmation and activity entry shows coins; USD remains in the Admin Panel.
- **Admin Panel:** Model catalogue editor (routes, lifecycle, default, inputs, durations, eligibility, fixed coins, Runware verification), Providers (fal.ai + Runware status, routing, category preference, enable switches, daily limits), Exports (Resolve / InVideo switches, objectives template). All writes need a reason and are audited.
- Commands: `cgstudio:history-retention {--dry-run}` (daily 03:15), `cgstudio:catalogue-sync`.

**Run the worker for both providers:** `php artisan queue:work --queue=ai-fal,ai-runware,default` (`composer dev` already does this).

**Not built:** see decision 51 (continuity warnings, override, per-camera guides, prompt mapping) and decision 54.

**Tests:** `tests/Feature/V141WorkflowTest.php` (19 tests).

## V1.41.1 — media monitor & audio timeline, Quick Load clear (19 Dec 2026)
Branch `v1.41`. Source: `reference/v1.41.1/` (AM-018, AM-018A, AM-019, AM-020, AM-021).

**Built**
- **Media monitor** (`x-media-monitor`, `resources/js/v1411.js`) on routes 04, 07, 08, 17, 21–25, Multi-Camera and Sequence Assembly. It provides:
  - local video load and clear; play / pause; step by frame or second; reference FPS 24 / 25 / 30 / 60; timecode and frame count
  - seek bar; start / end; speed 0.25–2×; loop; rule of thirds; full screen; capture frame
  - five audio tracks (Dialogue, Voice-over, SFX, Ambience, Music) plus "Add audio track". Each track has offset, mute, solo, volume and a clip bar with playhead, all synced to the video preview.
  - "Clear all temporary media" and the 128 MB limit
- **Auto-clear on navigation** (decision 57), shared with Quick Load.
- **Quick Load:** "Clear Quick Load" clears the search, filters and selection; remembered filters follow to another page only when auto-clear is off.
- **Quick Video:** the start frame now has "Remove" like the end frame. It clears only that input.

**Not built:** the addendum's pending list (decision 58).

**Tests:** `tests/Feature/V1411MediaMonitorTest.php` (4 tests). Checked in headless Chromium: load audio, offset, play, step, end, clear one track, auto-clear on / off across `wire:navigate`. No console errors.

## V1.41.2 — locked delta, phase 1 (19 Dec 2026)
Source: `reference/v1.41.2/`. Plan and requirement-by-requirement status: `docs/v1.41.2-plan.md`.

**Built:** Production Toolbox sidebar group and menu footer (AM-043), provider branding removed from filmmaker screens (AM-040), 120-second recording cap (AM-023), carousel / list preference and "Watch in monitor" for takes and Quick results (AM-042 / AM-039). AM-041 is already met (no LingBot World 2 in the catalogue).

**Not built:** the rest of AM-022 – AM-043 (see the plan); several items wait for client input (decisions 59–64).

**Tests:** `tests/Feature/V1412WorkflowTest.php` (6 tests).


## V1.41.2 — missing requirements, phase 2 (20 Dec 2026)
Built from the client's implementation directive. Detail, traceability, tests and owner decisions: `docs/v1.41.2-delivery-report.md`.
- **Screenplay**: import / paste in four formats with an editable preview, duplicates with dependency-protected removal and restore, Mini Wiki (WIKI-SCR-001 / 002), approved descriptions loaded into characters, environments, props and empty Director Vision fields with a change review.
- **Production records**: CHR / ENV / PRP codes; Environments page with settings, master reference and the proposed 28-view catalogue (upload / Quick Load / review now, AI generation after owner approval).
- **Presets**: several presets per shot, scene, sequence or project as tags, conflict review, Smart Sliders (admin-editable), compiled instruction with sources.
- **Looks**: facial hair and condition fields, duplicate, shot appearance, confirmation before replacing.
- **Workflow**: five main stages with one readiness service, "Complete stage & continue" on stage pages, stage cards on Production Overview, toolbox return restores scroll.
- **H3 Max Reference Director**: native page with quote, reservation, bounded session and reconciliation — simulated only.
- Tests: `tests/Feature/V1412MissingRequirementsTest.php` (28). Migration: `2026_12_26_100000_v1412_missing_requirements`.

## V1.43 — AM-045I prompt injection + AM-047 automatic preparation (22 Dec 2026)
Full report: `docs/v1.43-delivery-report.md`. Decisions 75–86.

| Area | Status |
|---|---|
| ChatGPT composer drawer (Story & Synopsis, Quick Load, Quick Creation), managed block, Settings preview / edit / copy / apply | Done; verified in tests and a real browser |
| Writing templates in Admin → Prompts (versioned, publish / rollback, audited) | Done; tested |
| Import contract `cg-import/1.0` (strict schema, validation, fixtures; `php artisan cgstudio:import-contract`) | Done; tested |
| Preparation preview → Quick Fill All → drafts, reimport diff, rollback | Done; tested and browser-checked |
| Review: counts, exceptions, Fine-tune / Swap / Suggest / Edit / Restore / Next / Approve & Next, bulk changes | Done; tested |
| DOOR SLAMS fix + uncertain cue queue | Done; regression test failed before the fix and passes after |
| Integrated OpenAI path | Simulation only. Live adapter built, but off (`CG_WRITING_LIVE`); no live call made |
| Live smoke test (`cgstudio:writing-smoke`) | Skipped; pending owner authorisation |
| Owner decision 1: scenes saved in screenplay scene records; sound, music and blocking in `production_cues` (shown in the shot audio tab and the 3D World) | Done (23 Dec 2026); tested |
| Owner decision 2: character and look approval from Preparation through `CharacterService` (same checks, version token, audit) | Done; tested |
| Owner decision 3: unique compatible preset preselected as an editable draft (swap / clear before Quick Fill) | Done; tested |
| Client demo fixture `demo/example.txt` (3 / 2 / 2 / 1 / 4 / 2) through the real parser | Done; tested |
| Paid synthetic test, capped at US$1.40 (`--max-usd`) | **Run once 23 Dec 2026**: completed, US$0.1238, 17 of 176 coins; validator fixed and stored answer re-imported (preview #14) without resubmission; live off again |
