# Admin Panel: implementation report (V1.40, prompt W)

**Date:** 15 Dec 2026
**Branch:** `admin-panel`, created from `ux-amendment-responsive`
**Sources:**
- `reference/prompt-pack-v1.40/prompts/W_Work_On_Administration.txt`
- `reference/v1.40/CG_Studio_Admin_Panel_v1_40.html`. This prototype sets the look and the page texts.

The panel uses its own backend and UI at `/admin`. Studio users get a 403 on every admin page and action. Nothing in the panel collects payments, calls fal.ai or spends coins on its own.

## Acceptance results

| ID | Requirement | Result | Test |
|---|---|---|---|
| TE-05 | A Studio user who calls an admin endpoint is denied. No internal costs or secrets are returned. | Pass | `test_te05_studio_user_is_denied_every_admin_endpoint_without_internal_data`: all 24 routes return 403; Livewire mounts are refused; the key, provider rates and endpoint ids are absent from the response. Playwright also checked that `demo@cgstudio.test` gets 403. |
| VC-04 | An admin approves and publishes a visual revision. The Studio gets the new asset, and the creative configuration does not change. | Pass | `test_vc04_…`: a draft leaves the Studio unchanged. After "Approve & publish", `/wiki` shows the new text and artwork. The id, key, name, category and aliases stay the same. |
| VC-05 | A rollback restores the earlier approved visual and creates a new audited revision. | Pass | `test_vc05_…`: r3 restores r1, all 3 revisions are kept, and an audit row records the reason. |
| PR-10 | A public submission from an unprivileged user goes to pending moderation, and the user cannot approve it. | Pass | `test_pr10_…`: the preset is pending and hidden from other users; the owner has no admin access; a moderator cannot approve their own preset; editing an approved preset sends it back to pending. |
| FI-04 | An unknown price or a stale quote is blocked, or needs a refreshed confirmation. There is no free fallback. | Pass | `test_fi04_unknown_price_…`: an empty price blocks with "No price is set" and no request is sent. `test_fi04_price_revision_…`: a reason is required, backdating is refused, and a scheduled price applies from its effective date. `test_fi04_stale_quote_…`: the first submit after a price change is refused and the refreshed confirmation is accepted. |

Other tests in `tests/Feature/AdminPanelTest.php` cover:
- password re-confirmation;
- least-privilege roles;
- keeping the last Super Admin;
- suspension sign-out;
- the emergency stop, which blocks paid generation on the server;
- disabled models disappearing from the Studio;
- non-transferable credit adjustments;
- the append-only audit trail;
- the grant command.

## Commands run and their results

| Command | Result |
|---|---|
| `php artisan migrate` | `2026_12_22_100000_create_admin_panel_tables` ran on `cg_film` |
| `php artisan test tests/Feature/AdminPanelTest.php` | 19 passed (252 assertions) |
| `php artisan test` | First run: 142 passed, 2 failed. Both failures were older preset-sharing tests that expected a shared preset to be public at once. They were updated for PR-10, and those two files then gave 9 passed. |
| `php artisan test` (final) | **144 passed** (1431 assertions) |
| `node tests/browser/admin-smoke.mjs <dir>` | Opened all 24 pages at 1440×900 and 390×844 as the local Super Admin: HTTP 200, no console errors, no horizontal overflow. A dialog opened and closed through Livewire. The Studio user got 403. |
| `php artisan cgstudio:admin admin@cgstudio.test "Super Admin"` | Created a local test admin with password `password`, for this local database only |

## Pages

| Group | Page | What it does |
|---|---|---|
| Operations | Overview | Live counts, generation queue, alerts, world records, production health |
| | Generation jobs | Search and inspect jobs. Stop a running job (with a reason); it is never retried automatically. |
| | 3D world sessions | Read-only. Worlds are free local rehearsal. |
| | Collaboration & locks | Read-only leases and lock history. No admin force-unlock. |
| | Resolve exports | Manifest metadata. No media download. |
| AI & creative system | Model catalogue | Enable or disable each configured endpoint (with a reason). Disabled endpoints disappear from the Studio. |
| | Model capabilities | Declared capabilities, a "schema reviewed" flag and notes |
| | Recommendations | Default model per task, chosen only from eligible endpoints |
| | Prompt templates | Read-only (decision 32) |
| | Provider connections | Shows only whether `FAL_KEY` is configured. The key is never shown. |
| Commercial | Pricing & coins | Versioned revisions: a price (empty means unknown, which blocks generation), a reason and an effective date, plus a revision log |
| | Coin ledger | Transactions, audited credit adjustments (non-transferable) and a CSV export |
| | Plan pricing & budgets | The four plans (Free stays at $0 and solo), top-up and retention, budget policy. Existing grants are unchanged. |
| | Team wallet oversight | Read-only allocations and requests |
| | Reports & analytics | Measured aggregates and a CSV export |
| Content & community | Projects & assets | Metadata only |
| | Presets & moderation | Queue (pending first), decisions with a note, and new official presets |
| | Mini Wiki & localization | English text drafts. FR / HT / ES are marked "translation needed". |
| | Visual Catalogue | Draft, approve & publish (atomic), reject, roll back. Only static SVG is accepted. |
| Account & control | Users & workspaces | Suspend or reactivate. Only a Super Admin changes roles. |
| | Support desk | Cases referenced by job, export or preset id |
| | Security & email passcodes | Passcode policy (stored), admin re-confirmation window (enforced) |
| | Roles & audit | Role matrix, holders, append-only audit trail and its export |
| | Platform settings | Emergency paid-generation stop, public-sharing switch, budget and world caps |

