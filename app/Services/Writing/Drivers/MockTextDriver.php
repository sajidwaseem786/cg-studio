<?php

namespace App\Services\Writing\Drivers;

use App\Services\Screenplay\ScreenplayRecognizer;
use App\Services\Writing\ImportContract;

/**
 * Deterministic simulation of the writing assistant (no network, no provider, labelled "Simulation" in the UI).
 * Analyse: extracts the source with the free recognizer and returns it as a contract document.
 * Create: returns a one-scene draft built from the idea. Test hooks: $behaviour (ok|timeout|incomplete|malformed|fail|refused).
 */
class MockTextDriver implements TextDriver
{
    public static string $behaviour = 'ok';

    public static int $calls = 0;

    public function name(): string
    {
        return 'mock';
    }

    public function live(): bool
    {
        return false;
    }

    public function send(string $model, string $instructions, string $input, array $schema, int $maxOutputTokens, string $idempotencyKey): array
    {
        self::$calls++;
        $usage = ['input_tokens' => (int) ceil(mb_strlen($instructions.$input) / 4), 'output_tokens' => 0];
        if (self::$behaviour === 'fail') {
            throw new TextDriverFailed('The writing assistant refused the request (simulated). Nothing was charged.');
        }
        if (self::$behaviour === 'timeout') {
            throw new TextDriverUncertain('No answer before the time limit (simulated).');
        }
        $source = preg_match('/<<<SOURCE\n(.*)\nSOURCE>>>/s', $input, $m) ? $m[1] : '';
        $mode = str_contains($instructions, 'script supervisor') ? 'analyse' : 'create';
        if ($mode === 'analyse') {
            $doc = ImportContract::fromRecognized((new ScreenplayRecognizer)->recognize($source), $source);
        } else {
            $idea = trim($source) !== '' ? trim(preg_replace('/\s+/', ' ', $source)) : 'An untitled idea';
            $screenplay = "INT. ROOM - DAY\n\nThe story begins: ".mb_substr($idea, 0, 400)."\n\nNARRATOR (V.O.)\nThis is a simulated draft.";
            $doc = ImportContract::fromRecognized((new ScreenplayRecognizer)->recognize($screenplay), $screenplay);
            $doc['mode'] = 'create';
            $doc['screenplay'] = $screenplay;
            $doc['logline'] = 'Draft logline (simulation): '.mb_substr($idea, 0, 200);
        }
        $text = json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $usage['output_tokens'] = (int) ceil(mb_strlen($text) / 4);
        if (self::$behaviour === 'incomplete') {
            return ['status' => 'incomplete', 'text' => mb_substr($text, 0, (int) (mb_strlen($text) / 2)), 'usage' => ['output_tokens' => (int) ($usage['output_tokens'] / 2)] + $usage, 'response_id' => 'mock_'.substr($idempotencyKey, 0, 12)];
        }
        if (self::$behaviour === 'malformed') {
            return ['status' => 'completed', 'text' => '{"schemaVersion": "wrong", "characters": "none"}', 'usage' => $usage, 'response_id' => 'mock_'.substr($idempotencyKey, 0, 12)];
        }
        if (self::$behaviour === 'refused') {
            return ['status' => 'refused', 'text' => '', 'usage' => $usage, 'response_id' => 'mock_'.substr($idempotencyKey, 0, 12)];
        }

        return ['status' => 'completed', 'text' => $text, 'usage' => $usage, 'response_id' => 'mock_'.substr($idempotencyKey, 0, 12)];
    }
}
