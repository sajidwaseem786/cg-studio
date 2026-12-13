# Regression Test Report — V1.40.1

**Automated:** `php artisan test` → **104 passed (1,033 assertions)**, 13 Dec 2026. `FAL_KEY` is forced empty and stray HTTP is blocked, so no provider was reached and nothing was charged.

## I12 tests (`tests/Feature/VoiceStudioTest.php`, 12)
Wizard page and flag (404 when disabled) · authorization required before cloning · revocation blocks cloning, testing, STS and TTS lines · cross-project and sharing scope · sample classification (short, clipped, silent, OK) · coverage states · training pack WAV · clone refused without a key (no AiGeneration charge) · quotations (clone, test, STS) · identity/performance/combined presets and versioning · character association → the Dialogue voice resolves · per-line performance keeps the identity · voice_training files are private (403).

## V1.40 regression (92 earlier tests, all still passing)
Generation, versions and approval, annotations/mask, wallet and plans, multicam export, estimates, paid jobs refused without a key, I11 speaker limit (5) and speaker swap, glossary, page smoke tests.

## Verification level per area
| Area | Level |
|---|---|
| Steps 1–9 (identity, authorization, method, mic test, scripts, record/upload, validation, coverage, quotation) | Automated + browser-checked (Chrome, fake microphone) |
| Steps 10–12 (test, review, presets, association) | Automated (with mocked provider results); preset library browser-checked |
| Generation Center / I11 / Review / Overview integration | Automated + page loads without JS errors |
| Real MiniMax clone + test line | **Live-tested 13 Dec 2026** (owner-authorized): profile 3 on demo project 8, 63 s of synthetic Windows-TTS speech, clone completed in 23 s (job 32, est. $1.52), test line returned an MP3 (job 33, $0.01). No preview audio was returned by the provider (handled, nothing simulated). Approval left to the owner. |
| Chatterbox STS | Untested (live) |
| ElevenLabs professional training | **Not connected** (external) |
| Real microphones and browsers other than Chrome | Untested |

## UAT (29 steps of the brief)
Steps that need no paid provider pass in the browser. Clone and test line were run live (about $1.53 total). Still to do by the owner: listen and approve (Step 11), then STS and use in a final shot.
