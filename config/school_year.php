<?php

/*
 * School year dates (approved by the owner on 2026-12-07).
 *
 * There is no fixed June rule and no Admin calendar. A teacher types the first and last day of their school year when
 * they open a class (the dates DepEd announced for that year), and the app works out the rest from today's date
 * (Asia/Manila). Every number below is the team's own choice, not a DepEd rule, and /how-it-works shows them.
 *
 * Basis for the shape: DepEd sets each year's opening and closing by order (DepEd Order 12, s. 2025 for SY 2025-2026;
 * DepEd Order 9, s. 2026 for SY 2026-2027) and the dates differ from year to year, so one date written into the app
 * cannot be right every year. Found by search only; the order texts were not read in full.
 */

return [

    // The last days of the year in which a teacher may release learners to the next grade.
    'move_up_days' => 30,

    // How long after the last day the year stays open for moving up, changing the dates and reading. After that it is read-only.
    'grace_days' => 60,

    // A year shorter or longer than this (in days) is accepted with a warning, because the typed dates may be a slip.
    'usual_days' => [240, 330],

    // Classes made before the dates existed have no typed dates. Until the teacher types them, the year is taken as
    // 1 June to 31 May and shown as "estimated" (month, day).
    'estimated_start' => [6, 1],
    'estimated_end' => [5, 31],

    // What a teacher may still do in a school year, by its state. A year is upcoming, running, moveup (the last `move_up_days`),
    // ended (`grace_days` after the last day) or locked (read-only). These rows are the approved table of 2026-12-07.
    'actions' => [
        'manage' => ['upcoming', 'running', 'moveup'],            // open a class, add, move or remove learners, change a class
        'assign' => ['running', 'moveup'],                          // give or write activities for a class
        'release' => ['moveup', 'ended'],                           // release learners to the next grade
        'receive' => ['upcoming', 'running', 'moveup'],             // receive learners who moved up
        'edit_dates' => ['upcoming', 'running', 'moveup', 'ended'], // change the first and last day
        'archive' => ['upcoming', 'running', 'moveup', 'ended'],    // archive a class (restoring one is allowed in any state)
        'read' => ['upcoming', 'running', 'moveup', 'ended', 'locked'],
    ],

    // The words a teacher sees for each state.
    'state_names' => [
        'upcoming' => 'Upcoming',
        'running' => 'Current',
        'moveup' => 'Move-up open',
        'ended' => 'Ended',
        'locked' => 'Read-only',
    ],
];
