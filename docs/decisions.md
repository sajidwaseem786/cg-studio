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
