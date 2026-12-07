<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Small words for a parent's screens that the translation files cannot reach on their own. "3 days ago" is written here because the
 * date library has no Cebuano, and a half English line would look broken.
 */
class ParentWords
{
    public static function ago(CarbonInterface $when): string
    {
        $seconds = max(0, now()->getTimestamp() - $when->getTimestamp());

        [$count, $unit] = match (true) {
            $seconds < 3600 => [(int) floor($seconds / 60), 'minute'],
            $seconds < 86400 => [(int) floor($seconds / 3600), 'hour'],
            $seconds < 604800 => [(int) floor($seconds / 86400), 'day'],
            $seconds < 2592000 => [(int) floor($seconds / 604800), 'week'],
            $seconds < 31536000 => [(int) floor($seconds / 2592000), 'month'],
            default => [(int) floor($seconds / 31536000), 'year'],
        };

        if ($count < 1) {
            return __('just now');
        }

        return __($count === 1 ? "1 {$unit} ago" : ":count {$unit}s ago", ['count' => $count]);
    }
}
