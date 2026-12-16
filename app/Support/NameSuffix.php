<?php

namespace App\Support;

/**
 * "Jr.", "Sr.", "II" and the like. They are kept at the end of the last name ("Cruz Jr."), so every screen, list, card and message
 * that shows a name shows them without any change. The forms show them in their own box: split() takes one off for editing and
 * join() puts the chosen one back.
 */
class NameSuffix
{
    public const CHOICES = ['Jr.', 'Sr.', 'II', 'III', 'IV'];

    /** A last name: letters, spaces, hyphens and apostrophes, and the dot only as part of a closing "Jr." or "Sr.". */
    public const LAST_NAME_REGEX = '/^[\p{L}\s\'\-]+(?:,?\s+(?:jr|sr)\.)?$/iu';

    /** @return array{0: string, 1: ?string} the last name without its suffix, and the suffix (null when there is none) */
    public static function split(?string $lastName): array
    {
        $lastName = trim((string) $lastName);

        if (preg_match('/^(.*?[^\s,])[\s,]+(jr\.?|sr\.?|ii|iii|iv)$/iu', $lastName, $found) !== 1) {
            return [$lastName, null];
        }

        $typed = rtrim(mb_strtolower($found[2]), '.');
        $choice = collect(self::CHOICES)->first(fn (string $c) => rtrim(mb_strtolower($c), '.') === $typed);

        return [$found[1], $choice];
    }

    /** The last name to keep: the chosen suffix, or one typed into the box itself when none was chosen. */
    public static function join(?string $lastName, ?string $suffix): string
    {
        [$base, $typed] = self::split($lastName);
        $suffix = $suffix ?: $typed;

        return $suffix ? $base.' '.$suffix : $base;
    }
}
