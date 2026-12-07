<?php

/*
 | The language and text size a parent can choose for their OWN screens, on the website and in the phone app. The child's, the
 | teacher's and the admin's screens never change, and neither do stories, activities, names, the four reading step names or the
 | legal pages and consent wording.
 |
 | The Filipino and Cebuano words (lang/fil.json, lang/ceb.json) are a DRAFT written without a native speaker. A speaker of each
 | should read them before release. A line that is missing from a file simply shows in English.
 */

return [
    'languages' => [
        'en' => ['name' => 'English', 'short' => 'EN'],
        'fil' => ['name' => 'Filipino', 'short' => 'FIL'],
        'ceb' => ['name' => 'Cebuano', 'short' => 'CEB'],
    ],

    'text_sizes' => [
        'normal' => ['name' => 'Normal', 'scale' => 1.0],
        'large' => ['name' => 'Large', 'scale' => 1.12],
        'larger' => ['name' => 'Larger', 'scale' => 1.25],
    ],
];
