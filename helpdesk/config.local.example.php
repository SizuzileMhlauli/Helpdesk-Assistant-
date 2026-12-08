<?php
// Copy this file to config.local.php and fill in YOUR real values.
// config.local.php is git-ignored: never commit it, and upload it to your host by hand (File Manager / FTP).

define('DB_HOST', 'sql123.infinityfree.com');
define('DB_NAME', 'if0_12345678_helpdesk');
define('DB_USER', 'if0_12345678');
define('DB_PASS', 'your-database-password');

define('APP_URL', 'https://your-site.infinityfreeapp.com');   // no slash at the end

// Email: 'brevo' (HTTPS API), 'smtp' (e.g. Gmail), or 'log' (don't send, just write storage/mail.log)
define('MAIL_TRANSPORT', 'smtp');
define('MAIL_FROM_EMAIL', 'you@gmail.com');
define('MAIL_FROM_NAME', 'Mlambo IT Help Desk');

// If MAIL_TRANSPORT is 'smtp' (Gmail example; needs an app password):
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_SECURE', 'tls');
define('SMTP_USER', 'you@gmail.com');
define('SMTP_PASS', 'your-16-letter-app-password');

// If MAIL_TRANSPORT is 'brevo':
// define('BREVO_API_KEY', 'xkeysib-...');
