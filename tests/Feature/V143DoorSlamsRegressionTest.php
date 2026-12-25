<?php

namespace Tests\Feature;

use App\Services\Screenplay\ScreenplayRecognizer;
use Tests\TestCase;

/**
 * V1.43 §09 — the known DOOR SLAMS defect: an uppercase action line followed by text was taken as a speaker cue,
 * creating a "DOOR SLAMS." character and turning the next action line into dialogue. Written to fail before the fix.
 */
class V143DoorSlamsRegressionTest extends TestCase
{
    private function example(): array
    {
        return (new ScreenplayRecognizer)->recognize(file_get_contents(base_path('tests/Fixtures/v143/example.txt')), 'standard');
    }

    public function test_uppercase_action_does_not_become_a_speaker(): void
    {
        $r = $this->example();
        $names = array_keys($r['characters']);
        $this->assertNotContains('DOOR SLAMS.', $names);
        $this->assertNotContains('DOOR SLAMS', $names);
        $speakers = collect($r['scenes'])->flatMap(fn ($s) => array_column($s['dialogue'], 'speaker'))->unique()->values()->all();
        $this->assertNotContains('DOOR SLAMS.', $speakers);
        $texts = collect($r['scenes'])->flatMap(fn ($s) => array_column($s['dialogue'], 'text'))->all();
        $this->assertNotContains('Maya freezes.', $texts, 'The action line after DOOR SLAMS must not become dialogue.');
    }

    public function test_adjacent_voice_over_without_blank_line_is_kept(): void
    {
        $r = $this->example();
        $vo = collect($r['scenes'][0]['dialogue'])->firstWhere('mode', 'voice_over');
        $this->assertNotNull($vo, 'ELI (V.O.) directly after an action line must stay a voice-over speech.');
        $this->assertSame('ELI', $vo['speaker']);
        $this->assertSame('Only the wind, Maya.', $vo['text']);
    }

    public function test_uncertain_cue_goes_to_the_review_queue(): void
    {
        $r = $this->example();
        $this->assertNotEmpty($r['uncertain_cues'] ?? []);
        $this->assertSame('DOOR SLAMS.', $r['uncertain_cues'][0]['text']);
    }
}
