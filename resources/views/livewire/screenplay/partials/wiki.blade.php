{{-- V1.41.2 AM-025L–AM-025R: contextual screenplay formatting guide (Mini Wiki), opened from screenplay import. --}}
@php
    $p1 = "Write a short film screenplay in the CG Studio Markdown format.\nRules:\n- Start every scene with: ## SCENE 01 — SHORT TITLE (numbered 01, 02, …)\n- Under each scene heading add these lines when known: **Time:** 00:00–00:15, **Location:** …, **Environment:** …, **Time of day:** …\n- Write the action as plain sentences.\n- Put each speaking character on its own line as: ### NAME (capitals)\n- Put acting directions on the next line in brackets and italics: *(Nervous, stepping back)*\n- Then the dialogue line(s).\n- Add **Camera:** and **Sound:** lines where they matter.\n- Use (V.O.) or (O.S.) after the name for voice-over or off-screen lines.\n- Do not invent details I did not give you; leave a line out when unknown.\nStory: [describe your story here]";
    $p2 = "Convert the screenplay below into the CG Studio Markdown screenplay format WITHOUT changing the story, dialogue or order.\nRules:\n- Each scene heading (INT./EXT. …) becomes: ## SCENE 01 — SHORT TITLE, followed by **Location:**, **Time of day:** and, when it was INT or EXT, **Setting:** INT or EXT.\n- Character cues become ### NAME, parentheticals become *(…)* on the next line, dialogue stays word for word.\n- Camera directions (ANGLE ON, CLOSE ON, DOLLY …) become **Camera:** lines; sound cues become **Sound:** lines; transitions become **Transition:** lines.\n- Keep V.O. and O.S. after the character name.\n- Do not add, remove or rewrite anything else. Mark anything you cannot place with [UNSURE].\nScreenplay:\n[paste your screenplay here]";
    $ex = "## SCENE 01 — THE ARRIVAL\n**Time:** 00:00–00:15\n**Location:** Downtown\n**Environment:** Modern city street\n**Time of day:** Afternoon\n\nA young woman suddenly appears beside a busy road.\n\n### MARIA\n*(Frightened, stepping backwards)*\n\nWhat kind of place is this?\n\n**Camera:** Slow dolly-in.\n**Sound:** Traffic and distant sirens.";
    $cssp = "[TITLE] The Arrival\n[SCENE 01] The arrival\n[LOCATION] Downtown\n[TOD] Afternoon\n[CHARACTER] MARIA — young woman, 25, red coat\n[ACTION] Maria appears beside a busy road.\n[DIALOGUE MARIA] (frightened) What kind of place is this?\n[VO NARRATOR] She had never seen this city.\n[CAMERA] Slow dolly-in\n[SOUND] Traffic and distant sirens\n[PROP] Mobile phone";
@endphp
<div class="cg142-wiki" x-show="wiki" x-cloak @keydown.escape.window="wiki = false" role="dialog" aria-modal="true" aria-labelledby="wiki-title">
    <div class="cg142-wiki-box">
        <div class="row between"><h3 id="wiki-title">Screenplay formatting guide</h3><button type="button" @click="wiki = false" aria-label="Close guide">✕</button></div>
        <section>
            <h4>WIKI-SCR-001 — Creating a CG Studio screenplay</h4>
            <p>Use Markdown: one <code>## SCENE 01 — TITLE</code> line per scene, then <code>**Location:**</code>, <code>**Time of day:**</code> and optional <code>**Time:**</code>, <code>**Environment:**</code>, <code>**Camera:**</code>, <code>**Sound:**</code> lines. Each speaking character is a <code>### NAME</code> line, an acting direction in <code>*(…)*</code>, then the dialogue. INT./EXT. headings are not needed.</p>
            <p><b>Valid example</b></p>
            <pre>{{ $ex }}</pre>
            <p><b>Copyable ChatGPT prompt</b></p>
            <textarea readonly rows="6" onclick="this.select()" aria-label="Prompt for creating a screenplay">{{ $p1 }}</textarea>
            <button type="button" class="small" x-data @click="navigator.clipboard?.writeText(@js($p1))">⧉ Copy prompt</button>
            <p><b>CSSP (proposed CG Studio Structured Screenplay)</b> — one tag per line:</p>
            <pre>{{ $cssp }}</pre>
        </section>
        <section>
            <h4>WIKI-SCR-002 — Converting an existing screenplay</h4>
            <p>A standard screenplay (INT./EXT. headings, character names in capitals, parentheticals) can be imported directly. To add timestamps, environments, camera and sound lines, convert it first:</p>
            <textarea readonly rows="6" onclick="this.select()" aria-label="Prompt for converting a screenplay">{{ $p2 }}</textarea>
            <button type="button" class="small" x-data @click="navigator.clipboard?.writeText(@js($p2))">⧉ Copy prompt</button>
        </section>
        <section>
            <h4>Common errors and how to correct them</h4>
            <ul>
                <li><b>“No scenes were recognised”</b> — each scene needs a heading: <code>INT. KITCHEN - NIGHT</code>, <code>## SCENE 01 — TITLE</code> or <code>[SCENE 01]</code>.</li>
                <li><b>Dialogue counted as action</b> — put the character name alone on its own line (<code>MARIA</code> or <code>### MARIA</code>), with the line directly below.</li>
                <li><b>“No location / time of day given”</b> — add <code>**Location:**</code> and <code>**Time of day:**</code>, or use a full INT./EXT. heading. CG Studio never guesses them.</li>
                <li><b>Same character twice</b> (MARIA and MARIA LOPEZ) — use one spelling everywhere, or untick the extra name in the preview.</li>
                <li><b>Scene number repeated</b> — number scenes 01, 02, 03 … once each.</li>
                <li><b>Unrecognised lines</b> — text before the first scene, or a <code>**Field:**</code> CG Studio does not know. Move it into a scene or remove it.</li>
            </ul>
        </section>
    </div>
</div>
