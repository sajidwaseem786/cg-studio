# Changelog — V1.40.1 (I12 Character Voice Studio)

Date: December 2026. Type: minor functional enhancement (additive). Nothing removed or renamed.

## Added
- `app/Livewire/Voice/`
- `app/Models/VoiceAuthorization.php`
- `app/Models/VoiceProfile.php`
- `app/Models/VoiceSample.php`
- `app/Services/Ai/VoiceStudioGenerator.php`
- `app/Services/Voice/`
- `database/data/voice-training-scripts-v1_40_1.json`
- `database/migrations/2026_12_20_100000_create_voice_studio_tables.php`
- `docs/v1.40.1/`
- `resources/js/voice-recorder.js`
- `resources/views/livewire/voice/`
- `tests/Feature/VoiceStudioTest.php`

## Changed
- `app/Http/Controllers/AssetFileController.php`
- `app/Jobs/RunAiGeneration.php`
- `app/Livewire/Dialogue/Studio.php`
- `app/Livewire/Generation/Overview.php`
- `app/Livewire/Generation/Voices.php`
- `app/Livewire/Generation/Workspace.php`
- `app/Livewire/Learn/ReleaseNotes.php`
- `app/Livewire/Presets/Library.php`
- `app/Models/Character.php`
- `app/Models/LibraryPreset.php`
- `app/Services/Ai/VoiceGenerator.php`
- `app/Services/Generation/GenerationService.php`
- `config/cgstudio.php`
- `resources/js/app.js`
- `resources/views/livewire/dialogue/studio.blade.php`
- `resources/views/livewire/generation/tabs/audio.blade.php`
- `resources/views/livewire/generation/voices.blade.php`
- `resources/views/livewire/learn/release-notes.blade.php`
- `resources/views/livewire/post/review-player.blade.php`
- `resources/views/partials/i11-launch.blade.php`
- `resources/views/partials/studio-nav.blade.php`
- `routes/web.php`

Note: some "Changed" files also hold uncommitted V1.40 provider wiring from the same working session (`config/cgstudio.php`, `Dialogue/Studio`, `Generation/Overview`). Check the diff of those files before splitting commits.

## Behaviour
- New sidebar item **Character Voice Studio**, after Dialogue & Performance (behind the flag).
- Preset Library: new category **Character voice presets** (identity / performance / combined; 12 standard performance presets).
- Characters & Voices: choose a Character voice preset; "Create in Voice Studio" link.
- Audio tab / I11: per-line performance preset; the Generate voice button confirms the estimate first.
- Review player: dialogue audio panel. Overview: dialogue readiness (Approved / Review / Blocked when revoked).
- Release notes: V1.40.1.
