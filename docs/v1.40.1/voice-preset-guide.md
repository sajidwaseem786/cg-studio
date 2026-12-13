# Voice Preset Creation and Reuse Guide

**Where:** Preset Library → *Character voice presets* (browse, Quick Load), and Voice Studio Step 12 (create, version, duplicate, archive, associate).

| Type | Contains | Example |
|---|---|---|
| Voice identity | Approved voice: profile id, provider voice id, provider, model, method, voice version, languages, accent, default emotion / speed / pitch / intensity, pronunciation notes, authorization reference (id only), scope, visibility (private), approval, canonical id `VP-000123`, preview asset | President — Original Voice |
| Voice performance | Delivery only: emotion (provider emotions), speed, pitch, intensity, optional guidance (whispering, sarcastic…). 12 standard presets are free for everyone; custom ones are private. Canonical id `VPF-…` | Angry confrontation |
| Combined | Identity + performance reference | President — Angry confrontation |

## Create
1. Approve the voice (Step 11). 2. Step 12 → *Save as new preset* (or *Save as new version*, which records `previous_id` and `preset_version`). 3. Optionally create performance presets and combine them.

## Reuse without retraining
- Dialogue & Performance → choose the character's **Character voice preset**; every screenplay line of that character now uses it automatically.
- Audio tab / I11 → per line, choose a **performance preset**; the identity (provider voice id) never changes.
- New scenes and shots reuse the same approved voice — no new training charge.

## Rules
- Private by default. Sharing beyond the owner is blocked unless the speaker granted sharing permission (public moderation is part of the deferred Admin Panel).
- Presets never contain raw recordings, the consent statement or credentials.
- A voice works only with its own provider model (MiniMax voice ids are not transferable).
- Revoking the speaker authorization blocks new generation from every preset of that voice; existing approved audio stays.
