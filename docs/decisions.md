# Decisions

Decided by the developer on 11 Dec 2026 at the Product Owner's request ("choose what is better"), based on the
V1.40 prototype's model catalogue and the product specification. Each can be reversed by the client.

| # | Question | Decision | Why |
|---|---|---|---|
| 1 | Batch paid submission (Production Overview) | **Enabled.** Selected Ready jobs get one combined quote and one explicit confirmation; each job is sent once, no automatic retries, results are new pending versions. | Spec keeps Generate distinct and confirmed; one confirmation for a visible total satisfies that. |
| 2 | Mask model for I10 Square X | **FLUX.1 [pro] Fill** (`fal-ai/flux-pro/v1/fill`), $0.05 per output megapixel (rounded up). The Square X mask PNG is the only mask source. | True mask-based fill keeps everything outside the mask; the edit models in the prototype cannot take a mask. |
| 3 | I11 lip-sync provider | **Kling LipSync** (`fal-ai/kling-video/lipsync/audio-to-video`), the prototype's own choice. One approved line per request (targeted lip sync, as in the prototype), $0.014 per source second billed in 5 s steps. Source take 2–10 s. | Prototype names it; no provider offers verified per-face targeting, so multi-speaker shots run one speaker at a time and are reviewed. |
| 4 | Multicam reference-video model | **Seedance 2.0 Fast reference-to-video** (`bytedance/seedance-2.0/fast/reference-to-video`), the prototype's candidate. 720p, $0.14515 per output second with a video reference. Master 2–15 s. | Accepts the locked master as @Video1 and a written camera description. |
| 5 | Coin ↔ money | 1 coin ≈ CAD 0.01 (the 1,000-coin pack is CAD 9.99). Quotes stay in fal.ai USD. Real fal.ai jobs do **not** debit coins until real payments exist. | Coins can't be bought for real yet; debiting them would block paid work after the free 150. |
| 6 | Real payments, email invitations, real multi-user | **Stay simulated.** | CLAUDE.md non-negotiable: needs separate explicit owner authorization. |
| 7 | Story approval location | Stays on the Story page. | Matches the V1.40 prototype flow. |
| 8 | Translations FR / HT / ES | **Deferred.** Language menu kept; English text only. | No translated strings were supplied; machine translation of UI copy would be unreviewed. |
| 9 | 225 empty catalogue definitions | Filled from a studio glossary (`database/data/visual-catalogue-definitions-v1_40.json`), labelled "Studio glossary — pending client review". Client text is never replaced. | Standard film terms; the client's catalogue file stays untouched. |
| 10 | Quick Creation scope | Routes 02–08 plus "My creations": **built 13 Dec 2026** at the Product Owner's request (see decisions 19–25). | Previously deferred. |
| 11 | Beats in Scene Explanation | Action scope uses shot actions. | Beats are not modelled in the data. |

## Still for the client
- Review the 225 studio glossary definitions.
- Confirm the four model choices above before the first paid run (prices were taken from fal.ai on 11 Dec 2026 and can change).

## V1.40.1 — I12 decisions
| # | Topic | Decision | Reason |
|---|---|---|---|
| 12 | Instant cloning provider | **MiniMax voice-clone on fal.ai** (`fal-ai/minimax/voice-clone`), $1.50 per clone; lines on `speech-02-hd` ($0.10 / 1k chars) | Uses the existing fal.ai connection and the MiniMax voices already in V1.40 |
| 13 | Professional training | **ElevenLabs PVC, not connected**: shown but blocked | Needs a new account, a subscription and speaker verification. **To confirm** with the owner |
| 14 | Speech-to-speech | **Chatterbox STS** (`fal-ai/chatterbox/speech-to-speech`), $0.015/min, with reference samples | Only STS on the existing connector; EN validated |
| 15 | Coin display rate | 137 coins = $1 (`CGSTUDIO_COINS_PER_USD`) | Consistent with decision 5 (1 coin ≈ CAD 0.01) |
| 16 | Admin Panel settings for I12 | Server config (`config/cgstudio.php` → `voice_studio`) | The Admin Panel is deferred |
| 17 | Preset sharing | Private only; sharing allowed only with the speaker's sharing permission, and there is no public library | Public moderation belongs to the deferred Admin Panel. **To confirm** |
| 18 | Haitian Creole | Allowed and labelled "not validated" | MiniMax has no HT language boost. **To confirm** after a native test |


