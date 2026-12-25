<?php

/*
 * V1.43 — AM-045I One-Click Project Prompt Injection · AM-047 Automatic Production Preparation and Minimal Typing.
 * The integrated writing assistant is OFF by default: CG_WRITING_LIVE=true and a server-side OPENAI_API_KEY are both
 * required, and every request still needs a quote and confirmation. Prices are not hardcoded: they come from the
 * Admin Panel price book (cgstudio.ai.text_models), and with no price the integrated path refuses to quote.
 */
return [
    'contract_version' => 'cg-import/1.0',

    'limits' => [
        'source_chars' => 2_000_000,      // pasted text or extracted file text
        'response_bytes' => 4_000_000,    // a pasted / uploaded response
        'upload_kb' => 131072,            // 128 MB per file (inherited)
        'characters' => 500, 'looks' => 2000, 'environments' => 1000, 'props' => 2000, 'scenes' => 2000,
        'shots' => 10000, 'dialogue' => 50000, 'sound' => 10000, 'music' => 2000, 'blocking' => 10000,
        'continuity' => 5000, 'suggestions' => 5000, 'missing' => 5000, 'conflicts' => 5000, 'unmapped' => 5000,
        'max_clip_seconds' => 30,         // inherited: 30 s per generated clip
        'max_speakers' => 5,              // inherited I11: targeted lip-sync speakers per shot
    ],

    // Files a director may attach as source (text is extracted locally, free). Anything else is refused before any quote.
    'attachment_types' => ['txt', 'md', 'fountain', 'pdf', 'docx', 'fdx'],

    'writing' => [
        'live' => (bool) env('CG_WRITING_LIVE', false),
        'model_key' => 'openai/responses',
        'max_output_tokens' => (int) env('CG_WRITING_MAX_OUTPUT_TOKENS', 32000),
        'timeout_seconds' => (int) env('CG_WRITING_TIMEOUT', 240),
        'chars_per_token' => 3,           // conservative estimate for the quote (actual usage is reconciled)
    ],

    // Creative direction terms compiled into concrete instructions (keys match ProjectStory::DIRECTIONS / GENRES).
    'direction_instructions' => [
        'intimate' => 'Keep the drama close and personal: small spaces, quiet moments, subtext carried by looks and pauses rather than speeches.',
        'mystery' => 'Build suspense through gradual revelation: withhold key answers, plant clues early, delay explanations and end scenes on an open question.',
        'nostalgia' => 'Let memory shape the story: warm recollection, recurring objects with emotional history and a reflective, unhurried pace.',
    ],
    'genre_instructions' => [
        'Drama' => 'Ground every scene in a character want and an obstacle; let conflict come from relationships.',
        'Comedy' => 'Find humour in character and situation; set up and pay off jokes; keep scenes brisk.',
        'Thriller' => 'Raise the stakes scene by scene; use time pressure and reversals; keep the audience one step behind.',
        'Documentary' => 'Stay factual; separate observed material from interpretation; never invent statements by real people.',
        'Action' => 'Write clear, visual action beats with geography the audience can follow; vary pace between set pieces.',
        'Science fiction' => 'Establish the rules of the world early and keep them consistent; let the idea drive character choices.',
        'Fantasy' => 'Introduce the world through the character’s experience; keep its rules and costs consistent.',
        'Other' => 'Follow the tone and restrictions given below.',
    ],

    // Initial, editable template seeds (Admin Panel → Prompt templates → Writing templates). Placeholders are required.
    'placeholders' => ['project_context', 'compiled_direction', 'output_contract', 'source'],
    'template_seeds' => [
        'create' => "Act as a professional screenwriter and production planner. Develop the supplied idea within the approved project constraints. Respect the requested dialogue language, duration and continuity. Keep existing locked material intact. Produce a title, logline, synopsis, full story and screenplay with numbered scenes, professional scene headings, action, speaker cues, parentheticals and dialogue. Prepare the applicable production breakdown using the supplied output contract. Label invented creative material as draft or suggestion. List unresolved decisions separately.\nProject information {{project_context}}\nCreative direction {{compiled_direction}}\nOutput contract {{output_contract}}\nWriting or attachment reference {{source}}",
        'analyse' => "Act as a script supervisor and assistant director. Extract the supplied screenplay faithfully. Preserve the original order, dialogue, spelling, language and names. Link every extracted fact to its source scene and text span. Reuse recurring characters, places and props. Distinguish voice-over, off-screen dialogue and action. Leave missing facts empty and list ambiguities. Separate any proposed shot, performance or technical direction from extracted facts. Do not rewrite the story. Return the requested production breakdown.\nProject information {{project_context}}\nCreative direction {{compiled_direction}}\nOutput contract {{output_contract}}\nScreenplay or attachment reference {{source}}",
    ],
];
