<?php
// Your real passwords/keys go in config.local.php (same folder). That file is NOT committed to git.
// Anything defined there wins; the values below are only defaults. See config.local.example.php.
if (is_file(__DIR__ . '/config.local.php')) require __DIR__ . '/config.local.php';

// Update these to match your local MySQL (XAMPP defaults shown)
defined('DB_HOST') || define('DB_HOST', 'localhost');
defined('DB_NAME') || define('DB_NAME', 'helpdesk');
defined('DB_USER') || define('DB_USER', 'root');
defined('DB_PASS') || define('DB_PASS', '');

// Used for every date/time in the app AND for the MySQL session, so SLA deadlines line up.
defined('APP_TIMEZONE') || define('APP_TIMEZONE', 'Africa/Johannesburg');
date_default_timezone_set(APP_TIMEZONE);

// Public address of this app. Used to build the links inside notification emails.
defined('APP_URL') || define('APP_URL', 'http://localhost/helpdesk');

// ---------------------------------------------------------------- Email
// MAIL_TRANSPORT:
//   'log'  - don't send anything, append each email to storage/mail.log (safe default for testing)
//   'smtp' - send through the SMTP server below (Gmail, Outlook, your host, Mailtrap, ...)
//   'mail' - PHP's mail() (needs sendmail configured in php.ini; rarely set up on XAMPP)
//   'brevo' - sends over HTTPS through Brevo's email API (free plan ~300/day). Use this on free hosts
//             that block SMTP. Needs BREVO_API_KEY, and MAIL_FROM_EMAIL must be a sender you verified in Brevo.
defined('MAIL_TRANSPORT') || define('MAIL_TRANSPORT', 'log');
defined('MAIL_FROM_EMAIL') || define('MAIL_FROM_EMAIL', 'helpdesk@example.com');
defined('MAIL_FROM_NAME') || define('MAIL_FROM_NAME', 'Help Desk');
defined('BREVO_API_KEY') || define('BREVO_API_KEY', '');       // Brevo: SMTP & API -> API Keys -> Generate (starts with xkeysib-)
defined('BREVO_API_URL') || define('BREVO_API_URL', 'https://api.brevo.com/v3/smtp/email');
defined('SMTP_HOST') || define('SMTP_HOST', 'smtp.example.com');
defined('SMTP_PORT') || define('SMTP_PORT', 587);
defined('SMTP_SECURE') || define('SMTP_SECURE', 'tls');      // 'tls' = STARTTLS (port 587), 'ssl' = implicit TLS (port 465), '' = none
defined('SMTP_USER') || define('SMTP_USER', '');
defined('SMTP_PASS') || define('SMTP_PASS', '');         // Gmail needs an "app password" here, not your normal password

// ---------------------------------------------------------------- SLA
// Hours (calendar hours, not business hours) counted from when the ticket was created.
//   response = time allowed until the first public reply from staff
//   resolve  = time allowed until the ticket is resolved (this is the ticket's due date)
// If you change these numbers, also change them in migrate_v2.sql's backfill if you use it.
const SLA_HOURS = [
    'urgent' => ['response' => 1,  'resolve' => 8],
    'high'   => ['response' => 4,  'resolve' => 24],
    'medium' => ['response' => 8,  'resolve' => 72],
    'low'    => ['response' => 24, 'resolve' => 120],
];

// ---------------------------------------------------------------- Attachments
// Files are stored in storage/uploads and only served through download.php after a permission check.
// If you are NOT on Apache, move STORAGE_DIR outside the web root (storage/.htaccess only works on Apache).
const STORAGE_DIR       = __DIR__ . '/storage';
const UPLOAD_MAX_BYTES  = 5 * 1024 * 1024;   // per file; also keep php.ini upload_max_filesize/post_max_size >= this
const UPLOAD_MAX_FILES  = 5;                 // per submission
const UPLOAD_ALLOWED    = [                  // extension => MIME type served back
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
    'pdf' => 'application/pdf', 'txt' => 'text/plain', 'log' => 'text/plain', 'csv' => 'text/csv',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'zip' => 'application/zip',
];

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
             PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
             // Keep MySQL's clock (NOW(), TIMESTAMP columns) in the same zone as PHP.
             PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '" . date('P') . "'"]
        );
    }
    return $pdo;
}
