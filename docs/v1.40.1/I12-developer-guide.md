# I12 Developer Implementation Guide

## Architecture (reuse first)
```
Livewire  App\Livewire\Voice\Studio  (12-step wizard, route voice.studio)
   │ free                                  │ paid (quote → confirm)
   ▼                                       ▼
App\Services\Voice\VoiceStudio (H00)     App\Services\Ai\VoiceStudioGenerator
  validation · coverage · authorization    voice_clone · voice_test · voice_sts
  training pack · presets · association       │ dispatched through the existing
   │                                          ▼ App\Jobs\RunAiGeneration (queue, status, errors)
AssetService (versioned assets)          FalClient / MediaInputs (existing)
LibraryPreset (Universal Preset Manager) AiGeneration (existing job + cost record)
```
Browser side: `resources/js/voice-recorder.js` (`window.cgVoiceRecorder` Alpine component): MediaRecorder, analyser meter, analysis, processing, 24 kHz mono 16-bit WAV encoding, upload with `$wire.upload`.

## Files
| File | Role |
|---|---|
| `database/migrations/2026_12_20_100000_create_voice_studio_tables.php` | voice_profiles, voice_authorizations, voice_samples, characters.default_voice_preset_id |
| `app/Models/VoiceProfile.php`, `VoiceAuthorization.php`, `VoiceSample.php` | Models (statuses, steps, languages, audit, syncStatus) |
| `app/Services/Voice/VoiceStudio.php` | H00 helper |
| `app/Services/Ai/VoiceStudioGenerator.php` | Provider adapters |
| `app/Livewire/Voice/Studio.php`, `resources/views/livewire/voice/studio.blade.php` | Wizard |
| `resources/js/voice-recorder.js` | Local audio utilities |
| `database/data/voice-training-scripts-v1_40_1.json` | Free script library (EN/FR/ES/HT) |
| `config/cgstudio.php` → `voice_studio` | Feature flag, coin rate, formats, providers, STS models |

Touched V1.40 files (minimal, additive): `RunAiGeneration` (3 purposes), `GenerationService::cleanVoice` (accept approved, authorized I12 voices; `megapixel_rounded` not involved), `VoiceGenerator` (authorization check, `language_boost`), `AssetFileController` (protect training originals), `LibraryPreset::CATEGORIES`, `Presets\Library` (category controls, hidden when disabled), `Generation\Voices` + view, `Generation\Workspace` + audio tab, `Dialogue\Studio` + view, `Generation\Overview` (dialogue readiness), `post/review-player` view, `partials/i11-launch`, `studio-nav`, release notes, `Character` fillable, `app.js` import.

## Statuses
`draft, ready, queued, preparing, cloning, training, processing, ready_for_testing, failed, cancelled, needs_improvement, rejected, approved`. `VoiceProfile::syncStatus()` mirrors the AiGeneration state (failed/cancelled are never shown as success). Success is set only in `storeResults` when the provider returned a `custom_voice_id`.

## Duplicate-charge protection
`VoiceStudioGenerator::guard()` inside a transaction with a row lock: one running paid operation per profile. Queue job keeps `tries = 1`; the only resubmission is the existing "fal.ai busy before accepting the request" path (no charge).

## Authorization checks
`VoiceStudio::authorizationProblem($profile, $purpose, $projectId)` — used at cloning, testing, STS, character association, `cleanVoice` (every voice save) and `VoiceGenerator::start` (every TTS line). Revoked or expired → blocked; other project → needs cross-project permission; share/public → needs sharing permission.

## Feature flag
`CGSTUDIO_I12=false` → route 404, sidebar item and preset category hidden, integrations hidden. Tables, assets and presets are kept; V1.40 voice workflow unchanged.

## Tests
`tests/Feature/VoiceStudioTest.php` (12 tests). No provider is reached: FAL_KEY empty, `Http::preventStrayRequests()`, `Queue::fake()` where a fake key is set.
