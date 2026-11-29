<?php
/**
 * ICNHAEM-2027 Configuration
 * Fill in your Hostinger MySQL credentials & Admin password before deploying.
 * This file is blocked from direct web access by .htaccess.
 */
// Load live Hostinger credentials if present (never stored on GitHub)
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

// --- Database (Update with your Hostinger MySQL details) ------------------
define('DB_HOST', 'localhost');
define('DB_NAME', 'u123456789_icnhaem');     // Replace with your Hostinger DB name
define('DB_USER', 'u123456789_admin');       // Replace with your Hostinger DB username
define('DB_PASS', 'change-this-password');   // Replace with your Hostinger DB password
define('DB_CHARSET', 'utf8mb4');

// --- Admin Panel Login (Change these before going live!) ------------------
define('ADMIN_USER', 'admin');
define('ADMIN_PASS', 'ICNHAEM@2027#Admin');  // Change to a strong private password

// --- Mail -----------------------------------------------------------------
define('SITE_EMAIL', 'info@icnhaem2027.com');
define('NOTIFY_EMAILS', [
    'info@icnhaem2027.com',
    'abstracts@icnhaem2027.com',
    'registration@icnhaem2027.com',
]);

// --- Upload directories ---------------------------------------------------
define('ABSTRACT_UPLOAD_DIR', dirname(__DIR__) . '/uploads/abstract/');
define('UPLOAD_DIR', dirname(__DIR__) . '/uploads/registration/');

// --- Conference details ---------------------------------------------------
define('CONF_NAME', 'ICNHAEM-2027');
define('CONF_FULL_NAME', 'International Conference on Nanomaterials, Hydrogen and Advanced Energy Materials and Devices');
define('CONF_DATES', '18–20 March 2027');
define('CONF_VENUE', 'Banaras Hindu University, Varanasi, India');

function getDB(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    return $pdo;
}
