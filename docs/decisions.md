# Decisions

Decided by the developer on 11 Dec 2026 at the Product Owner's request ("choose what is better"), based on the
V1.40 prototype's model catalogue and the product specification. Each can be reversed by the client.

| # | Question | Decision | Why |
|---|---|---|---|
| 1 | Batch paid submission (Production Overview) | **Enabled.** Selected Ready jobs get one combined quote and one explicit confirmation; each job is sent once, no automatic retries, results are new pending versions. | Spec keeps Generate distinct and confirmed; one confirmation for a visible total satisfies that. |
| 2 | Mask model for I10 Square X | **FLUX.1 [pro] Fill** (`fal-ai/flux-pro/v1/fill`), $0.05 per output megapixel (rounded up). The Square X mask PNG is the only mask source. | True mask-based fill keeps everything outside the mask; the edit models in the prototype cannot take a mask. |
| 3 | I11 lip-sync provider | **Kling LipSync** (`fal-ai/kling-video/lipsync/audio-to-video`), the prototype's own choice. One approved line per request (targeted lip sync, as in the prototype), $0.014 per source second billed in 5 s steps. Source take 2–10 s. | Prototype names it; no provider offers verified per-face targeting, so multi-speaker shots run one speaker at a time and are reviewed. |
| 4 | Multicam reference-video model | **Seedance 2.0 Fast reference-to-video** (`bytedance/seedance-2.0/fast/reference-to-video`), the prototype's candidate. 720p, $0.14515 per output second with a video reference. Master 2–15 s. | Accepts the locked master as @Video1 and a written camera description. |
| 5 | Coin ↔ money | 1 coin ≈ CAD 0.01 (the 1,000-coin pack is CAD 9.99). Quotes stay in fal.ai USD. Real fal.ai jobs do **not** debit coins until real payments exist. | Coins can't be bought for real yet; debiting them would block paid work after the free 150. |
| 6 | Real payments, email invitations, real multi-user | **Stay simulated.** | CLAUDE.md non-negotiable: needs separate explicit owner authorization. |
| 7 | Story approval location | Stays on the Story page. | Matches the V1.40 prototype flow. |
| 8 | Translations FR / HT / ES | **Deferred.** Language menu kept; English text only. | No translated strings were supplied; machine translation of UI copy would be unreviewed. |
| 9 | 225 empty catalogue definitions | Filled from a studio glossary (`database/data/visual-catalogue-definitions-v1_40.json`), labelled "Studio glossary — pending client review". Client text is never replaced. | Standard film terms; the client's catalogue file stays untouched. |
| 10 | Quick Creation scope | Routes 02–08 plus "My creations"; all deferred. | Product Owner deferred Quick Creation. |
| 11 | Beats in Scene Explanation | Action scope uses shot actions. | Beats are not modelled in the data. |

## Still for the client
- Review the 225 studio glossary definitions.
- Confirm the four model choices above before the first paid run (prices were taken from fal.ai on 11 Dec 2026 and can change).
