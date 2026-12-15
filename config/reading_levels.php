<?php

/*
 * The words a Teacher sees for the four reading levels (the panel's advice, December 2026).
 *
 * The panel said "Frustration" is a harsh word to put beside a child's name. The Department of Education's Phil-IRI manual
 * (2018) still calls the third level "Frustration", and the numbers that decide it are exactly the same as before
 * (config/diagnostic.php, `check`; Table 7 and Table 8 of the manual). Only the word on our screens changed.
 *
 * The keys below ('non', 'frustration', 'instructional', 'independent') are what the code and the database use, and they do
 * not change. Change a word here and every Teacher screen, the phone API and the public How it works page follow. The phone
 * app is TypeScript and cannot read this file, so it keeps its own copy of the third word (mobile/src/teacher/ClassScreen.tsx);
 * tests/Feature/ReadingLevelNamesTest.php fails if the two drift.
 *
 * Why "Emerging" and not "Needs support": "Needs support" is already the Alerts' word for a child who has had low readings in a
 * row (the Alerts chip, the roster tag, the Analytics tile). Using it for a reading level too would let a teacher mix up two
 * different things, because a child at the Independent level can still get that alert. "Emerging" is used nowhere else in the
 * app and reads as a way forward (Non-reader, Emerging, Instructional, Independent) rather than a fault.
 *
 * Children and Parents never see these words. A child sees four steps; a Parent sees the same steps and, on "Why this step",
 * Easy, Just right and Too hard for now.
 */
return [

    'names' => [
        'non' => 'Non-reader',
        'frustration' => 'Emerging',
        'instructional' => 'Instructional',
        'independent' => 'Independent',
    ],

    // What the Phil-IRI manual itself calls the 'frustration' level. Said once beside our word on the public page and in the
    // Teacher's check record, so the adviser and a teacher who knows the manual can see which level is meant.
    'manual_word' => 'Frustration',
];
