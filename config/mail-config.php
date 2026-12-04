<?php
/**
 * AngResham — Outgoing email (Gmail SMTP)
 *
 * Used for: email verification links, password-reset links, email-change links,
 * order confirmations, and "new order / new enquiry" alerts to the store.
 *
 * HOW TO SET UP GMAIL:
 *   1. Use (or create) the Gmail account the store will send from.
 *   2. Turn on 2-Step Verification:  Google Account → Security → 2-Step Verification.
 *   3. Create an App Password:       Google Account → Security → App passwords
 *      (name it "AngResham"). Google shows a 16-character password — paste it below
 *      WITHOUT spaces. Your normal Gmail password will NOT work here.
 *   4. Put the same Gmail address in 'username' and 'from_email'.
 *
 * Keep this file private — the app password can send mail as you.
 * While 'username' / 'password' are empty, emails are written to logs/mail.log instead of being sent.
 */

return (static function () {
$config = [
    'host'       => 'smtp.gmail.com',
    'port'       => 465,            // 465 = SSL (recommended). Use 587 with 'encryption' => 'tls' if 465 is blocked.
    'encryption' => 'ssl',          // 'ssl' or 'tls'
    'username'   => '',             // e.g. 'angresham.store@gmail.com'
    'password'   => '',             // 16-character Google App Password, no spaces
    'from_email' => '',             // usually the same as 'username'
    'from_name'  => 'AngResham',
    'timeout'    => 10,             // seconds
];

// Real values go in config/mail-config.local.php — it is never committed to git (see .gitignore).
// It returns only the keys you change, e.g.  <?php return ['key' => 'value'];
$local = __DIR__ . '/mail-config.local.php';
return is_file($local) ? array_replace($config, (array) require $local) : $config;
})();
