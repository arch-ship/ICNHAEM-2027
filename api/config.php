<?php
/**
 * ICNHAEM-2027 Configuration
 * Put real credentials in api/config.local.php on Hostinger (never push config.local.php to GitHub).
 */

if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

// --- Database (Placeholders; override in config.local.php) ----------------
if (!defined('DB_HOST'))    define('DB_HOST', 'localhost');
if (!defined('DB_NAME'))    define('DB_NAME', 'YOUR_DB_NAME');
if (!defined('DB_USER'))    define('DB_USER', 'YOUR_DB_USER');
if (!defined('DB_PASS'))    define('DB_PASS', 'YOUR_DB_PASS');
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');

// --- Admin Panel Login (Override in config.local.php) ---------------------
if (!defined('ADMIN_USER')) define('ADMIN_USER', 'admin');
if (!defined('ADMIN_PASS')) define('ADMIN_PASS', 'CHANGE_ME');

// --- Hostinger SMTP Mail Settings (Override SMTP_PASS in config.local.php) -
if (!defined('SMTP_HOST'))      define('SMTP_HOST', 'smtp.hostinger.com');
if (!defined('SMTP_PORT'))      define('SMTP_PORT', 465);
if (!defined('SMTP_USER'))      define('SMTP_USER', 'info@icnhaem2027.com');
if (!defined('SMTP_PASS'))      define('SMTP_PASS', ''); // Set your Hostinger mailbox password in config.local.php
if (!defined('SMTP_FROM_NAME')) define('SMTP_FROM_NAME', 'ICNHAEM-2027 BHU');

// --- Google OAuth Client ID (Override in config.local.php) ----------------
if (!defined('GOOGLE_CLIENT_ID')) define('GOOGLE_CLIENT_ID', '');

// --- Mail Recipients ------------------------------------------------------
if (!defined('SITE_EMAIL')) define('SITE_EMAIL', 'info@icnhaem2027.com');
if (!defined('NOTIFY_EMAILS')) {
    define('NOTIFY_EMAILS', [
        'info@icnhaem2027.com',
        'abstracts@icnhaem2027.com',
        'registration@icnhaem2027.com',
    ]);
}

// --- Upload directories ---------------------------------------------------
if (!defined('ABSTRACT_UPLOAD_DIR')) define('ABSTRACT_UPLOAD_DIR', dirname(__DIR__) . '/uploads/abstract/');
if (!defined('UPLOAD_DIR'))          define('UPLOAD_DIR', dirname(__DIR__) . '/uploads/registration/');

// --- Conference details ---------------------------------------------------
if (!defined('CONF_NAME'))      define('CONF_NAME', 'ICNHAEM-2027');
if (!defined('CONF_FULL_NAME')) define('CONF_FULL_NAME', 'International Conference on Nanomaterials, Hydrogen and Advanced Energy Materials and Devices');
if (!defined('CONF_DATES'))     define('CONF_DATES', '18–20 March 2027');
if (!defined('CONF_VENUE'))     define('CONF_VENUE', 'Department of Physics, Banaras Hindu University, Varanasi, India');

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
