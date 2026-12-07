<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * A parent's choice of language and text size for their own screens (config/parent_ui.php). The website's menu and the phone app
 * both read and save through here. Anyone who is not a parent always gets English at normal size.
 */
class ParentScreenSettings
{
    /** @return array{language: string, textSize: string, scale: float} */
    public static function of(?User $user): array
    {
        $parent = $user?->user_type === 'Parent' ? $user->parentProfile : null;

        $language = $parent?->ui_language;
        $size = $parent?->ui_text_size;

        $language = array_key_exists((string) $language, config('parent_ui.languages')) ? $language : 'en';
        $size = array_key_exists((string) $size, config('parent_ui.text_sizes')) ? $size : 'normal';

        return ['language' => $language, 'textSize' => $size, 'scale' => (float) config("parent_ui.text_sizes.{$size}.scale")];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'language' => ['sometimes', 'required', Rule::in(array_keys(config('parent_ui.languages')))],
            'text_size' => ['sometimes', 'required', Rule::in(array_keys(config('parent_ui.text_sizes')))],
        ];
    }

    /** @param array{language?: string, text_size?: string} $data checked with rules() */
    public static function save(User $user, array $data): void
    {
        $changes = array_filter([
            'ui_language' => $data['language'] ?? null,
            'ui_text_size' => $data['text_size'] ?? null,
        ]);

        if ($changes !== []) {
            $user->parentProfile->update($changes);
        }
    }

    /** The choice with every option, for the phone app (which cannot read the config). */
    public static function forPhone(User $user): array
    {
        $now = self::of($user);

        return [
            'language' => $now['language'],
            'textSize' => $now['textSize'],
            'languages' => collect(config('parent_ui.languages'))->map(fn ($l, $key) => ['key' => $key, 'label' => $l['name']])->values()->all(),
            'textSizes' => collect(config('parent_ui.text_sizes'))->map(fn ($s, $key) => ['key' => $key, 'label' => $s['name'], 'scale' => $s['scale']])->values()->all(),
        ];
    }
}
