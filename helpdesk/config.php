<?php
// InfinityFree MySQL & app settings
const DB_HOST = 'sql310.infinityfree.com';
const DB_NAME = 'if0_43613249_helpdeskDB';
const DB_USER = 'if0_43613249';
const DB_PASS = '3PSHgpuan6c';

// Status notification settings (external HTTPS REST API for InfinityFree)
const MAIL_ENABLED    = true;
const MAIL_API_URL    = 'https://api.example-mail-provider.com/v1/send';
const MAIL_API_KEY    = 'YOUR_MAIL_API_KEY';
const MAIL_FROM_EMAIL = 'no-reply@your-domain.example';
const MAIL_FROM_NAME  = 'Help Desk';
const APP_BASE_URL    = 'https://your-site.infinityfreeapp.com';

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
             PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    }
    return $pdo;
}