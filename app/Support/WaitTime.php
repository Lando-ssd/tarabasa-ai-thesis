<?php

namespace App\Support;

/** How long to wait, in words a person can read: seconds up to a minute, then whole minutes (rounded up). */
class WaitTime
{
    public static function words(int $seconds): string
    {
        if ($seconds <= 60) {
            return $seconds.' second'.($seconds === 1 ? '' : 's');
        }

        return ((int) ceil($seconds / 60)).' minutes';
    }
}
