# Known Limitations — V1.40.1

1. **Professional training (ElevenLabs) is not connected.** It is shown as unavailable and cannot be started.
2. **Live-tested: clone and test line only** (13 Dec 2026, synthetic speech). STS has not been run live. MiniMax returned no preview audio for the clone even with preview text, so the $0.30/1k preview part of the quote may not be billed (quotes can be slightly high).
3. **MiniMax deletes unused cloned voices after 7 days.** The user is warned; the voice must be re-cloned (a new charge) after expiry.
4. **Haitian Creole is not validated** by MiniMax (no `language_boost`), and **Chatterbox is validated for English only.** Both are labelled in the UI.
5. **Quality checks are heuristics.** Noise is estimated from the quietest 10 % of the audio and can flag steady tones. Single speaker and no music are confirmed by the user, not detected.
6. **Coins are shown, not debited.** The local ledger rate is 137 coins = $1 (configurable). Real payments remain out of scope.
7. **No AI script generation and no paid enhancement or voice isolation.** Local free processing only (trim, gate, silence trim, normalise, 24 kHz).
8. **No audio examples for performance presets or emotions**, and preset artwork is generic.
9. **Admin Panel deferred:** providers, prices and the flag are configured on the server (`config/cgstudio.php`, `.env`).
10. **STS uses reference samples, not the provider voice id**, because Chatterbox clones from reference audio.
11. **FR/ES/HT training scripts await native-speaker review.**
12. **Deleting a sample keeps its stored assets** (versioned asset rule); they are no longer used for training.
13. **Public sharing and moderation of voice presets are not available** until the Admin Panel exists.
