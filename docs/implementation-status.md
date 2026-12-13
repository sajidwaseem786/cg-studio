# Implementation status — V1.40 update (11 Dec 2026)

Source authority: `reference/v1.40/` (see CLAUDE.md). Admin Panel and Quick Creation are **deferred by the Product Owner**.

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
- Admin Panel (24 routes) — Product Owner.
- Quick Creation (routes 02–08 and "My creations") — Product Owner.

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
