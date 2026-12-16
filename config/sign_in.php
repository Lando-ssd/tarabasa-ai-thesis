<?php

/**
 * Limits on wrong tries that are counted for the ACCOUNT, whatever address a request says it comes from.
 *
 * Why a second limit: the hosting proxy has no fixed address, so bootstrap/app.php trusts every proxy, and then the
 * visitor's address is whatever the visitor wrote in the X-Forwarded-For header. A limit counted per address alone
 * (five wrong tries, which still applies) can be walked around by changing that header on every try.
 *
 * The numbers are the team's own choice. `tries` wrong tries lock the account for `seconds`.
 */
return [
    // A child: Learner Code and 4 digit PIN. A new PIN from the guardian clears the count.
    'child' => ['tries' => 10, 'seconds' => 900],
    // Teacher, Parent and Admin: email and password.
    'adult' => ['tries' => 20, 'seconds' => 600],
    // "Forgot password" emails to one email address.
    'reset_email' => ['tries' => 5, 'seconds' => 600],
];