**Still for the client (I12)**
- Approve a real test spend (about $1.50 clone + a few cents) to validate I12 end to end.
- Native-speaker review of the FR/ES/HT training scripts.

## Quick Creation decisions (13 Dec 2026)
| # | Topic | Decision | Reason |
|---|---|---|---|
| 19 | Where standalone creations live | One hidden personal workspace per user (`projects.kind = quick`), never listed in Projects; table `quick_creations` for My creations | Reuses versioned assets, private file access, storage quota and the generation queue without a second media system |
| 20 | Missing inputs in the prototype | Added only what a provider needs: a description field (03, 04, 08), reference / frame / target pickers with upload (03–07), and a model selector in the existing "Selected AI model" control (03, 04) or in the settings panel (07, 08) | The prototype's own "How it works" text asks for a description and references; providers cannot run without them |
| 21 | Sound & Music models | Ambience / SFX → ElevenLabs Sound Effects V2 ($0.002/s, ≤ 22 s, removed by fal.ai on 1 Feb 2027); Music → Stable Audio 2.5 ($0.20 per clip, default) or ElevenLabs Music ($0.60 per started minute). 30 s cap | Cheapest models with duration control on the existing fal.ai connection. **To confirm** |
| 22 | Image reference strength | Translated into prompt wording (close / guide / loose); FLUX.2 has no strength parameter | Keeps the approved slider without inventing a provider setting. **To confirm** |
| 23 | "Open Director Vision" in Quick Creation | Opens the Camera movements library (the visual camera options); the full Director Vision needs a project shot | No standalone Director Vision exists. **To confirm** |
| 24 | Character / environment approval | Character: "Save new version" (pending) + separate "Approve vN"; Environment: the prototype's single "Approve location" saves and approves a new version. Earlier versions are archived, never deleted | Save and Approve stay distinct; previously approved looks remain available |
| 25 | Project import | Stays "Coming soon" (as in the prototype) | Not approved yet |

**Still for the client (Quick Creation)**
- Confirm decisions 21–23.
- Approve a small paid test (about $0.03 image, $0.04 sound) before the first real Quick Creation run.

## V1.40 responsive UX amendment (15 Dec 2026)
Source: `CG_Studio_Studio_Master_v1_40_Sticky_Preset_Assignment.html` + "Fix the layout for desktop, Tablet and phone" prompt.

