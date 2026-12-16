<?php

/**
 * A teacher's own photo or drawing on a story (App\Services\ActivityPhotos). The numbers are the team's own choice, approved with
 * the preview of 2026-12-16; none of them is a DepEd rule. The website and the phone shrink a picture before sending it, so
 * everything after the first line is the server's own second look.
 */
return [

    // The biggest file a teacher may choose. The page or the phone shrinks it before it is sent.
    'max_choose_mb' => 12,

    // The biggest file the server accepts as it is sent, in kilobytes.
    'max_upload_kb' => 3072,

    // The shortest side a picture may have, in pixels.
    'min_side' => 300,

    // The longest side of the copy that is kept, in pixels.
    'save_side' => 640,

    // The most pixels the server will open (a small file can be very large once it is opened).
    'max_pixels' => 16_000_000,

    // How many pictures of their own one teacher may keep, so one account cannot fill the database.
    'per_teacher' => 50,

];
