<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Opens a picture a teacher sent and saves it again, small. Saving it again also drops the hidden data a phone writes into a
 * photo (such as where it was taken). The result is always a JPEG, with anything see-through filled white.
 *
 * Needs PHP's image library (GD). The live server has it; on a Windows computer turn on `extension=gd` in php.ini.
 */
class PhotoFrame
{
    private const KINDS = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    /**
     * @return string the JPEG bytes to keep
     *
     * @throws ValidationException under `photo`, in words a teacher can act on
     */
    public static function prepare(string $bytes): string
    {
        if (! function_exists('imagecreatefromstring')) {
            self::refuse('This server cannot prepare pictures right now.');
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false || ! in_array($info[2], self::KINDS, true)) {
            self::refuse('Choose a JPG, PNG or WebP picture.');
        }

        [$width, $height] = $info;
        $min = (int) config('activity_photos.min_side');
        if (min($width, $height) < $min) {
            self::refuse("That picture is only {$width} by {$height} pixels. Choose one at least {$min} pixels on its short side.");
        }
        if ($width * $height > (int) config('activity_photos.max_pixels')) {
            self::refuse('That picture is too large. Choose a smaller one.');
        }

        // An animated WebP cannot be opened here, and ends up with this refusal.
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            self::refuse('That picture could not be opened. Choose a different one. Animated pictures are not allowed.');
        }

        $scale = min(1, (int) config('activity_photos.save_side') / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $copy = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($copy, 0, 0, imagecolorallocate($copy, 255, 255, 255));
        imagecopyresampled($copy, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        imagejpeg($copy, null, 82);

        return (string) ob_get_clean();
    }

    private static function refuse(string $message): never
    {
        throw ValidationException::withMessages(['photo' => $message]);
    }
}
