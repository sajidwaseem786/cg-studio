<?php

/*
| CG Studio — Module 1 (Project & Asset Management) settings.
| Storage is accessed only through the configured filesystem disk so the
| provider (local, S3, Cloudflare R2, ...) can change without code changes.
*/

return [
    'disk' => env('CGSTUDIO_DISK', 'local'),

    // Per-user storage allowance until Module 8 (billing / paid storage) exists.
    'default_storage_limit_mb' => (int) env('CGSTUDIO_STORAGE_LIMIT_MB', 5120),

    // Must not exceed PHP upload_max_filesize / post_max_size on the host.
    'max_upload_mb' => (int) env('CGSTUDIO_MAX_UPLOAD_MB', 128), // V1.41 AM-014: 128 MB per uploaded file

    // Usage at or above this percentage is shown as "limited" (yellow).
    'storage_warning_percent' => 80,

    'default_folders' => [
        ['code' => 'SCR', 'name' => '01 Screenplay', 'purpose' => 'Original screenplay, revised drafts, script analysis outputs.'],
        ['code' => 'CHR', 'name' => '02 Characters', 'purpose' => 'Character profiles, portraits, wardrobe references and visual consistency references.'],
        ['code' => 'STB', 'name' => '03 Storyboards', 'purpose' => 'Storyboard sequences, panels, notes and approved references.'],
        ['code' => 'SHT', 'name' => '04 Scenes & Shots', 'purpose' => 'Scene breakdowns, shot plans, start/end frames, camera and lighting references.'],
        ['code' => 'AUD', 'name' => '05 Audio & Voice', 'purpose' => 'Dialogue, voice, music and sound assets; track assignments.'],
        ['code' => 'FIN', 'name' => '06 Final Production', 'purpose' => 'Approved outputs, upscaled masters, exports and delivery files.'],
    ],

    // "Auto by file type" upload routing → default folder code.
    'auto_folder' => [
        'document' => 'SCR',
        'image' => 'SHT',
        'video' => 'SHT',
        'audio' => 'AUD',
    ],

    'asset_types' => [
        'image' => ['label' => 'Image', 'code' => 'IMG', 'icon' => '▧', 'extensions' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'tif', 'tiff']],
        'video' => ['label' => 'Video', 'code' => 'VID', 'icon' => '▷', 'extensions' => ['mp4', 'mov', 'm4v', 'webm', 'mkv', 'avi']],
        'audio' => ['label' => 'Audio', 'code' => 'AUD', 'icon' => '♫', 'extensions' => ['wav', 'mp3', 'aac', 'm4a', 'flac', 'ogg', 'aif', 'aiff']],
        'document' => ['label' => 'Document', 'code' => 'DOC', 'icon' => '≡', 'extensions' => ['pdf', 'doc', 'docx', 'txt', 'rtf', 'fdx', 'fountain', 'md', 'csv']],
    ],

    /*
    | AI generation (fal.ai). Switches on by itself when FAL_KEY is set in .env
    | (set CGSTUDIO_AI_ENABLED=false to switch it off again). Nothing is charged
    | without a click: every request shows its estimated cost first.
    |
    | Prices are USD, copied from the fal.ai model pages on 2026-12-07. fal.ai can change
    | them: run `php artisan cgstudio:fal-check` to compare with fal.ai's pricing API, and
    | override any price with its FAL_PRICE_* variable in .env.
    | Model ids, request fields and prices: https://fal.ai/models/<model id>
    */
    'ai' => [
        'enabled' => (bool) env('CGSTUDIO_AI_ENABLED', true),
        'fal' => [
            'key' => env('FAL_KEY'),
            'queue_url' => env('FAL_QUEUE_URL', 'https://queue.fal.run'),
            'rest_url' => env('FAL_REST_URL', 'https://rest.fal.ai'),     // file uploads (fal CDN)
            'api_url' => env('FAL_API_URL', 'https://api.fal.ai'),        // platform API (pricing check)
            'poll_seconds' => 5,
            'max_polls' => 240, // ~20 minutes (long videos can queue for a while)
            'submit_retries' => 3, // fal.ai busy (429 / 5xx) → try again later
        ],

        // V1.41 AM-005: Runware (second provider). Used only for models whose Runware route an administrator
        // has verified in Admin Panel → Models. Docs: https://runware.ai/docs/models-api/introduction
        'runware' => [
            'key' => env('RUNWARE_API_KEY'),
            'url' => env('RUNWARE_API_URL', 'https://api.runware.ai/v1'),
            'poll_seconds' => 5,
        ],

        // Independent queues per provider: php artisan queue:work --queue=ai-fal,ai-runware,default
        'queues' => [
            'fal' => env('CGSTUDIO_QUEUE_FAL', 'ai-fal'),
            'runware' => env('CGSTUDIO_QUEUE_RUNWARE', 'ai-runware'),
        ],

        /*
        | How stored files reach fal.ai (stored files are private):
        | - fal_storage (default): uploaded to fal.ai's own file storage with your key, works from any computer.
        | - data_uri: embedded in the request (max_inline_mb).
        | - signed_url: temporary signed link to this app (only when the app is reachable from the internet).
        */
        'media_input' => env('CGSTUDIO_AI_MEDIA_INPUT', 'fal_storage'),
        'max_inline_mb' => 20,
        'max_storage_mb' => 90, // larger files need fal.ai's multipart upload

        'max_variations' => 4,
        'image_sizes' => [
            'portrait_4_3' => 'Portrait 3:4',
            'portrait_16_9' => 'Portrait 9:16 (full body)',
            'square_hd' => 'Square HD',
            'landscape_16_9' => 'Landscape 16:9',
        ],

        // Images (Modules 3–5). FLUX.2 [pro]: $0.03 for the first output megapixel + $0.015 per extra
        // input or output megapixel. Our outputs are ≤ 1 MP and reference images are sent at ≤ 1024 px,
        // so the estimate is 0.03 + 0.015 × number of reference images.
        'models' => [
            'fal-ai/flux-2-pro/edit' => [
                'label' => 'FLUX.2 [pro] Edit — from reference images',
                'help' => 'Best for consistency: uses your approved reference images (face, wardrobe) and creates a new view or variation.',
                'needs_references' => true,
                'price' => env('FAL_PRICE_FLUX2_PRO_EDIT', 0.03), 'price_extra_mp' => env('FAL_PRICE_FLUX2_EXTRA_MP', 0.015), 'price_unit' => 'megapixel',
            ],
            'fal-ai/flux-2-pro' => [
                'label' => 'FLUX.2 [pro] — from text only',
                'help' => 'Designs a new character from the written profile when you have no reference image yet.',
                'needs_references' => false,
                'price' => env('FAL_PRICE_FLUX2_PRO', 0.03), 'price_extra_mp' => env('FAL_PRICE_FLUX2_EXTRA_MP', 0.015), 'price_unit' => 'megapixel',
            ],
        ],

        // Shot video from the approved start + end frames (Module 6, also bridge shots).
        // Generated sound is always off: dialogue is assigned per character instead.
        'video_models' => [
            'fal-ai/kling-video/v2.5-turbo/pro/image-to-video' => [
                'label' => 'Kling 2.5 Turbo Pro — start + end frame',
                'help' => 'Animates from the approved start frame to the end frame. 5 or 10 seconds.',
                'adapter' => 'kling', 'durations' => [5, 10],
                'price' => env('FAL_PRICE_KLING25_TURBO_PRO', 0.07), 'price_unit' => 'second',
            ],
            'fal-ai/kling-video/o3/standard/image-to-video' => [
                'label' => 'Kling O3 Standard — start + end frame, 3–15 s',
                'help' => 'Newer Kling model with any length from 3 to 15 seconds.',
                'adapter' => 'kling_o3', 'durations' => range(3, 15),
                'price' => env('FAL_PRICE_KLING_O3_STANDARD', 0.14), 'price_unit' => 'second', // fal.ai pricing API 2026-12-07 (page: $0.084 sound off)
            ],
            'fal-ai/veo3.1/fast/first-last-frame-to-video' => [
                'label' => 'Veo 3.1 Fast — first + last frame',
                'help' => 'Google Veo between the two frames at 720p. 4, 6 or 8 seconds.',
                'adapter' => 'veo', 'durations' => [4, 6, 8],
                'price' => env('FAL_PRICE_VEO31_FAST', 0.15), 'price_unit' => 'second', // fal.ai pricing API 2026-12-07 (page: $0.10 sound off)
            ],
        ],

        'voice_models' => [
            'fal-ai/minimax/speech-02-hd' => [
                'label' => 'MiniMax Speech-02 HD',
                'help' => 'Natural voices with speed, pitch and emotion.',
                'adapter' => 'minimax', 'speed' => [0.5, 2],
                'voices' => ['Wise_Woman', 'Calm_Woman', 'Lively_Girl', 'Lovely_Girl', 'Sweet_Girl_2', 'Exuberant_Girl', 'Inspirational_girl', 'Abbess', 'Friendly_Person',
                    'Deep_Voice_Man', 'Casual_Guy', 'Patient_Man', 'Determined_Man', 'Elegant_Man', 'Young_Knight', 'Decent_Boy', 'Imposing_Manner'],
                'emotions' => ['neutral', 'happy', 'sad', 'angry', 'fearful', 'disgusted', 'surprised'],
                'price' => env('FAL_PRICE_MINIMAX_SPEECH02_HD', 0.10), 'price_unit' => '1k_chars',
            ],
            'fal-ai/elevenlabs/tts/turbo-v2.5' => [
                'label' => 'ElevenLabs Turbo v2.5',
                'help' => 'ElevenLabs stock voices.',
                'adapter' => 'elevenlabs', 'speed' => [0.7, 1.2],
                'voices' => ['Rachel', 'Aria', 'Sarah', 'Laura', 'Charlotte', 'Alice', 'Matilda', 'Jessica', 'Lily', 'River',
                    'Roger', 'Charlie', 'George', 'Callum', 'Liam', 'Will', 'Eric', 'Chris', 'Brian', 'Daniel', 'Bill'],
                'emotions' => [],
                'price' => env('FAL_PRICE_ELEVENLABS_TURBO25', 0.05), 'price_unit' => '1k_chars',
            ],
        ],

        // Human performance capture → video. The recording is never split.
        'performance_models' => [
            'minimax/h3-max/recast' => [
                'label' => 'MiniMax H3 Max Recast',
                'help' => 'Replaces the person in your recording with the target image, keeping the motion, gestures and camera. Recording 5–15 s (one continuous shot).',
                'adapter' => 'recast', 'resolutions' => ['768P', '1080P'], 'min_seconds' => 5, 'max_seconds' => 15,
                // $0.085 / s (768p) or $0.17 / s (1080p), 5 s minimum, + $0.022 per 1,000 input-video tokens after
                // the first 4,096 (about 6,750 tokens per second of recording).
                'prices' => ['768P' => env('FAL_PRICE_RECAST_768P', 0.085), '1080P' => env('FAL_PRICE_RECAST_1080P', 0.17)],
                'price_unit' => 'second', 'min_units' => 5,
                'token_fee' => ['per_second' => 6750, 'free' => 4096, 'price_per_1k' => env('FAL_PRICE_RECAST_1K_TOKENS', 0.022)],
            ],
            'fal-ai/wan/v2.2-14b/animate/move' => [
                'label' => 'Wan 2.2 Animate Move (until 4 Jan 2027)',
                'help' => 'Moves the target image exactly like the recorded performance, up to 30 s. fal.ai removes this model on 4 January 2027.',
                'adapter' => 'wan_animate', 'resolutions' => ['480p', '580p', '720p'], 'max_seconds' => 30,
                'prices' => ['480p' => env('FAL_PRICE_WAN22_480P', 0.04), '580p' => env('FAL_PRICE_WAN22_580P', 0.06), '720p' => env('FAL_PRICE_WAN22_720P', 0.08)],
                'price_unit' => 'second', 'available_until' => '2027-01-04',
            ],
        ],

        // Module 7 — upscaling of approved takes. Price per second of video, by OUTPUT height:
        // up to 720p $0.01, 720p–1080p $0.02, above 1080p $0.08; doubled for 60 fps output; half for Gaia 2.
        // (fal.ai's pricing API does not list Topaz — prices copied from fal.ai/models/fal-ai/topaz/upscale/video.)
        // V1.43 integrated writing assistant (Create / Analyse Writing). Prices per 1M tokens are set by an administrator
        // (Admin Panel → Pricing) or .env; with no price the assistant cannot be quoted, so nothing can be charged.
        'text_models' => [
            'openai/responses' => [
                'label' => 'Writing assistant', 'adapter' => 'openai', 'price_unit' => '1M tokens',
                'model' => env('OPENAI_TEXT_MODEL', 'gpt-6.3-astra'),
                'prices' => ['input' => env('OPENAI_PRICE_INPUT_PER_MTOK'), 'output' => env('OPENAI_PRICE_OUTPUT_PER_MTOK')],
            ],
        ],
        'upscale_models' => [
            'fal-ai/topaz/upscale/video' => [
                'label' => 'Topaz Video Upscale',
                'help' => 'Topaz Video AI upscaling (up to 4× per clip) with optional frame interpolation.',
                'adapter' => 'topaz', 'price_unit' => 'second', 'max_factor' => 4,
                'prices' => ['720' => env('FAL_PRICE_TOPAZ_720P', 0.01), '1080' => env('FAL_PRICE_TOPAZ_1080P', 0.02), 'above' => env('FAL_PRICE_TOPAZ_4K', 0.08)],
                'enhancers' => [
                    'Proteus' => 'Proteus — fits most footage (recommended)',
                    'Gaia CG' => 'Gaia CG — rendered / AI-generated content',
                    'Gaia HQ' => 'Gaia HQ — clean high-quality sources',
                    'Artemis HQ' => 'Artemis HQ — denoise and sharpen soft sources',
                    'Gaia 2' => 'Gaia 2 — animation and motion graphics, 2× only, half price',
                ],
                'targets' => ['1080' => '1080p (Full HD)', '1440' => '1440p (2.5K)', '2160' => '2160p (4K UHD)'],
            ],
        ],

        // Module 7 — AI title animation (text-to-video). Prices per second of video.
        'title_models' => [
            'fal-ai/veo3.1/fast' => [
                'label' => 'Veo 3.1 Fast (text to video)', 'adapter' => 'veo_t2v',
                'help' => 'Best at rendering readable lettering. 4, 6 or 8 seconds, 720p or 1080p.',
                'price' => env('FAL_PRICE_VEO31_FAST', 0.15), 'price_unit' => 'second', 'durations' => [4, 6, 8],
            ],
            'fal-ai/kling-video/v2.5-turbo/pro/text-to-video' => [
                'label' => 'Kling 2.5 Turbo Pro (text to video)', 'adapter' => 'kling_t2v',
                'help' => 'Cheaper; lettering can come out less exact. 5 or 10 seconds.',
                'price' => env('FAL_PRICE_KLING25_T2V', 0.07), 'price_unit' => 'second', 'durations' => [5, 10],
            ],
        ],

        // V1.40 I10 — Square X removal. Mask-based fill: white = remove, black = preserve. Mask must match the image size.
        // fal.ai list price 2026-12-11: $0.05 per output megapixel, rounded up.
        'fill_models' => [
            'fal-ai/flux-pro/v1/fill' => [
                'label' => 'FLUX.1 [pro] Fill — Square X removal (mask)',
                'help' => 'Removes what is inside the Square X regions and rebuilds the background. Everything outside the mask is preserved.',
                'price' => env('FAL_PRICE_FLUX_FILL', 0.05), 'price_unit' => 'megapixel_rounded',
            ],
        ],

        // V1.40 I11 — targeted lip sync (prototype choice). One speaker's approved line per request.
        // Source video 2–10 s (720p/1080p), audio 2–60 s ≤ 5 MB. $0.014 per source second, billed in 5 s steps.
        'lipsync_models' => [
            'fal-ai/kling-video/lipsync/audio-to-video' => [
                'label' => 'Kling LipSync — audio to video',
                'help' => 'Re-times the mouth of the speaking character to one approved dialogue line. One speaker per request.',
                'price' => env('FAL_PRICE_KLING_LIPSYNC', 0.014), 'price_unit' => 'second', 'billing_step' => 5, 'min_units' => 5,
                'max_source_seconds' => 10,
            ],
        ],

        // V1.40 Multi-Camera — a new angle of the locked master performance (prototype candidate: Seedance reference video).
        // 720p, video reference input: $0.14515 per output second (0.6 × $0.2419). Reference video 2–15 s.
        // Quick Creation · Sound & Music (route 08). Prices and schemas from the fal.ai model pages, 13 Dec 2026.
        'sound_models' => [
            'fal-ai/elevenlabs/sound-effects/v2' => [
                'label' => 'ElevenLabs Sound Effects V2 — ambience & SFX (until 1 Feb 2027)',
                'help' => 'Sound effects and ambience from a description, 0.5–22 s, optional seamless loop. fal.ai removes this model on 1 February 2027.',
                'adapter' => 'eleven_sfx', 'categories' => ['ambience', 'sfx'], 'min_seconds' => 1, 'max_seconds' => 22, 'formats' => ['mp3', 'wav'],
                'price' => env('FAL_PRICE_ELEVENLABS_SFX_V2', 0.002), 'price_unit' => 'second', 'available_until' => '2027-02-01',
            ],
            'fal-ai/stable-audio-25/text-to-audio' => [
                'label' => 'Stable Audio 2.5 — music & ambience',
                'help' => 'Music or atmospheric beds from a description, any length up to 30 s here. WAV output.',
                'adapter' => 'stable_audio', 'categories' => ['music', 'ambience'], 'min_seconds' => 1, 'max_seconds' => 30, 'formats' => ['wav'],
                'price' => env('FAL_PRICE_STABLE_AUDIO_25', 0.20), 'price_unit' => 'request',
            ],
            'fal-ai/elevenlabs/music' => [
                'label' => 'ElevenLabs Music — instrumental',
                'help' => 'Instrumental music, 3–30 s here. MP3 output.',
                'adapter' => 'eleven_music', 'categories' => ['music'], 'min_seconds' => 3, 'max_seconds' => 30, 'formats' => ['mp3'],
                'price' => env('FAL_PRICE_ELEVENLABS_MUSIC', 0.60), 'price_unit' => 'minute_rounded',
            ],
        ],

        'reference_video_models' => [
            'bytedance/seedance-2.0/fast/reference-to-video' => [
                'label' => 'Seedance 2.0 Fast — reference video (new camera angle)',
                'help' => 'Re-films the locked master performance from the camera you configured. Matching timing is not guaranteed; review every angle.',
                'price' => env('FAL_PRICE_SEEDANCE_REF_VIDEO', 0.14515), 'price_unit' => 'second', 'durations' => range(4, 15),
            ],
        ],
    ],

    // Quick Creation (routes 02–08 + My creations). Set CGSTUDIO_QUICK=false to hide it; creations are kept.
    'quick' => [
        'enabled' => (bool) env('CGSTUDIO_QUICK', true),
        'max_references' => 3,
        'max_seconds' => 30, // CG Studio limit per generation (no automatic segmentation)
        'durations' => [5, 10, 15, 20, 25, 30], // V1.41 AM-015 duration choices (unsupported ones are disabled per model)
    ],

    // V1.41 generation flow: quote → confirmation → reservation → settle / release exactly once.
    // Off by default (decision 5): real jobs do not debit coins until real payments exist.
    'coins' => [
        'debit_generation' => (bool) env('CGSTUDIO_DEBIT_GENERATION', false),
        'quote_minutes' => 15,
    ],

    // V1.41 AM-017 job history retention (rolling, calendar years from creation).
    'history' => [
        'retention_years' => 5,
    ],

    // V1.41 AM-012 latest-media filmstrip page sizes.
    'media' => [
        'page_sizes' => [8, 12, 24, 48],
    ],

    // V1.40.1 I12 — Character Voice Studio. Set CGSTUDIO_I12=false to hide it; existing data is kept and the V1.40
    // voice workflow is unchanged. Every requirement shown to the user comes from the selected provider entry below
    // (no universal durations). Prices: fal.ai list prices 2026-12-13. Provider voices are never transferable.
    'voice_studio' => [
        'enabled' => (bool) env('CGSTUDIO_I12', true),
        'coins_per_usd' => (float) env('CGSTUDIO_COINS_PER_USD', 137), // 1 coin ≈ CAD 0.01 (1,000-coin pack = CAD 9.99) — to confirm
        'max_upload_mb' => 128,
        'formats' => ['wav', 'mp3', 'm4a', 'aac', 'ogg', 'oga', 'webm', 'flac'],
        'providers' => [
            'fal-ai/minimax/voice-clone' => [
                'method' => 'instant', 'label' => 'MiniMax Voice Clone (instant)', 'provider' => 'MiniMax via fal.ai', 'connector' => 'fal',
                'tts_model' => 'fal-ai/minimax/speech-02-hd',
                'languages' => ['en' => 'validated', 'fr' => 'validated', 'es' => 'validated', 'ht' => 'not validated'],
                'min_seconds' => 10, 'recommended_seconds' => 60, 'max_pack_seconds' => 300,
                'controls' => ['emotion', 'speed', 'pitch', 'volume', 'language', 'pronunciation'],
                'emotions' => ['neutral', 'happy', 'sad', 'angry', 'fearful', 'disgusted', 'surprised'],
                'emotional_recordings' => 'optional', // the clone works best from consistent, natural speech
                'processing' => 'About 1 minute',
                'price' => env('FAL_PRICE_MINIMAX_VOICE_CLONE', 1.50), 'preview_price_1k' => 0.30,
                'limitations' => ['One combined reference file is sent (accepted samples are joined, up to 5 minutes).',
                    'The provider deletes a cloned voice that is not used for speech within 7 days — run a voice test soon after cloning.',
                    'Whispering, shouting and sarcasm are not provider emotions; they are applied as delivery guidance only.',
                    'Haitian Kreyòl is not in the provider language list (not validated).'],
                'verification' => 'Speaker authorization recorded in CG Studio (no provider-side verification).',
                'recurring' => 'None listed by the provider.',
            ],
            'elevenlabs/professional-voice-clone' => [
                'method' => 'professional', 'label' => 'ElevenLabs Professional Voice Clone', 'provider' => 'ElevenLabs (direct account)', 'connector' => 'elevenlabs',
                'tts_model' => null,
                'languages' => ['en' => 'validated', 'fr' => 'validated', 'es' => 'validated', 'ht' => 'not validated'],
                'min_seconds' => 1800, 'recommended_seconds' => 7200, 'max_pack_seconds' => null,
                'controls' => ['speed', 'stability', 'similarity', 'language'],
                'emotions' => [],
                'emotional_recordings' => 'avoid', // provider asks for consistent, neutral single-speaker speech
                'processing' => 'Several hours of provider training',
                'price' => null,
                'limitations' => ['Needs a company ElevenLabs account (Creator plan or above) — not connected in this installation.',
                    'Only the speaker can verify their own voice (provider CAPTCHA reading step).',
                    'Singing is not supported. Audio must be a single, consistent speaker.'],
                'verification' => 'Mandatory provider-side speaker verification controlled by the speaker.',
                'recurring' => 'Provider subscription required (Creator plan or above).',
            ],
        ],
        'sts_models' => [
            'fal-ai/chatterbox/speech-to-speech' => [
                'label' => 'Chatterbox speech-to-speech', 'help' => 'Converts a recorded performance into the character voice using the approved reference samples.',
                'price' => env('FAL_PRICE_CHATTERBOX_STS', 0.015), 'price_unit' => 'minute',
                'languages' => ['en' => 'validated', 'fr' => 'not validated', 'es' => 'not validated', 'ht' => 'not validated'],
            ],
        ],
    ],

    // Module 7 — long upscale jobs: clips in flight at once, automatic retries per clip, and when a job
    // with no progress is considered stuck and resumed by `php artisan cgstudio:post-watchdog` (scheduled every minute).
    'upscale' => [
        'concurrency' => (int) env('CGSTUDIO_UPSCALE_CONCURRENCY', 3),
        'item_retries' => (int) env('CGSTUDIO_UPSCALE_RETRIES', 2),
        'stale_minutes' => (int) env('CGSTUDIO_UPSCALE_STALE_MINUTES', 15),
    ],
];
