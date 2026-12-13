# Provider Integration Requirements

The Admin Panel is deferred, so providers are set up on the server in `config/cgstudio.php` → `voice_studio.providers` / `sts_models` (prices can be overridden through `.env`). Credentials stay in `.env` and are never sent to the browser, prompts or logs.

| Capability | Provider / model | Connector | Status | Input requirements | Price (provider page, Dec 2026) |
|---|---|---|---|---|---|
| Instant voice cloning | `fal-ai/minimax/voice-clone` | fal.ai (`FAL_KEY`) | Wired; runs only after a quotation and confirmation | One audio file of at least 10 s (CG Studio packs up to 300 s of accepted samples into one WAV); optional preview text | $1.50 per clone + $0.30 per 1,000 preview characters |
| Text-to-speech with a cloned voice | `fal-ai/minimax/speech-02-hd` | fal.ai | Wired (quoted test lines, Audio tab, I11 lines) | `voice_setting{voice_id, speed, vol, pitch, emotion}`, `language_boost` | $0.10 per 1,000 characters |
| Speech-to-speech | `fal-ai/chatterbox/speech-to-speech` | fal.ai | Wired; quoted and confirmed | Source performance + reference voice audio (CG Studio sends a 30 s pack of the approved samples) | $0.015 per minute |
| Professional voice training | ElevenLabs Professional Voice Cloning | ElevenLabs | **Not connected** — shown with "Provider not connected"; Confirm is disabled | At least 30 min of clean speech, 2–3 h recommended, speaker verification step, Creator plan or higher | Subscription; not quoted |

## Provider facts shown to the user
- MiniMax custom voices are **deleted by the provider if not used for 7 days** (shown on Step 2 and Step 8).
- MiniMax `language_boost` supports English, French and Spanish, but not Haitian Creole: HT is labelled "not validated".
- Chatterbox speech-to-speech is validated for English only.
- Voice ids are provider-specific and cannot move to another provider.

## To connect ElevenLabs later (needs owner authorization)
1. Add `ELEVENLABS_API_KEY` to `.env`.
2. Write a client and a `professional` branch in `VoiceStudioGenerator` (upload samples, then speaker verification, then training status polling).
3. Set a price/quotation rule.
4. Validate with a real speaker before enabling.

## Rules carried over from V1.40
- Every paid call: model → quotation → confirmation → submission → AiGeneration record (cost, provider request id).
- No automatic retry that can charge.
- Tests force `FAL_KEY` empty and block stray HTTP.
