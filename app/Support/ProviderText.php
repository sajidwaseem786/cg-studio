<?php

namespace App\Support;

/**
 * V1.41.2 AM-040: provider branding stays out of the filmmaker UI. Stored errors keep the provider's wording
 * (the Admin Panel shows them as they are); everything shown to a filmmaker passes through neutral().
 */
class ProviderText
{
    /** Filmmaker-facing version of a message: provider names, key names and provider model prefixes removed. */
    public static function neutral(?string $text): string
    {
        return ucfirst(self::strip($text));
    }

    private static function strip(?string $text): string
    {
        $s = (string) $text;
        if ($s === '') {
            return '';
        }
        // External provider / playground links first, then names.
        $s = preg_replace('~https?://\S*(?:fal\.(?:ai|run|media)|runware\.ai)\S*~i', '[link removed]', $s);
        $s = preg_replace('~\b(?:fal-ai|runware|bfl)[/:]~i', '', $s);
        $s = preg_replace('~\b(?:FAL_KEY|RUNWARE_API_KEY)\b~', 'the service key', $s);
        $s = preg_replace('~\b(?:fal\.ai|fal\.run|fal\.media|Runware)\b~i', 'the AI service', $s);

        return $s;
    }

    /** Technical model id without the provider prefix (e.g. fal-ai/kling-video/… → kling-video/…). */
    public static function id(?string $id): string
    {
        return self::strip($id);
    }

    /** Display name of a model id: its catalogue label when known, otherwise the id without the provider prefix. */
    public static function model(?string $id): string
    {
        $id = (string) $id;
        if ($id === '') {
            return '';
        }
        foreach ((array) config('cgstudio.ai', []) as $group) {
            if (is_array($group) && isset($group[$id]) && is_array($group[$id]) && ! empty($group[$id]['label'])) {
                return self::strip((string) $group[$id]['label']);
            }
        }

        return self::strip($id);
    }
}