## Separate administrator sign-in (added 17 Dec 2026)

- **The page:** `/admin/login` uses the Admin Panel's own style, with no Studio navigation.
- **Who can sign in:** only active accounts with an admin role. A Studio account gets the same error as a wrong password and stays signed out.
- **Redirects:** signed-out visits to any `/admin/*` page go to this page, and the panel's Sign out returns to it. The Studio keeps its own `/login`.
- **Password confirmation:** signing in here counts as the 30-minute password confirmation.
- **Limits and audit:** sign-in is limited to 5 attempts per email and network address, then a 5-minute wait. Successful and refused sign-ins are written to the audit trail.
- **Tests:** 3 new tests, so the admin suite is now 22 passed. The full suite is 147 passed. The browser smoke test now signs in through `/admin/login` and checks that the demo Studio account is refused there.

## How the Studio is affected

- **Prices and models.** `PriceBook` applies disabled models and effective price revisions to the Studio configuration on every request and before every queue job.
- **Stale quotes.** The `TrackPriceVersion` middleware and an `AiGeneration` creating-guard refuse a submit if prices changed after the user's last screen.
- **Emergency stop.** It is enforced in `FalClient::configured()` and `FalClient::submit()`, and the Studio shows the reason.
- **Preset sharing.** Sharing a preset now means "Submitted · pending moderation". Only moderated presets are visible to other users. Presets that were already public stay public (decision 33).
- **Plans and top-up values.** These come from the Admin Panel when they have been set; otherwise the V1.40 defaults apply.
- **Suspended accounts.** They are signed out on their next request.

## Changed files

**New:**
- Migration: `database/migrations/2026_12_22_100000_create_admin_panel_tables.php`
- Models: `app/Models/{AdminAudit,PlatformSetting,ModelOverride,PriceRevision,VisualCatalogueRevision,SupportCase}.php`
- Support classes: `app/Support/Admin/{Access,Audit,Platform,PriceBook,VisualRevisions}.php`
- Middleware: `app/Http/Middleware/{EnsureAdmin,BlockSuspendedUsers,TrackPriceVersion}.php`
- Components: `app/Livewire/Admin/*` (the base component, Confirm and the 24 pages)
- Views: `resources/views/livewire/admin/*`
- Layout and Blade components: `resources/views/layouts/admin.blade.php`, `resources/views/components/admin/*`
- Styles: `resources/css/admin.css`
- Command: `app/Console/Commands/GrantAdmin.php`
- Tests: `tests/Feature/AdminPanelTest.php`, `tests/browser/admin-smoke.mjs`
- This report

**Changed:**
- Routing, boot and build: `routes/web.php`, `bootstrap/app.php`, `app/Providers/AppServiceProvider.php`, `vite.config.js`
- Models: `app/Models/AiGeneration.php`, `app/Models/LibraryPreset.php`
- Services: `app/Services/Ai/FalClient.php`, `app/Services/Generation/GenerationService.php`, `app/Services/CoinWallet.php`
- Support: `app/Support/AiCatalogue.php`
- Studio components: `app/Livewire/Director/{Subscriptions,Wallet}.php`, `app/Livewire/Presets/{Library,Drawer}.php`
- Studio view: `resources/views/livewire/presets/library.blade.php`
- Seeder: `database/seeders/VisualCatalogueSeeder.php` (skips entries an admin has revised)
- Tests: `tests/Feature/{PresetLibraryTest,PresetToolsTest}.php` (PR-10 behaviour)
- Docs: `CLAUDE.md`, `docs/{decisions,implementation-status,risks}.md`

## Unresolved items (to confirm)

Decisions 31–39 in `docs/decisions.md`:
- **31:** email passcode or MFA for admins
- **32:** editable prompt templates
- **33:** existing public presets
- **34:** live catalogue sync and connection test
- **35:** studio markup, multi-camera rates and preset operation rates
- **36:** the role set
- **37:** credit adjustment rules
- **38:** admin media access
- **39:** paid realtime world sessions

The panel also does not yet include:
- payment and refund vendors;
- provider-invoice reconciliation;
- FR / HT / ES learning content;
- animation and audio media revisions in the Visual Catalogue.

## Rollback

1. Run `php artisan migrate:rollback --step=1`. This removes the admin tables and columns, including `users.admin_role`, `users.suspended_at` and the preset moderation columns.
2. Run `git revert <admin-panel commit>`, or do not merge the `admin-panel` branch.
3. Optionally, delete the local test account `admin@cgstudio.test`.
