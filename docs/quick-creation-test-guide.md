# Quick Creation: client test checklist

Open **✦ Quick Creation** in the sidebar (top left). No film project is needed. Steps marked 💲 use fal.ai and show a quote first; nothing is charged until you press **Confirm generation**.

| # | Where | What to try | What should happen |
|---|---|---|---|
| 1 | Quick Creation | Open each of the six tiles | Each tool opens. The sidebar shows CREATE, PRESET SETTINGS and RESOURCES |
| 2 | Image Creation | Describe an image, pick a style and aspect ratio, press **Generate image** | A quote in coins and $ appears. **Cancel** charges nothing |
| 3 💲 | Image Creation | Confirm the quote (about $0.03) | The image appears under "Your latest images" as *Pending review* |
| 4 | Image Creation | Open "Reference images", upload a picture, choose **FLUX.2 [pro] Edit**, generate | The quote rises by about $0.015 per reference |
| 5 | My creations | Open the new image → **Approve** or **Reject** | The status changes. Nothing is ever approved automatically |
| 6 💲 | Video Creation | Choose a start frame (optional end frame), duration and motion, then generate | A quote appears, then a *Pending* video (about $0.35–0.70) |
| 7 | Character Creation | Name, wardrobe, three reference images → **Save new version**, then **Approve v1**. Change the wardrobe and save again | v1 stays *Approved*, v2 is *Pending*. Approving v2 archives v1 |
| 8 | Environment Creation | Location, atmosphere, note → **Approve location** twice with different settings | Two versions; the earlier one is archived |
| 9 | Voice & Human Performance | Load a clip longer than 30 s | It is refused: "limited to 30 seconds" |
| 10 💲 | Voice & Human Performance | Clip of 5–15 s + consent + target image → **Request performance transfer** | A quote appears, then a *Pending* performance video |
| 11 | Sound & Music | Pick Harbour ambience / Footsteps / Score cue; change the category | The model, duration limits and output format follow the category |
| 12 💲 | Sound & Music | Generate 20 s of ambience (about $0.04) | A playable audio file appears as *Pending* |
| 13 | My creations | Filters, **Use as start frame**, **Download** | They work. "Import to a project" shows *Coming soon* |
| 14 | Projects | Open the Projects list | The Quick Creation workspace is **not** listed |

Please also give your view on these open points (docs/decisions.md, 21–23):
- Sound & Music model choices.
- Image "Reference strength" is turned into prompt wording.
- "Open Director Vision" in Quick Creation opens the Camera movements library.
