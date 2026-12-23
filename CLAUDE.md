# CG Studio (CGFILMS) — agent instructions

Laravel 12 + Livewire 3 + Vite. MySQL `cg_film` (XAMPP). Tests: `php artisan test` (phpunit forces `FAL_KEY` empty — tests never spend money).

## Source authority (V1.40, effective 10 Dec 2026)
1. `reference/v1.40/CG_Studio_Studio_Master_v1_40.html` — exact appearance and current UI (locked baseplate).
2. `reference/v1.40/CG_Studio_Master_Product_Specification_v1_40.html` — approved behaviour.
3. A-to-Z guide, Preset Engineering guide, I10/I11 guide, Developer Addendum — proposed implementation.
4. `reference/prompt-pack-v1.40/` — phase prompts A–Z.
`reference/` is read-only and git-ignored. Never edit it. Verify with `python -I reference/v1.40/validation/verify_package.py`.

## Non-negotiables
- No redesign, rename or removal of approved UI. No unapproved features. Undefined behaviour → record in `docs/decisions.md` as **to confirm**, don't invent.
- Save / Release / Generate / Review / Action stay distinct. No automatic approval, no silent overwrite of approved versions — new results are new Pending versions.
- No paid provider calls (fal.ai), no real payments, no production deployment without separate explicit owner authorization. No automatic retries that spend money. Coins in the app are a local ledger, not real money.
- Never print or commit secrets (`FAL_KEY` lives in `.env`). No secrets in client JS, prompts, logs.
- Max 30 s per generation, no automatic segmentation. Max 5 speakers per dialogue shot (I11).
- Annotation marks (I10) are metadata — never baked into source or output media. Square X is the only source of the removal mask (white = remove, black = preserve).
- Quick Creation (routes 02–08 + My creations) was built on 13 Dec 2026 and the Admin Panel (24 routes under `/admin`, prompt W) on 15 Dec 2026, both at the owner's request. Admin pages extend `App\Livewire\Admin\AdminPage`; every admin write calls `authorizeWrite()` and `Audit::log()`. Grant roles with `php artisan cgstudio:admin {email} {role}`. Admins sign in at `/admin/login` (separate from the Studio `/login`).
- V1.41 (AM-001–017, `reference/v1.41/`) was built on 18 Dec 2026: Runware is a second provider (`RUNWARE_API_KEY`, routes need an admin capability check), InVideo / Resolve are packages only (no API). Filmmakers see coins only; USD stays in the Admin Panel. Worker: `php artisan queue:work --queue=ai-fal,ai-runware,default`. Decisions 41–54.
- V1.41.1 (AM-018–021, `reference/v1.41.1/`) was built on 19 Dec 2026: local media monitor & audio timeline (`x-media-monitor`, `resources/js/v1411.js`, local only, nothing uploaded or charged), Quick Load clear and auto-clear on navigation. Decisions 55–58.
- V1.41.2 (AM-022–043, `reference/v1.41.2/`) phase 1 was built on 19 Dec 2026: Production Toolbox + menu footer, no provider names in the filmmaker UI (`App\Support\ProviderText` — use it for any provider text or error shown to filmmakers), 120 s recording cap, carousel / list + watch in monitor. The rest is planned in `docs/v1.41.2-plan.md`. Decisions 59–64.
- V1.41.2 phase 2 (client directive, 20 Dec 2026): screenplay import (standard / Markdown / CSSP / pasted, `ScreenplayRecognizer`), CHR/ENV/PRP codes (`DisplayCodes`), preset layering + conflict policy (`Presets\PresetResolver` / `PresetStack`), environments with the 28-view catalogue, character looks shot → scene → default (`LookService`), five-stage `Workflow\Readiness` + "Complete stage & continue", H3 Max Reference Director (simulated only; `CG_H3_LIVE` off). Proposals stay off until the owner approves (`config/v1412.php`). Report: `docs/v1.41.2-delivery-report.md`. Decisions 65–74.
- V1.43 (AM-045I + AM-047, client directive 22 Dec 2026): ChatGPT prompt composer (`Livewire\Writing\Composer`, managed block), versioned writing templates in Admin → Prompts, import contract `cg-import/1.0` (`Services\Writing\ImportContract`), preparation preview / Quick Fill / review / rollback (`ProductionPreparer`, `PreparationReview`), DOOR SLAMS uncertain-cue queue. The integrated OpenAI path is simulation unless `CG_WRITING_LIVE` + `OPENAI_API_KEY` + an admin price are set; the paid smoke test needs owner authorisation. Owner decisions (23 Dec 2026): scenes → `analysis_scenes`, sound / music / blocking → `production_cues`, character / look approval through `CharacterService`, unique preset preselection. Report: `docs/v1.43-delivery-report.md`. Decisions 75–93.

## Conventions
- Prototype CSS lives verbatim in `resources/css/studio.css`; reuse its classes rather than inventing styles.
- Pages are Livewire full-page components with `#[Layout('layouts.app')]`. Sidebar: `resources/views/partials/studio-nav.blade.php`.
- Media goes through `App\Services\AssetService` (versioned assets, `approved_version_id`); log user actions with `Activity::log`.
- Status docs: `docs/implementation-status.md`, `docs/decisions.md`, `docs/risks.md`.
