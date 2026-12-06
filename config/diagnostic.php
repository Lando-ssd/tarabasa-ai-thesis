<?php

/**
 * The first reading check and the reading ladder.
 *
 * The ladder runs from naming letters up to reading a full story and is the same for every child. The first reading check
 * (`check` below) places each child on it; the Parent's description no longer does (December 2026).
 *
 * Every rung is fixed, curriculum-coded material from a curated bank that the
 * team wrote and a teacher should review (the letters below, and the texts in
 * config/diagnostic_bank.php). Nothing is written by the AI generator any more,
 * so the check opens at once and every child on a rung reads the same reviewed
 * material. Each rung carries the MATATAG competency code it practises, which is
 * what the scoring service is told and what a teacher sees. The `grade` of a
 * rung is the grade of the CODE and of the content, never the child's own.
 *
 * The rungs, lowest to highest:
 *   0 letters          say the names of six letters
 *   1 words            read short, simple words (CVC)
 *   2 short sentences  read short sentences of familiar words
 *   3 sentences        read longer sentences
 *   4-6 passages       read a story of about 30, 60 and 100 words
 *
 * The rungs are grouped by what the recommender's own bands call them
 * (0-2 easy, 3-4 medium, 5-6 hard), and that is also how a landing rung turns
 * into the app's three levels (Beginning, Developing, Proficient) and into the
 * child's four-step reading path (see App\Support\ReadingLevel).
 *
 * `codes` lists the curriculum codes the rung practises, the FIRST of which is
 * the one sent to the scoring service. The wording of each is the guide's own
 * (Reading and Literacy Grade 1 guide and the English Grades 2 to 10 guide).
 * Rung 0 uses the Grade 2 code "Identify alphabet letter names" because names
 * are what speech recognition can check; the Grade 1 code RL1PWS-I-1 is about
 * the sounds letters make.
 */
