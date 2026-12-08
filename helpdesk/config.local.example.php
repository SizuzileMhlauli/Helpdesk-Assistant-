<?php
// Copy this file to config.local.php and fill in YOUR real values.
// config.local.php is git-ignored: never commit it, and upload it to your host by hand (File Manager / FTP).

define('DB_HOST', 'sql123.infinityfree.com');
define('DB_NAME', 'if0_12345678_helpdesk');
define('DB_USER', 'if0_12345678');
define('DB_PASS', 'your-database-password');

define('APP_URL', 'https://your-site.infinityfreeapp.com');   // no slash at the end

// Email (Brevo). Use 'log' instead of 'brevo' to test without sending.
define('MAIL_TRANSPORT', 'brevo');
define('MAIL_FROM_EMAIL', 'you@yourdomain.com');   // must be a verified sender in Brevo
define('MAIL_FROM_NAME', 'Mlambo IT Help Desk');
define('BREVO_API_KEY', 'xkeysib-your-key-here');
