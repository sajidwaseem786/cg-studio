# Risks
- **Paid calls:** every fal.ai job is quoted and confirmed first; no automatic retries. New paid paths: I10 correction (frame models or FLUX Fill), I11 lip sync, multicam angles, and batch generation.
- **Simulated money:** wallet and plans must never be wired to real payments without separate authorization.
- **Collaboration locks** are server-side but only one real user exists locally; concurrency is untested with real teammates.
- **Multicam sync** is a local browser preview, not frame-accurate; exports are relink manifests, not native Resolve multicam clips.
- **Glossary:** 225 studio-written definitions await client review.
- **Multi-speaker lip sync:** Kling LipSync picks the visible speaking face itself; shots with several faces need careful review.
- **Provider prices** were copied from fal.ai on 11 Dec 2026; override with FAL_PRICE_* in .env if they change.
- **I12 voice cloning:** speaker consent is recorded and enforced, but CG Studio cannot verify identity; the 7-day MiniMax expiry can force a new paid clone; real provider calls are untested; raw recordings are personal data (downloads limited to uploader/owner).
- **Quick Creation:** four new paid paths (image, video, performance transfer, sound), each quoted and confirmed, none tested live yet. ElevenLabs Sound Effects V2 and Wan Animate disappear from fal.ai (1 Feb 2027 / 4 Jan 2027) and hide themselves automatically. Performance references need the uploader's consent declaration; identity cannot be verified.