| # | Topic | Decision | Reason |
|---|---|---|---|
| 26 | Preset drawer content | The drawer shows the existing Universal Preset Manager: the central `library_presets` (filtered to the workspace's compatible categories) and the AI Generation Presets model choice. There is no second preset store. The "Project" library filter is empty because presets are not stored per project. **To confirm** | §4 of the prompt: "Do not create a second preset system" |
| 27 | Automatic input mapping | A preset fills the page's own per-field preset loader for its field (the same `preset-picked` event as the visual picker). If there is none, it fills the first free-text field (description / prompt / notes). Merge appends text, Replace replaces it, Selective lets the user tick inputs. Nothing is saved or generated, and "Undo application" restores the previous values. **To confirm** | The prototype applies saved configurations to its demo state; the app's inputs are its real forms |
| 28 | Launcher on tablet / phone | Sticky only from 1025 px wide, as in the prototype CSS. On tablet and phone the launcher sits in the page flow, under the page header | Copied from the approved prototype (`@media screen and (min-width:1025px)`) |
| 29 | "Assign to production" content | Quick Creation 03–08: unassigned, with read-only fields and "Import to a project · Coming soon" (decision 25), so Quick Creation never writes project data. 19 Production Assets: the existing Script / Character / Scene / Shot fields, saved with "Save details". 20 and 22: read-only current shot context. **To confirm** | The prototype's assignment selectors are demo data; this keeps the real associations without inventing new links |
| 30 | Workspaces with no preset input | 23 Timeline, 24 Finishing, world, multicam: the drawer lists compatible presets but reports "This screen has no input that accepts … presets" (Selective still lets the user pick a free-text input where one exists). **To confirm** | The prototype "applies world configuration" to demo data that has no counterpart here yet |


## V1.40 Admin Panel (15 Dec 2026)
Source: `reference/prompt-pack-v1.40/prompts/W_Work_On_Administration.txt` + `reference/v1.40/CG_Studio_Admin_Panel_v1_40.html`.

| # | Topic | Decision | Reason |
|---|---|---|---|
| 31 | Administrator verification | Admins re-enter their password every 30 minutes (configurable in Security), with an attempt limit. Email passcodes / MFA are stored as a proposed policy but not sent. **To confirm** | No mail provider is approved; the prototype sends no email |
| 32 | Prompt templates | Shown read-only (the compilers are versioned in code). Editing from the panel is disabled. **To confirm** | Editable templates could override locked identity / safety rules; not specified |
| 33 | Existing public presets | Presets that were already public before moderation existed stay public. New shares and content edits of public presets go to "Pending review". **To confirm** | Avoid silently hiding presets users already shared |
| 34 | Catalogue sync, provider connection test, "Add candidate" | Shown disabled. No network calls from the Admin Panel. **To confirm** | A live sync / test calls fal.ai; not authorized |
| 35 | Studio markup, multi-camera rates, preset operation rates | Not configurable yet. Prices are the provider USD rates with versioned revisions; an empty price means "unknown", which blocks generation. **To confirm** | The prototype marks its rates as illustrative; no approved commercial terms |
| 36 | Roles | Seven roles from the prototype `allowed` map. Every admin can read every page; writes follow the role. Only a Super Admin changes roles; the last active Super Admin cannot be removed. The first Super Admin is granted from the server console (`cgstudio:admin`). **To confirm** | Least privilege, as in prompt W |
| 37 | Credit adjustments | Admin credits are non-transferable coins (never purchased, shareable coins) and cannot take a balance below zero. **To confirm** | Coins are a local ledger; avoid creating transferable value |
| 38 | Admin media access | The panel shows project metadata only; no admin download of private media. **To confirm** | Prototype: "no unauthorized private media access" |
| 39 | 3D world sessions | Read-only list of local rehearsal worlds (free). There are no paid realtime sessions to stop yet. **To confirm** | Realtime world provider is not connected |
| 40 | Separate administrator sign-in | `/admin/login` is its own page in the Admin Panel style. It signs in only active accounts with an admin role; a Studio account gets the same error as a wrong password and is not signed in. Signed-out visits to `/admin/*` go there, and admin Sign out returns there. Sign-in counts as the 30-minute password confirmation. 5 attempts per email and address, then a 5-minute wait. **To confirm** | Requested by the owner (17 Dec 2026); the Admin Panel prototype has no sign-in screen |

**Still for the client (Admin Panel)**
- Confirm decisions 31–40.
- Choose who gets the first Super Admin role on the server (`php artisan cgstudio:admin email "Super Admin"`).


## V1.41 Enhanced Production Workflow (18 Dec 2026)
Source: `reference/v1.41/Claude_Master_Implementation_Prompt.md` (AM-001 – AM-017) + `Acceptance_Checklist.md` (R01–R20).

| # | Topic | Decision | Reason |
|---|---|---|---|
| 41 | Runware integration | Runware is a second provider (`RUNWARE_API_KEY`, queue `ai-runware`) for Quick image and video jobs. The REST contract (task array, async delivery, polling by task UUID, `conflictTaskUUID`, cost) comes from the Runware docs read on 18 Dec 2026. Fields for reference images and first / last frames were **not verified**, so a Runware route is used only after an administrator records a capability check in the Model catalogue. No Runware call has been made. **To confirm** | AM-004 / AM-005: "Verify named models and capabilities against provider docs before enabling" |
| 42 | InVideo AI | InVideo AI has no API keys (sign-in through its own MCP server or CLI only). CG Studio builds an InVideo package (media in shot order, script, SRT subtitles, markers, metadata, a brief with branding, Director Vision, aspect, duration and editing objectives). The filmmaker uploads it to InVideo. No `.env` key. **To confirm** | AM-008: "Direct integrations contingent on verified API support" |
| 43 | DaVinci Resolve | No cloud API. The package includes FCPXML and EDL only when they pass validation (well-formed XML / CMX 3600 header and events); media, subtitles, script, markers and metadata are always included. AAF is not produced. **To confirm** | AM-008: "timeline interchange XML/AAF/EDL only when validated" |
| 44 | Coin debit | Quotes, reservation, settlement and release are built and tested, but actual wallet debit for generation stays off (`CGSTUDIO_DEBIT_GENERATION=false`) until commercial rates are approved. **To confirm** | AM-013: "Commercial rates are not finalized" |
| 45 | Coin price | Filmmakers see coins only (provider USD × `coins_per_usd`, rounded up), or a fixed coin price per unit set in the Model catalogue. Subscription and top-up prices (CAD) stay on the billing pages. **To confirm** | AM-013 |
| 46 | Quote expiry | A server quote is valid 15 minutes (`config cgstudio.coins.quote_minutes`), can be used once, and any change to the inputs, model or prices needs a new quote. **To confirm** | Not specified |
| 47 | Duration steps | Quick Video offers 5, 10, 15, 20, 25 and 30 s; steps a model cannot do are disabled. Veo 3.1 (4 / 6 / 8 s) therefore has no Quick Video duration. **To confirm** | AM-015 five-second steps vs provider limits |
| 48 | History retention | Rolling 5 calendar years from creation, checked daily at 03:15 (`cgstudio:history-retention`), months grouped in UTC. Purging clears the job's prompt and parameters and keeps the Job ID, coins, audit records and the generated media (provenance is copied to the asset version first). **To confirm** | AM-017; "document a consistent timezone" |
| 49 | Production prefix | A project's pre-name is the initials of its title (e.g. "The Last Harbour" → TLH) followed by the existing scene / shot hierarchy. There are no Episode / Sequence levels in the data, so they are not in the name. Approved names never change. **To confirm** | AM-012 |
| 50 | Upload limit | 128 MB per file (`CGSTUDIO_MAX_UPLOAD_MB`). PHP must allow it: `upload_max_filesize=130M`, `post_max_size=140M` (XAMPP is at 40M). **To confirm** | Non-regression constraint "Preserve 128 MB per-file upload" |
| 51 | Composition guides | CMP-001 thirds, CMP-002 180° line, CMP-003 headroom, CMP-004 lead room are browser overlays (remembered per browser) on Quick Creation, My creations, compare, storyboard panels, shot frames and frame review. They link to the existing Mini Wiki entries. Continuity warnings, director override, per-camera guide controls and prompt mapping are **not built yet**. **To confirm** | AM-011 lists them as optional; behaviour not specified |
| 52 | Routing | Default: single provider, fal.ai. Failover only after a definite refusal (never in single mode); an uncertain submission is reconciled by its task UUID first. Daily spending limits are in USD (admin only). **To confirm** | AM-005 |
| 53 | Transfer | Copy is the default; Move is allowed only when the item is not approved, delivered, linked or generating. Cross-environment items must be copied before use. **To confirm** | AM-007 / AM-014 |
| 54 | Not built in this update | 3D asset-library import (AM-014 "3D" items), Runware live connection test, catalogue live sync. **To confirm** | Need provider evidence or owner authorization |

**Still for the client (V1.41)**
- Confirm decisions 41–54.
- Provide `RUNWARE_API_KEY` and authorize the first paid Runware test before any Runware route is verified and enabled.
- Approve commercial coin rates before `CGSTUDIO_DEBIT_GENERATION` is switched on.

## V1.41.1 media monitor & Quick Load clear (19 Dec 2026)
Source: `reference/v1.41.1/CG_Studio_V1_41_1_Addendum.md` (AM-018, AM-018A, AM-019, AM-020, AM-021) + prototype `CG_Studio_Studio_Master_v1_41_1.html` (`#cg1411-media`, Quick Load changes in `#cg141-extension`). The addendum names the amendments but gives no text for each one, so the build follows the prototype.

| # | Topic | Decision | Reason |
|---|---|---|---|
| 55 | Where the monitor appears | Routes 04 Video, 07 Voice & Performance, 08 Sound & Music, 17 Director Vision (camera tabs), 21 Dialogue (voices, audio and performance tabs), 22 Final Video, 23 Timeline (review pages), 24 Finishing (post index, titles, proxies), 25 Preview & Delivery (export), Multi-Camera and Sequence Assembly. It sits after the preset bar. **To confirm** | Prototype route list `['04','07','08','17','21','22','23','24','25','multicam','continuity']` |
| 56 | Local only | Video and audio open as object URLs in the browser tab. Nothing is uploaded, saved to assets, charged, separated or mixed. "Capture frame" downloads a PNG to the device and is not added to My creations. Frame stepping uses the chosen reference FPS (approximate). **To confirm** | Addendum "Prototype" scope; pending items are listed below |
| 57 | Auto-clear on navigation | One device setting (`localStorage cg1411.auto`, default on), shared by the monitor and Quick Load. On: leaving a page clears its monitor media and Quick Load filters. Off: monitor media stays for that page URL (a different shot or scene starts empty) until the tab is reloaded, and Quick Load filters carry over. "Clear" clears only its own input (video, one track, or Quick Load search / filters / selection). Loaded page inputs, assets, jobs and saved assignments are never changed. **To confirm** | AM-018 / addendum acceptance "clear only target input", "route/context reset with toggle on/off" |
| 58 | Not built (addendum "Pending") | Shared state with the existing Motion and load panels, exact source FPS / VFR decoding, original audio track controls, waveform, trim / split / fades, rename / hide / remove / lock, drag placement, stem / mix export, authorized Quick Load sources, AI separation quote, persistent settings and saved assignments. **To confirm** | Listed as pending by the client |

**Still for the client (V1.41.1)**
- Confirm decisions 55–58, and send the full text of AM-018 – AM-021 if it differs from the prototype.
- Functional browser testing (playback, frame accuracy, audio sync / drift, mobile / desktop) is owned by the developer, as the addendum states.

## V1.41.2 locked delta — phase 1 (19 Dec 2026)
Source: `reference/v1.41.2/Implementation_and_Acceptance.md` (AM-022 – AM-043). Full status and plan: `docs/v1.41.2-plan.md`.

| # | Topic | Decision | Reason |
|---|---|---|---|
| 59 | Production Toolbox & menu footer | Asset Library, Storage, Project Folders, Assignments & Assets, 3D World and Multi-Camera move to a "PRODUCTION TOOLBOX" group (prototype order). The footer is labelled with the previous / next menu item instead of "Previous / Next stage". It skips toolbox items and never completes a stage. Toolbox pages offer "↩ Return to" the last workflow page. The "five-stage main workflow" and readiness checks are **not built** (stages not defined). **To confirm** | AM-043, AM-024–031 "previous/next menu distinct from next stage", prototype sidebar |
| 60 | Provider branding | Filmmaker-visible text never names fal.ai or Runware: labels, help, confirmations, model names (catalogue label or the ID without its prefix) and errors (`ProviderText::neutral`). The Admin Panel and stored errors keep the provider wording. Model makers (Kling, FLUX, MiniMax…) are model names and stay. **To confirm** | AM-040 |
| 61 | Recording limit | 120 s applies to microphone recordings in the Character Voice Studio. Recording auto-stops in the browser and the server refuses longer recordings. Uploaded files are not capped. **To confirm** | AM-023 |
| 62 | Provider IDs in page data | Hidden form values and Livewire data still use catalogue keys such as `fal-ai/…`. Replacing them needs internal aliases and a migration of stored jobs and presets. **To confirm** | AM-040 "inspect all UI and network error surfaces" |
| 63 | Carousel / list | One device preference (`cg142-layout`, default carousel as in the prototype). Built for Final Video takes and Quick Creation results. "Watch in monitor" plays a version in the media monitor without changing the current, linked or approved version. Other version lists are pending. **To confirm** | AM-042, AM-039 |
| 64 | LingBot World 2 · H3 Max Reference Director | LingBot World 2 is not in the catalogue (nothing to remove). H3 Max Reference Director is **not built**: its schema, limits and price must be verified from provider documentation, and a paid test needs owner authorization. **To confirm** | AM-041, AM-040 |

**Still for the client (V1.41.2)**
- The original amendment register for AM-024 – AM-031 (the handoff says the numbering is not recoverable).
- The 28 environment view types (AM-022), the five main workflow stages and their readiness checks (AM-043), and the preset conflict rule (AM-024–031).
- Whether "visual look" (AM-035) means a character look or a film / colour look.
- Provider documentation for H3 Max Reference Director, and authorization for one paid test.

## V1.41.2 missing requirements directive (20 Dec 2026)
Source: client directive *CG_Studio_V1_41_2_Claude_Master_Implementation_Prompt*. Full report: `docs/v1.41.2-delivery-report.md`. Decisions 59, 64 are superseded where noted.

| # | Topic | Decision | Reason |
|---|---|---|---|
| 65 | AM-024–031 source | Built from the directive's *reconstruction*, not the lost original register. Traceability in the delivery report. **To confirm** | Directive §04 |
| 66 | CSSP | Proposed tag syntax (`[SCENE 01] Title`, `[LOCATION]`, `[TOD]`, `[CHARACTER] NAME — description`, `[DIALOGUE NAME] (paren) text`, `[VO NAME]`, `[OS NAME]`, `[CAMERA]`, `[SOUND]`, `[PROP]`, `[TRANSITION]`), documented in the Mini Wiki. **To confirm** | No CSSP specification exists |
| 67 | Screenplay import | Deterministic and free; preview first; the original text is stored unchanged as a project asset; commit creates an analysis in "Ready for review" so approval stays in the existing workspace. Duplicates (hash or normalized hash) need "Import as a new version". Removal refused while anything depends on it; removed imports can be restored. | AM-025, AM-027 |
| 68 | Readable codes | CHR / ENV / PRP-001 per project from a locked counter that only grows (no reuse); codes never change on rename; relations keep numeric ids. | AM-028 |
| 69 | Preset conflict policy | manual > shot > scene > sequence > project > user > system; protected (locked / approved) values first; same-level conflicts stay unresolved until the person chooses; additive properties combine. Built as a separate class; `CG_PRESET_POLICY_ACTIVE` off. **Pending owner approval** | Directive §07 |
| 70 | 28 environment views | The directive's proposed catalogue, every entry with id, description, SVG, orientation, camera guidance, categories, requirements, instruction, tags, status. Upload / Quick Load / review work now; AI generation refused until `CG_ENV_VIEWS_ACTIVE`. **Pending owner approval** (supersedes the AM-022 part of 59/64) | Directive §05 |
| 71 | Five stages | Create Story · Prepare Production · Direct the Film · Generate & Review · Finish & Deliver, one `Readiness` service on real data. Stage 03 "released" = shot status Approved; Stage 05 "delivery check" = a ready export package; subtitles not applicable (no requirement stored). Final delivery: project owner or an accepted Director / Assistant Director member. **To confirm** (supersedes the stage part of 59) | Directive §06 |
| 72 | Visual look | Character appearance and continuity, not colour grading. Effective look: shot → scene → default; identity stays on the character; replacing an assignment lists the affected scenes / shots and needs confirmation. | Directive §08 |
| 73 | H3 Max Reference Director | Native page with quote → confirmation → reservation → bounded session (≤ 30 s) → reconciliation; idempotent start; disconnect sweep; no automatic restart. Simulated driver only: the provider's WebRTC session has no documented server-side budget cap, so live stays off (`CG_H3_LIVE`). Price comes from `FAL_PRICE_H3_DIRECTOR` (never hard-coded). **To confirm** (supersedes the H3 part of 64) | Directive §09 |
| 74 | Compact icon buttons | `x-icon-btn` used on new screens only; replacing text buttons on approved screens waits for owner approval per screen. **To confirm** | AM-026 vs. "no redesign" |

## V1.43 — AM-045I prompt injection + AM-047 automatic preparation (22 Dec 2026)
Source: client directive *CG_Studio_V1_43_Claude_Master_Implementation_Prompt* (approved scope AM-045I and AM-047 only). Report: `docs/v1.43-delivery-report.md`.

| # | Topic | Decision | Reason |
|---|---|---|---|
| 75 | "Existing ChatGPT entry" | The copyable ChatGPT prompts of the screenplay formatting guide (WIKI-SCR-001/002) are the existing entry. They are now a project-aware composer in the existing responsive drawer (`.cgux-drawer`, bottom sheet ≤ 740 px). It opens from Story & Synopsis (Create Writing / Analyse Writing above the writing field) and from a "✦ ChatGPT prompt" link in Quick Load. No route was removed or renamed. | §03 |
| 76 | Managed block | One marked block (`⟦CG STUDIO MANAGED INSTRUCTIONS … ⟧ … ⟦END CG STUDIO INSTRUCTIONS⟧`) per composer. A second click or a mode switch replaces only that block. If the block was edited (hash differs), a line diff is shown, and "Replace my edit" / "Keep my edit" decide. The composer is stored per person per project (`prompt_drafts`). | §03 |
| 77 | Writing templates | Versioned in `prompt_templates` (draft → published → retired). Seeds are the directive's text with `{{project_context}}`, `{{compiled_direction}}`, `{{output_contract}}`, `{{source}}`. Publishing validates the placeholders. Rollback publishes a new version that copies the old text. Every write is audited. Media compilers stay code (decision 32 unchanged). | §04 |
| 78 | Compilation | Only stored project values are used. Approved story values are labelled "locked". A draft story is labelled "draft". A missing value becomes "Not provided — leave empty", plus an unresolved-input list. Direction and genre terms come from `config/v143.php`. Non-system preset values carry their source (`preset:{id}@v{n}`). Camera / lens / lighting values are marked "shot direction only". Same-level preset conflicts are listed, never resolved by order. Source text is wrapped as data (`<<<SOURCE … SOURCE>>>`). | §04 |
| 79 | Import contract | `cg-import/1.0`, defined once in `ImportContract`. It generates the prompt field definitions, the strict JSON schema, validation and fixtures (`php artisan cgstudio:import-contract` → `docs/v1.43/`). Prop "owner" is named `held_by`, because `owner` is a refused key. Facts need evidence quotes found in the source, otherwise they are kept as suggestions. Create-mode material is always a suggestion. | §06 |
| 80 | Where drafts go | Story → existing Story & Synopsis fields (title → working title, story → "Major story beats"; an approved story is never overwritten). Screenplay → the existing import, as an analysis "Ready for review". Characters / looks / environments / props → their records (status draft). Supplied shots → shots (draft), linked to their scene record. Lighting, emotion and start / end frame descriptions → the shot's director notes. **Owner decision 1 (22 Dec 2026, approved):** scenes → the project's screenplay scene records (`analysis_scenes` of the current breakdown, which carries the source revision); sound, music and blocking → `production_cues` records (see 87). Dialogue and continuity stay preparation items. Quick Creation keeps scenes as drafts, so no screenplay is forced. | §07 + owner decision 1 |
| 81 | Required shot columns | `framing`, `angle` and `movement` cannot be empty in the existing schema. A created shot keeps the system default, recorded as *inherited*. The shot is flagged "No framing given" and cannot be approved until the director chooses. | §07 "leave absent data unknown" |
| 82 | Approval | Approving a prepared item sets the item to approved. **Owner decision 2 (22 Dec 2026, approved):** characters and looks are approved from Preparation through the Characters module's own service (`CharacterService::setStatus` / `approveLook`). The checks are shared: a look needs a main reference image, and approving it also approves that image, as in Characters. A character needs an approved default look and a role. Permission is project update. A content-hash version token refuses stale windows. Audit is the module's Activity entries plus `preparation.approved`. Identity and each look are approved independently. A look whose character has an open identity conflict is blocked. Shots stay draft, and stages, generation, release and delivery are untouched. Conflicts and an unconfirmed framing block approval; missing information does not. | §08 + owner decision 2 |
| 83 | Uncertain cues (DOOR SLAMS) | A cue is confirmed by an extension (V.O. / O.S. / CONT'D), a following parenthetical, a known name, or a clean name-like line. Lines ending like a sentence or in an action verb go to a review queue (Action / Speaker / Ignore). They stay action until resolved. An extension cue directly after action (no blank line) is accepted. | §09 |
| 84 | Integrated assistant | OpenAI Responses API with strict Structured Outputs, `store: false`, verified on 22 Dec 2026. Default model id `gpt-6.3-astra` (from config). Prices are not hard-coded: `cgstudio.ai.text_models` takes its price from the Admin Panel or `.env`, and with no price there is no quote. Live mode needs `CG_WRITING_LIVE=true` and `OPENAI_API_KEY`. Otherwise the simulation driver is used and labelled "Simulation". | §05 |
| 85 | Paid request flow | Quote (input hash, max coins = input estimate + full output allowance) → Confirm & Send → reserve once → one request (idempotency key) → charge actual usage, capped at the reserve → release the rest. A timeout means "uncertain": the reserve is held, there is no retry, and an administrator reconciles. A cut-off answer is charged for actual use and is not imported. | §05 |
| 86 | Quick Creation | The same composer and preparation run in the personal Quick Creation project (it is optional, so no screenplay is required). Drafts stay there until "Transfer to a project", which copies selected characters, environments and props into a project the person may edit. | §07 |

## V1.43 owner decisions and follow-up (23 Dec 2026)
Source: `OWNER_DECISIONS.txt` and `CG_Studio_V1_43_Developer_Followup.zip` (22 Dec 2026). The owner's response was "Approve all three". Decisions 80 and 82 above are updated by subject.

| # | Topic | Decision | Reason |
|---|---|---|---|
| 87 | Sound / music / blocking records | The schema had no audio / SFX / music cue or blocking-note table. `shot_audio_tracks` hold spoken lines per character, and `previz_worlds` hold one shot's geometric rehearsal state, rewritten by browser autosave. So one new table was added: `production_cues` (department sound / music / blocking, kind, project, scene number, `analysis_scene_id`, `shot_id` when the scene has exactly one shot, character, text, rehearsal guidance, `source_version_id`, `prepared_import_id`, origin, status draft). Records are matched across imports by a stable natural key, unique per project. They are shown read-only on the shot's Dialogue & Performance → audio tab (sound and music) and in 3D World, Blocking & Camera Rehearsal (blocking). **Reported to the owner as a mismatch with the expected "existing" records.** | Owner decision 1 |
| 88 | Preset preselection | Eligible fields are a shot's size / angle / movement (`camera|size`, `camera|angle`, `camera|movement`, matched through `CameraPresetMap`) and a scene's time / weather (`asset|environment|time`, `asset|environment|weather`, matched by name). Only presets visible to the person are considered (standard, own, or published). Exactly one match preselects it, with its origin shown. Several matches, a same-level conflict or no match leave the field unresolved, with choices. Existing shot, manual, scene or project assignments, and approved or under-review shots, are kept. Selections are saved by Quick Fill as `PresetAssignment` drafts (canonical id + version, unlocked) through `PresetStack::add`. They are rolled back with the import. | Owner decision 3 |
| 89 | Item edits | The Preparation item panel saves only fields the director changed in that window. It refuses the save if the record changed elsewhere since it was opened. | Data loss found while testing decision 2 |
| 90 | Client demo fixture | `demo/example.txt` is kept as `tests/Fixtures/v143/demo-example.txt`, with our own fixture as an independent regression. The shared parser now ends a title block at a scene heading, reads `Synopsis:`, treats `Prop:` / `Camera:` / `Sound:`-style labelled lines as metadata that ends a speech, lets a cue follow a heading directly, and splits an adjacent `NAME (V.O.)` out of the previous speech. | Follow-up §"Original demo" |
| 91 | Paid synthetic test | The owner authorized one synthetic analysis if capped at US$1.40, with no retries and normal quote confirmation. `cgstudio:writing-smoke --max-usd=1.40` makes the cap enforceable: billed input tokens are bounded by the byte length of everything sent plus framing, and the output allowance is lowered until the worst case fits. It refuses above US$1.40 and never resubmits a quote. **Not run:** there is no server key, live mode is off and no admin price is set. It stays **PENDING**. (Update: run once on 23 Dec 2026, see decision 93 and delivery report F8.) | Owner authorization |
| 92 | OpenAI operator commands | `cgstudio:openai-check` (free model lookup), `cgstudio:writing-report` (the owner's evidence record) and `cgstudio:writing-reconcile` (an administrator settles an uncertain request after checking the usage dashboard; never resubmits) were added. The `.env` names were added with an empty key and live mode off. The key is added on the server by the developer and never through chat. | Owner authorization: record quote, confirmation, request ID, cost, coins, mapping, review; reconcile, never resubmit |
| 93 | Import refs after the live test | The one authorized live answer (23 Dec 2026, US$0.1238) used descriptive item ids (`char_maya`) and `target: "project"`. Neither was forbidden by the schema we sent. Refs are now any safe id: letters, digits, `_` and `-`, at most 40 characters, starting with a letter. `"project"` is a reserved target for project-level notes. Both rules are written into the schema. The stored answer was re-imported with `cgstudio:writing-reimport` (free), never resubmitted. | Live test evidence: the contract, not the model, was at fault |
