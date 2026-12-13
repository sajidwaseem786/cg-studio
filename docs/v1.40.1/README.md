# CG Studio V1.40.1 — implementation package (I12 Character Voice Studio)

V1.40 stays the locked baseplate. V1.40.1 adds only **I12 — Character Voice Studio** and its **H00** compatibility support.
The baseline here is the Laravel application (not the HTML prototype). The V1.40 reference files in `reference/v1.40/` are untouched.

| # | Deliverable | Where |
|---|---|---|
| 1 | Studio Master V1.40.1 | The application itself (`/projects/{p}/voice-studio`, plus the integrations below). No HTML prototype was supplied for V1.40.1. |
| 2 | Admin Panel V1.40.1 | **Deferred by the Product Owner** (Admin Panel is out of scope). Provider, model, language, duration, format and price settings live server-side in `config/cgstudio.php` → `voice_studio`. |
| 3 | I12 Product Specification | [I12-product-specification.md](I12-product-specification.md) |
| 4 | I12 Developer Implementation Guide | [I12-developer-guide.md](I12-developer-guide.md) |
| 5 | Illustrated walkthrough | [I12-walkthrough.md](I12-walkthrough.md) |
| 6 | Voice Preset Creation and Reuse Guide | [voice-preset-guide.md](voice-preset-guide.md) |
| 7 | AI Provider Integration Requirements | [provider-integration-requirements.md](provider-integration-requirements.md) |
| 8 | Data Structure and Compatibility | [data-structures.md](data-structures.md) |
| 9 | H00 documentation | [H00.md](H00.md) |
| 10 | Updated Master Product Specification | I12 section: [I12-product-specification.md](I12-product-specification.md); the V1.40 master spec in `reference/` is read-only and unchanged |
| 11 | Change log | [changelog-v1.40.1.md](changelog-v1.40.1.md) |
| 12 | Regression Testing Report | [regression-report.md](regression-report.md) |
| 13 | Known limitations and dependencies | [known-limitations.md](known-limitations.md) |
| 14 | Rollback instructions | [rollback.md](rollback.md) |
| 15 | Source files | Listed in the change log |

## Status at a glance

| Category | Items |
|---|---|
| Implemented **and tested** (automated) | Wizard steps 1–12; speaker authorization, revocation and cross-project/sharing checks; quality classification; coverage and readiness; training-pack assembly; quote → confirm → queue with duplicate-charge protection; provider failure handling; approval; identity, performance and combined presets; character association; per-line performance; TTS request mapping (voice id, emotion, language); I11 speaker swap keeps voice identity; feature disablement |
| Implemented, **browser-checked** | Steps 1–9 in Chrome (microphone test with a fake device, upload, local processing, save, validation, coverage, quote screen); Preset Library category; Dialogue & Performance; audio tab; I11; Review Shot; Production Overview; Director Vision launch strip |
| **Mock** provider results (tests only) | Clone result (`custom_voice_id`) and failure, injected in tests — no real provider was called |
| **Untested** with a real provider | MiniMax voice clone, Speech-02 HD test samples with a cloned voice, Chatterbox speech-to-speech (need FAL_KEY and owner authorization to spend) |
| **External dependency / missing access** | ElevenLabs Professional Voice Clone (no account or credentials; listed and blocked); AI script generation (no text model configured); paid audio enhancement / voice isolation (not configured) |