return [

    'ladder' => [
        'letters' => [
            'kind' => 'letters',
            'grade' => 1, 'competency' => 'foundational_reading', 'activity_type' => 'phonics', 'tier' => 'easy',
            'codes' => [
                'EN2PWS-I-2' => 'Identify alphabet letter names.',
                'RL1PWS-I-2' => 'Identify the letters in L1.',
            ],
            'mastery' => 'Beginning', 'band' => [0, 19],
        ],
        'phonics_easy' => [
            'kind' => 'bank',
            'grade' => 1, 'competency' => 'foundational_reading', 'activity_type' => 'phonics_reading', 'tier' => 'easy',
            'codes' => [
                'RL1PWS-I-5' => 'Sound out words accurately.',
                'EN2PWS-I-3' => 'Read words accurately and automatically according to word patterns: CVC words.',
            ],
            'mastery' => 'Beginning', 'band' => [20, 39],
        ],
        'phonics_medium' => [
            'kind' => 'bank',
            'grade' => 1, 'competency' => 'reading_fluency', 'activity_type' => 'sentence_reading', 'tier' => 'medium',
            'codes' => [
                'RL1CAT-III-1' => 'Read sentences with appropriate speed, accuracy, and expression.',
                'RL1VWK-I-3' => 'Read high-frequency words accurately for meaning.',
            ],
            'mastery' => 'Beginning', 'band' => [40, 59],
        ],
        'phonics_hard' => [
            'kind' => 'bank',
            'grade' => 1, 'competency' => 'reading_fluency', 'activity_type' => 'sentence_reading', 'tier' => 'hard',
            'codes' => [
                'RL1CAT-III-1' => 'Read sentences with appropriate speed, accuracy, and expression.',
                'EN2PWS-I-1' => 'Identify Grade 2 level-appropriate sight words.',
            ],
            'mastery' => 'Developing', 'band' => [60, 71],
        ],
        'passage_easy' => [
            'kind' => 'bank',
            'grade' => 3, 'competency' => 'reading_fluency', 'activity_type' => 'passage_reading', 'tier' => 'easy',
            'codes' => [
                'EN3CAT-I-1' => 'Read grade level sentences with appropriate speed, accuracy, and expression.',
            ],
            'mastery' => 'Developing', 'band' => [72, 84],
        ],
        'passage_medium' => [
            'kind' => 'bank',
            'grade' => 3, 'competency' => 'reading_fluency', 'activity_type' => 'passage_reading', 'tier' => 'medium',
            'codes' => [
                'EN3CAT-I-1' => 'Read grade level sentences with appropriate speed, accuracy, and expression.',
                'EN3CAT-I-2' => 'Comprehend stories.',
            ],
            'mastery' => 'Proficient', 'band' => [85, 92],
        ],
        'passage_hard' => [
            'kind' => 'bank',
            'grade' => 3, 'competency' => 'reading_fluency', 'activity_type' => 'passage_reading', 'tier' => 'hard',
            'codes' => [
                'EN3CAT-I-1' => 'Read grade level sentences with appropriate speed, accuracy, and expression.',
                'EN3CAT-I-2' => 'Comprehend stories.',
            ],
            'mastery' => 'Proficient', 'band' => [93, 100],
        ],
    ],

    /*
     * The first reading check (December 2026, the panel's revision). Every child does the same check on their own account,
     * whatever the Parent wrote, and the level comes ONLY from it:
     *
     *   Part 1  ten letters. `go_on_at` percent or more goes on, otherwise the check ends: Non-reader, Letter Explorer.
     *   Part 2  ten short words. The same line; otherwise the check ends: Non-reader, Word Builder.
     *   Part 3  the stories (the bank's Grade 1, 2 and 3 stories, `stories` below), lowest first. Each is read aloud, then
     *           `questions_per_story` questions are answered (Tara reads each one; the child may look back at the story).
     *           Independent or Instructional goes on to the next story. Frustration, or the Grade 3 story, ends the check.
     *
     * Basis (see /how-it-works, the reading check):
     *  - Phil-IRI Manual 2018 (DepEd): the Oral Reading Score (words minus miscues, over words, times 100, p. 19), the miscues
     *    that count (Table 4, p. 17 to 18), the Comprehension Score (correct over questions, times 100, p. 20), the levels of
     *    Table 7 (p. 21, adapted from Johnson, Kress and Pikulski, 1987) and the profile of Table 8 (p. 21 to 22: the lower
     *    of the two levels wins). It starts below the child's grade and goes up a passage at a time (p. 10 to 11, p. 15).
     *    Phil-IRI asks 5 to 8 questions per passage (p. 2) and has literal, inferential and critical questions (p. 24).
     *  - CRLA (DepEd, Grades 1 to 3): a first task of 10 items, where 7 to 10 correct goes to the harder task. Read in a
     *    2022 division orientation deck found by search, NOT in the official guide. Using the same line for the words is OUR
     *    choice.
     *  - Ours: letters and words come before the stories (Phil-IRI has no letters part; it gives a non-reader a listening test
     *    and no number, p. 6), words the speech checker did not hear clearly are left out (NotSure), a score between two
     *    bands takes the lower one, and where practice starts.
     *
     * Phil-IRI is made for Grades 3 to 6 (Filipino) and 4 to 6 (English), p. 3. These stories and questions are the team's own
     * and were never tried with children: a Grade 1 to 3 teacher must check them before the thesis relies on them.
     */
    'check' => [
        'letters' => [
            // Ten letters, avoiding the ones the speech model confuses (Y, Z, X, Q, U, and F directly before H). Not yet read back
            // through the scoring service by a synthesized voice, unlike the six letter sets below.
            ['label' => 'A', 'letters' => ['S', 'A', 'T', 'P', 'I', 'N', 'M', 'D', 'O', 'G']],
            ['label' => 'B', 'letters' => ['C', 'K', 'E', 'H', 'R', 'M', 'B', 'F', 'L', 'A']],
            ['label' => 'C', 'letters' => ['N', 'O', 'L', 'D', 'I', 'G', 'T', 'E', 'R', 'B']],
        ],
        'words' => [
            // Ten short vowel CVC words (RL1PWS-I-5 Sound out words accurately; EN2PWS-I-3 CVC words). The first six of each set
            // are the bank's own Short Words lists, which were read back through the scoring service.
            ['label' => 'A', 'words' => ['dog', 'pig', 'bus', 'bed', 'top', 'bag', 'sun', 'hat', 'cup', 'ten']],
            ['label' => 'B', 'words' => ['fox', 'box', 'big', 'run', 'mud', 'map', 'red', 'pen', 'hot', 'net']],
            ['label' => 'C', 'words' => ['cat', 'map', 'six', 'leg', 'fan', 'log', 'hen', 'pot', 'rug', 'dig']],
        ],
        // Percent of the letters (or words) that goes on to the next part: 7 of 10 (CRLA's line for its first task).
        'go_on_at' => 70,
        // The stories, lowest first: the bank rung each grade's story comes from (config/diagnostic_bank.php).
        'stories' => [1 => 'passage_easy', 2 => 'passage_medium', 3 => 'passage_hard'],
        'questions_per_story' => 5,
        // Phil-IRI Table 7 (p. 21). A score at or above a number is that level; below the instructional number is Frustration.
        'word_reading' => ['independent' => 97, 'instructional' => 90],
        'comprehension' => ['independent' => 80, 'instructional' => 59],
    ],

    'letters' => [
        // Used by Word Train's letters rows and by checks made before December 2026. Six letters per item, in the usual phonics teaching order (s a t p i n
        // first). Three sets, so a child who swings back to this rung, or a second
        // child on the same device, is not asked the same letters. Letters the
        // speech model reliably confuses are left out on purpose: Y (heard as
        // "why"), Z ("c"), X, Q, U ("you"), and F directly before H (run together).
        // Each set was read back by two synthesized voices through the real scoring
        // service (see docs/HISTORY.md).
        'sets' => [
            ['label' => 'A', 'letters' => ['S', 'A', 'T', 'P', 'I', 'N']],
            ['label' => 'B', 'letters' => ['M', 'D', 'O', 'G', 'C', 'B']],
            ['label' => 'C', 'letters' => ['H', 'R', 'E', 'F', 'L', 'K']],
        ],
    ],

    // What a check that was already running when the ladder replaced the old
    // three tiers (easy/medium/hard) still needs to finish.
    'legacy_tiers' => [
        'easy' => ['mastery' => 'Beginning', 'band' => [0, 59]],
        'medium' => ['mastery' => 'Developing', 'band' => [60, 84]],
        'hard' => ['mastery' => 'Proficient', 'band' => [85, 100]],
    ],
];
