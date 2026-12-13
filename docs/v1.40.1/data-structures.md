# Data Structures

Migration: `database/migrations/2026_12_20_100000_create_voice_studio_tables.php`.

## voice_profiles
| Column | Type | Notes |
|---|---|---|
| id, user_id, project_id | FK | owner and project |
| character_id | FK nullable | can be linked later |
| name, description | string/text | |
| primary_language | string(5) | en, fr, es, ht (default en) |
| secondary_languages, characteristics, checklist, script, review | JSON | review holds tests, conversions, assessment, decision, reasons |
| accent | string | |
| method | string | instant / professional |
| provider_model | string | key of `voice_studio.providers` |
| status | string | see `VoiceProfile::STATUSES` |
| step | tinyint | last wizard step |
| provider_voice_id | string nullable | MiniMax `custom_voice_id`; never sent to the browser for others |
| voice_version | int | +1 on each successful clone |
| ai_generation_id | FK nullable | current/last paid operation |
| preview_asset_id | FK nullable | provider preview audio |
| approved_at, approved_by, archived_at | | |

## voice_authorizations
speaker_name, relationship (`self, actor, client, licensed, other`), consent_statement, consent_asset_id (optional signed form), allow_project / allow_commercial / allow_cross_project / allow_sharing, expires_at, revoked_at, revoked_reason, recorded_by, history (JSON audit: event, by, at, detail). `state()` → active / expired / revoked.

## voice_samples
voice_profile_id, asset_id (original, never changed), processed_asset_id (prepared 24 kHz mono WAV), name, source (record/upload/quick), category, transcript, language, duration, metrics JSON (peak, clip_pct, rms_db, noise_db, silence_pct, sample_rate, channels), checks JSON (single speaker / no music confirmed by the user), status (ready / needs_improvement / rejected), issues JSON [{sev, issue, fix}], session.

## characters
`default_voice_preset_id` → library_presets (null on delete).

## Voice presets (library_presets, category `character_voice`)
`settings` JSON by `field`:
- `voice|identity`: profile_id, provider, model, provider_voice_id, method, voice_version, languages, accent, emotion, speed, pitch, intensity, pronunciation, authorization_id, scope, visibility, approval, canonical_id `VP-000123`, preset_version, previous_id, preview_asset_id.
- `voice|performance`: emotion, speed, pitch, intensity, guidance, canonical_id `VPF-…`.
- `voice|combined`: identity_preset_id, performance_preset_id.

## Voice JSON on characters / shot audio tracks (extended, backward compatible)
`{model, voice_id, speed, pitch, emotion}` + optional `voice_profile_id, preset_id, performance_preset_id, language, label`. Old voices without these keys work unchanged.

## AiGeneration purposes
`voice_clone`, `voice_test`, `voice_sts` (handled by `VoiceStudioGenerator`).
