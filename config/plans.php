<?php

/*
 * Teacher plans (the panel's revision, December 2026: revenue comes from teachers, by subscription).
 *
 * A teacher pays for one plan at a time, for `days` days, with no automatic charge. Generations refill every `refill_day` at
 * midnight, Philippine time, and do not carry over. A seat is one learner in the teacher's classes of the current school
 * year. One generation is one press of Generate (up to 5 activities for each level); one that fails is not counted.
 *
 * The prices are SAMPLES: no teacher has been asked. Seats are 35 for each class because the figures found for Grades 1
 * to 3 are about 30 learners a class with 35 at most (found by web search; the DepEd order was not confirmed).
 *
 * `required` switches the whole rule on. The test suite turns it off (phpunit.xml) so the older tests keep testing what
 * they were written for; tests/Feature/TeacherPlanTest.php turns it on.
 */
return [

    'required' => (bool) env('PLANS_REQUIRED', true),

    'days' => 30,

    'refill_day' => 'Monday',

    // key => [name, price in pesos a month, classes, learner seats, generations a week]
    'plans' => [
        'starter' => ['name' => 'Starter', 'price' => 149, 'classes' => 1, 'seats' => 35, 'generations' => 5],
        'plus' => ['name' => 'Plus', 'price' => 299, 'classes' => 3, 'seats' => 105, 'generations' => 10],
        'pro' => ['name' => 'Pro', 'price' => 499, 'classes' => 6, 'seats' => 210, 'generations' => 20],
    ],

    // How a teacher may pay. Only the demo checkout exists (pretend money, nothing is sent anywhere).
    'methods' => ['GCash', 'Maya', 'Card'],

    // The license photos are kept this many days after the Admin's decision, then deleted (the number, the expiry date
    // and the decision stay).
    'license_photo_days' => 30,
];
