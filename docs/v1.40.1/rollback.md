# Rollback — V1.40.1

## Level 1: switch off (no data loss, recommended)
1. Set `CGSTUDIO_I12=false` in `.env`.
2. Run `php artisan config:clear`.

Effect: the route returns 404 and the sidebar item, preset category and integration controls are hidden. V1.40 voice generation works as before. Tables, recordings and presets are kept, so switching back on restores everything.

Shots that already store a cloned voice keep it in their voice JSON. With the flag off, choose a stock voice for those tracks before generating.

## Level 2: remove the schema (destroys I12 data)
1. Back up the `cg_film` database first.
2. Run `php artisan migrate:rollback --path=database/migrations/2026_12_20_100000_create_voice_studio_tables.php`.

This drops voice_profiles, voice_authorizations, voice_samples and `characters.default_voice_preset_id`. Then delete the `character_voice` presets: `LibraryPreset::where('category','character_voice')->delete()`.

## Level 3: remove the code
1. Revert the files listed in `changelog-v1.40.1.md`.
2. Run `npm run build`.
3. Run `php artisan test` (the V1.40 suite should pass).

## Provider side
Cloned voices live on fal.ai/MiniMax and expire after 7 days unused. There is nothing to delete manually and nothing is billed while they sit there.
