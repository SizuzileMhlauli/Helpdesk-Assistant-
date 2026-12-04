<?php
// Update these to match your local MySQL (XAMPP defaults shown)
const DB_HOST = 'localhost';
const DB_NAME = 'helpdesk';
const DB_USER = 'root';
const DB_PASS = '';

// Status notification settings
const MAIL_ENABLED    = true;
const MAIL_FROM_EMAIL = 'no-reply@helpdesk.local';
const MAIL_FROM_NAME  = 'Help Desk';
const APP_BASE_URL    = 'http://localhost/helpdesk';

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