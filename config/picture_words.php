<?php

/**
 * The built-in picture words (App\Support\WordPictures, App\Support\ActivityPictures). The drawings are Mulberry Symbols in
 * public/images/sound-hunt (credit and the source file of each word: public/images/sound-hunt/CREDITS.txt).
 *
 * How a word got a picture (chosen by Claude on 2026-12-15, every drawing looked at, no teacher has checked them yet):
 *  - a child can name the thing from the drawing alone;
 *  - the drawing shows what the word usually means in a story;
 *  - nothing unsuitable for a Grade 1 to 3 child.
 * A Grade 1 and a Grade 2 teacher should look at them before anyone relies on them. The Philippines has no symbol set of its own, so
 * a few words a Filipino child knows well have no drawing at all (nose, hand, hair, book, boy, girl, monkey, goat, farm, market,
 * beach, sea, river, home). Pig is shown by the small pink piglet and chicken by the live hen.
 */
return [
    /*
     * Words that say little about a story: a colour, a number, or a person doing an action. The one picture a story gets is a thing
     * from the text whenever there is one; one of these words is picked only when no other word of the text has a picture.
     * (Colours and numbers are shown as a colour patch and a digit; an action word is a figure doing it.)
     */
    'weak' => [
        'colours' => ['red', 'black', 'blue', 'brown', 'green', 'pink', 'purple', 'white', 'yellow', 'color', 'colour'],
        'numbers' => [
            'zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen',
            'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty',
            'ninety', 'hundred', 'thousand',
        ],
        'actions' => [
            'blow', 'catch', 'clap', 'climb', 'count', 'crawl', 'dance', 'dig', 'dive', 'draw', 'drive', 'drink', 'eat', 'hop', 'hug', 'jump',
            'kick', 'pour', 'pull', 'push', 'read', 'run', 'shout', 'sing', 'sit', 'skate', 'sleep', 'smile', 'stand', 'stir', 'swim', 'talk',
            'walk', 'wait', 'write', 'yawn', 'whisper', 'hike', 'jog',
        ],
    ],

    /*
     * Words with NO picture on purpose. A test (PictureWordsTest) fails if a file with one of these names is added, so a later
     * "more pictures" round cannot bring them back by accident.
     *  - Two meanings, where the drawing would show the less common one next to the word a child reads: fly (an insect, not "can
     *    fly"), watch (a clock on the wrist, not "watch TV"), saw (a tool, not "I saw"), ring, back, light, letter (an envelope, not
     *    an alphabet letter), sink, iron, pupil (the eye, not a student), palm, sweet (a candy, not "sweet red apples"), bank, park,
     *    play, left, right, rock, bark, cook (the cook, not "she cooks rice").
     *  - First names: a story that names a child Rose or Robin must not get a flower or a bird.
     * Bat is kept because Sound Hunt uses it. Can is a tin can and is blocked outside Sound Hunt (WordPictures::WRONG_SENSE).
     */
    'left_out' => [
        'fly', 'watch', 'saw', 'ring', 'back', 'light', 'letter', 'sink', 'iron', 'pupil', 'palm', 'sweet', 'bank', 'park', 'play', 'left',
        'right', 'rock', 'bark', 'cook', 'rose', 'robin', 'lily', 'daisy', 'pearl', 'ruby', 'violet', 'joy', 'hope',
    ],
];
