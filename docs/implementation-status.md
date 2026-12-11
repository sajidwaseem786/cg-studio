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
