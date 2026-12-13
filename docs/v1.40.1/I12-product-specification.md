# I12 — Character Voice Studio · Product Specification (V1.40.1)

**Purpose.** Filmmakers create reusable AI character voices from authorized human recordings, without technical knowledge, then reuse them across scenes without retraining.

**Entry points.** Sidebar → Production → *Character Voice Studio*; Dialogue & Performance (per character, "Create in Voice Studio"); Director Vision I11 strip ("Speech-to-speech & voices").

## The 12 steps
| Step | What the user does | Cost |
|---|---|---|
| 01 Create voice identity | Name, optional character, description, primary/secondary languages (EN/FR/ES/HT), accent, characteristics. Records **speaker authorization**: speaker, relationship, consent statement, project / commercial / cross-project / sharing scope, optional expiry; revocation with reason; audit history. | Free |
| 02 Select method | *Instant Voice Cloning* or *Professional Voice Training*. Each provider card shows availability, languages (validated / not validated), minimum and recommended duration, controls, processing time, estimated cost in $ and coins, verification, recurring cost and limitations — all read from the provider entry. | Free |
| 03 Recording environment | 10-item checklist, microphone selection, test recording, input meter, quality indicator (good / needs improvement / unsuitable), playback. Test recording is not saved. | Free |
| 04 Training dialogue | Free script library in four languages (10 categories), select lines or whole categories, custom lines, screenplay import, 10 optional emotional categories with suggested line, acting instructions, record button and completion indicator. Emotional recording is discouraged when the provider requires neutral speech. AI script generation is shown as *not configured*. | Free |
| 05 Record or upload | Record (pause / resume / stop / play / re-record), upload (128 MB limit), or quick-load project audio. Rename, trim, category, transcription, delete. Waveform, duration, total collected and usable duration, progress. Multiple sessions. Original saved unchanged; a prepared 24 kHz mono WAV is saved separately. | Free |
| 06 Validate quality | Each recording is Ready / Needs Improvement / Rejected with the issue and correction (clipping, noise, silence, quiet speech, low sample rate, unsupported format, insufficient duration). Multiple speakers and music are confirmed by ear. Local trim, silence trim, noise gate, normalisation and WAV conversion. | Free |
| 07 Coverage | Totals, accepted/rejected, durations vs provider minimum and recommendation, remaining, language and category coverage, consistency, authorization, missing requirements, percentage; *Not Ready / Almost Ready / Ready for Training*. | Free |
| 08 Configure | Provider, method, included recordings, language, supported settings, capabilities, limitations, processing time, inputs, recurring costs. | Free |
| 09 Confirm and start | Validates authorization, readiness, provider availability; itemized quotation ($ and coins); explicit confirmation; one queued request; statuses Draft → Queued → Cloning/Training → Ready for Testing / Failed / Cancelled. | **Paid** |
| 10 Test and compare | Custom, predefined or screenplay test line; language; emotion; speed; pitch; quotation + confirmation; original human vs generated voice side by side; manual 1–5 assessment (no automatic accuracy claims). | **Paid** per test |
| 11 Review and approve | Approve / Needs improvement / Reject with predefined reasons and recommended corrective actions. Nothing is deleted. | Free |
| 12 Save as preset | Identity preset (new or new version), performance presets, combined presets, duplicate, archive, character association; speech-to-speech conversion (quoted). | Free (STS paid) |

## Voice presets
Three preset types in the Universal Preset Manager category **Character voice presets**: *Voice identity*, *Voice performance* (12 standard, free), *Combined*. Private by default; never contain recordings, consent text or credentials. See [voice-preset-guide.md](voice-preset-guide.md).

## Dialogue
- **Text-to-speech**: the character's approved voice is retrieved automatically for screenplay dialogue; each line can use its own performance preset (identity unchanged).
- **Speech-to-speech**: a recorded performance is converted into the approved voice (Step 12).

## Integrations
Character Management (default voice preset on Dialogue & Performance), Director Vision (I11 strip shows each speaker's voice), I11 (speaker cards show voice; per-line performance, generation, approval; position never changes identity; 5-speaker and 30 s limits unchanged), Review Shot (dialogue panel; correcting dialogue never regenerates the video), Production Overview (missing / unapproved audio, revoked authorization; cloned voices optional), Preset Library.

## Money
Free and paid operations exactly as listed in the V1.40.1 instructions. Every paid operation: model, quotation ($ + coins), explicit confirmation, one submission, a generation record and an activity log entry. No automatic paid operations or retries. Coins are shown at the configured rate; the V1.40 decision that real generations are not debited in coins until real payments exist is unchanged.

## Languages
Interface languages and voice languages are separate. Availability comes from the selected model: MiniMax — EN/FR/ES validated, Haitian Kreyòl **not validated**; ElevenLabs PVC — EN/FR/ES, HT not validated; Chatterbox STS — EN validated only.
