<?php

/**
 * Practice material: the words and sentences the Practice Games use, now kept in the database (tables practice_items and
 * practice_topics) so a Teacher can add their own for their class and the Admin can edit the starter set for everyone.
 * Before December 2026 they were typed into a program file and a settings file, which only a developer could change (the
 * panel's comment: practice material should not be hard coded).
 *
 * This file holds the RULES an item must follow and the numbers around them, so the website, the phone API and the public
 * page "How TaraBasa decides" read the same place. Every number is the team's own choice; none comes from a study.
 *
 * The rules come from what the speech checker can do (see the notes at the top of the original sentence list): it has to turn
 * a spoken word back into these exact letters, so a word with a number or a sign in it, or one that is very short, is where it
 * most often goes wrong.
 */
return [

    // A word is 3 to 10 letters (an apostrophe is not counted). Longer text belongs in a story activity.
    'min_letters' => 3,
    'max_letters' => 10,

    // The level of a word follows its length: this many letters or fewer is level 1 (3 letters) and level 2 (4 letters);
    // longer is level 3. These match the lengths the games have always used for the three levels.
    'word_level_letters' => [1 => 3, 2 => 4],

    // A sentence is 3 to 12 words. The level follows the word count: up to the first number is level 1 (3 or 4 words),
    // up to the second is level 2 (5 to 7 words), longer is level 3 (8 to 12 words).
    'min_sentence_words' => 3,
    'max_sentence_words' => 12,
    'sentence_level_words' => [1 => 4, 2 => 7],

    // How many items of their own one Teacher can keep (so a free database is not filled by one account).
    'teacher_limits' => ['word' => 200, 'sentence' => 100],

    // A level always keeps at least this many starter items a game can draw from, so no game runs out of words. The Admin
    // cannot remove one below it, and a Teacher cannot hide one below it for their class. Word Train needs 15 words for three
    // five-car trains at level 3.
    'min_starter' => ['word' => 15, 'sentence' => 6],

    // The longest a topic name or an expert's name or role may be.
    'topic_name_max' => 40,
    'expert_name_max' => 80,

    // Roles the Admin can pick for the expert a topic was chosen with.
    'expert_roles' => ['Reading teacher', 'Grade 1 teacher', 'Grade 2 teacher', 'Grade 3 teacher', 'Reading specialist', 'Other'],
];
