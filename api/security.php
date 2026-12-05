<?php
/**
 * ICNHAEM-2027 Central Security Module
 * - Hardened Sessions (__Host- prefix on HTTPS, HttpOnly, SameSite, Idle Timeout, UA Binding)
 * - MySQL-Backed Rate Limiting (IP + Email / Scope) — cannot be bypassed by discarding cookies
 * - Server-Rendered Distorted Image Captcha Engine (3-minute expiry, unique per form)
 */

const CAPTCHA_TTL_SECONDS = 180; // Captcha expires strictly after 3 minutes

function isHttpsRequest(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return ((int)($_SERVER['SERVER_PORT'] ?? 80)) === 443;
}

function sendSecurityHeaders(bool $json = true): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-LiteSpeed-Cache-Control: no-cache');
    if (isHttpsRequest()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    if ($json) {
        header('Content-Type: application/json; charset=UTF-8');
    }
}

/**
 * Starts a hardened PHP session with idle timeout and User-Agent binding.
 */
function startSecureSession(string $sameSite = 'Lax', int $idleTimeoutSec = 3600): string
{
    $isHttps = isHttpsRequest();
    if (session_status() === PHP_SESSION_NONE) {
        // __Host- prefix enforces Secure + Path=/ + no Domain attribute on HTTPS
        session_name($isHttps ? '__Host-ICNHAEMSESS' : 'ICNHAEMSESS');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => $sameSite,
            'secure'   => $isHttps,
        ]);
        session_start();
    }

    $now    = time();
    $uaHash = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'));

    // Enforce idle session timeout & User-Agent match for authenticated sessions
    $hasAuth = !empty($_SESSION['user_id']) || !empty($_SESSION['is_admin']);
    if ($hasAuth) {
        $last = (int)($_SESSION['last_activity'] ?? 0);
        $savedUa = (string)($_SESSION['ua_hash'] ?? '');
        if (($last > 0 && ($now - $last) > $idleTimeoutSec) || ($savedUa !== '' && !hash_equals($savedUa, $uaHash))) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
    }

    $_SESSION['last_activity'] = $now;
    $_SESSION['ua_hash']       = $uaHash;

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Returns the real client IP without trusting spoofable X-Forwarded-For headers.
 */
function getClientIp(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

/**
 * Ensures the rate_limits table exists in MySQL.
 */
function ensureRateLimitsTable(PDO $pdo): void
{
    static $ready = false;
    if ($ready) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS rate_limits (
        rl_key VARCHAR(191) NOT NULL PRIMARY KEY,
        attempts INT NOT NULL DEFAULT 0,
        window_start INT NOT NULL,
        blocked_until INT NOT NULL DEFAULT 0
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $ready = true;
}

function makeRateLimitKey(string $scope, string $identifier): string
{
    return $scope . ':' . hash('sha256', strtolower(trim($identifier)));
}

/**
 * Checks if a key is currently blocked (without incrementing).
 * Returns [bool $blocked, int $retryAfterSec].
 */
function rateLimitIsBlocked(PDO $pdo, string $scope, string $identifier): array
{
    try {
        ensureRateLimitsTable($pdo);
        $key  = makeRateLimitKey($scope, $identifier);
        $now  = time();
        $stmt = $pdo->prepare("SELECT blocked_until FROM rate_limits WHERE rl_key = :k LIMIT 1");
        $stmt->execute([':k' => $key]);
        $row = $stmt->fetch();
        if ($row && (int)$row['blocked_until'] > $now) {
            return [true, (int)$row['blocked_until'] - $now];
        }
    } catch (Throwable $ex) {
        error_log('ICNHAEM rateLimitIsBlocked error: ' . $ex->getMessage());
    }
    return [false, 0];
}

/**
 * Records a hit/attempt for rate limiting. If attempts exceed $maxHits within $windowSec,
 * blocks the key for $blockSec seconds.
 * Returns [bool $allowed, int $retryAfterSec].
 */
function rateLimitHit(PDO $pdo, string $scope, string $identifier, int $maxHits, int $windowSec, int $blockSec): array
{
    try {
        ensureRateLimitsTable($pdo);
        $key = makeRateLimitKey($scope, $identifier);
        $now = time();

        // Occasional cleanup (1% chance) to keep table compact
        if (random_int(1, 100) === 1) {
            $pdo->prepare("DELETE FROM rate_limits WHERE window_start < :old AND blocked_until < :now")
                ->execute([':old' => $now - 86400, ':now' => $now]);
        }

        $stmt = $pdo->prepare("SELECT attempts, window_start, blocked_until FROM rate_limits WHERE rl_key = :k LIMIT 1");
        $stmt->execute([':k' => $key]);
        $row = $stmt->fetch();

        if ($row && (int)$row['blocked_until'] > $now) {
            return [false, (int)$row['blocked_until'] - $now];
        }

        if (!$row || ($now - (int)$row['window_start']) >= $windowSec) {
            $attempts     = 1;
            $windowStart  = $now;
            $blockedUntil = ($attempts > $maxHits) ? ($now + $blockSec) : 0;
            $up = $pdo->prepare("INSERT INTO rate_limits (rl_key, attempts, window_start, blocked_until)
                                 VALUES (:k, :a, :w, :b)
                                 ON DUPLICATE KEY UPDATE attempts = VALUES(attempts), window_start = VALUES(window_start), blocked_until = VALUES(blocked_until)");
            $up->execute([':k' => $key, ':a' => $attempts, ':w' => $windowStart, ':b' => $blockedUntil]);
            return [$blockedUntil === 0, $blockedUntil > 0 ? $blockSec : 0];
        }

        $attempts     = (int)$row['attempts'] + 1;
        $blockedUntil = ($attempts > $maxHits) ? ($now + $blockSec) : 0;
        $up = $pdo->prepare("UPDATE rate_limits SET attempts = :a, blocked_until = :b WHERE rl_key = :k");
        $up->execute([':a' => $attempts, ':b' => $blockedUntil, ':k' => $key]);

        if ($blockedUntil > $now) {
            return [false, $blockedUntil - $now];
        }
    } catch (Throwable $ex) {
        error_log('ICNHAEM rateLimitHit error: ' . $ex->getMessage());
    }
    return [true, 0];
}

/**
 * Clears rate limit state for a key (e.g., after successful login).
 */
function rateLimitClear(PDO $pdo, string $scope, string $identifier): void
{
    try {
        ensureRateLimitsTable($pdo);
        $key = makeRateLimitKey($scope, $identifier);
        $pdo->prepare("DELETE FROM rate_limits WHERE rl_key = :k")->execute([':k' => $key]);
    } catch (Throwable $ex) {
        // Non-fatal
    }
}

function formatRetryWait(int $seconds): string
{
    if ($seconds <= 60) {
        return max(1, $seconds) . ' seconds';
    }
    $mins = (int)ceil($seconds / 60);
    return $mins . ' minute' . ($mins === 1 ? '' : 's');
}

/**
 * Generates a 5-character alphanumeric captcha for a given form ('login', 'register', 'admin'),
 * guaranteed different from every other active form captcha, expiring in 3 minutes.
 */
function generateImageCaptchaCode(string $form): string
{
    $allowedForms = ['login', 'register', 'admin'];
    if (!in_array($form, $allowedForms, true)) {
        $form = 'login';
    }

    $otherCodes = [];
    foreach ($allowedForms as $f) {
        if ($f !== $form && !empty($_SESSION['img_captcha'][$f]['code'])) {
            $otherCodes[] = strtoupper((string)$_SESSION['img_captcha'][$f]['code']);
        }
    }

    // Exclude ambiguous characters (0, O, 1, I, l)
    $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $maxIdx   = strlen($alphabet) - 1;
    $code     = '';

    for ($try = 0; $try < 15; $try++) {
        $candidate = '';
        for ($i = 0; $i < 5; $i++) {
            $candidate .= $alphabet[random_int(0, $maxIdx)];
        }
        if (!in_array($candidate, $otherCodes, true)) {
            $code = $candidate;
            break;
        }
    }
    if ($code === '') {
        $code = 'A7K9P';
    }

    $_SESSION['img_captcha'][$form] = [
        'code'    => $code,
        'expires' => time() + CAPTCHA_TTL_SECONDS,
    ];
    return $code;
}

/**
 * Verifies a submitted captcha code for the given form.
 * Invalidates the captcha immediately after verification to prevent replay.
 * Returns [bool $ok, string $errorMsg].
 */
function verifyImageCaptcha(string $form, string $submitted): array
{
    $saved = $_SESSION['img_captcha'][$form] ?? null;
    // Always consume the captcha on attempt so it cannot be replayed
    unset($_SESSION['img_captcha'][$form]);

    if (!$saved || empty($saved['code']) || empty($saved['expires'])) {
        return [false, 'Captcha missing or already used. Please refresh the captcha and try again.'];
    }
    if (time() > (int)$saved['expires']) {
        return [false, 'Captcha expired (valid for 3 minutes). Please enter the new captcha.'];
    }
    $clean = strtoupper(preg_replace('/\s+/', '', trim($submitted)));
    if ($clean === '' || !hash_equals(strtoupper((string)$saved['code']), $clean)) {
        return [false, 'Incorrect captcha code. Please try again.'];
    }
    return [true, ''];
}

/**
 * Verifies Admin password supporting both bcrypt ADMIN_PASS_HASH (preferred) and plaintext ADMIN_PASS.
 */
function verifyAdminPassword(string $input): bool
{
    if (defined('ADMIN_PASS_HASH') && ADMIN_PASS_HASH !== '') {
        return password_verify($input, ADMIN_PASS_HASH);
    }
    return defined('ADMIN_PASS') && ADMIN_PASS !== '' && ADMIN_PASS !== 'CHANGE_ME' && hash_equals(ADMIN_PASS, $input);
}

/* ==========================================================================
   14-Day Inactivity Rolling Sessions (user_sessions) & Device Notification Tokens
   ========================================================================== */
const REMEMBER_COOKIE_NAME = 'icnhaem_remember';
const DEVICE_COOKIE_NAME   = 'icnhaem_device';
const REMEMBER_TTL_SECONDS = 1209600; // 14 days
const DEVICE_TTL_SECONDS   = 7776000; // 90 days

function ensureUserSessionsTable(PDO $pdo): void
{
    static $ready = false;
    if ($ready) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_sessions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        token_hash CHAR(64) NOT NULL UNIQUE,
        user_id INT NOT NULL,
        ua_hash CHAR(64) NOT NULL,
        last_active_at DATETIME NOT NULL,
        expires_at DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_usess_user (user_id),
        INDEX idx_usess_exp (expires_at)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $ready = true;
}

function ensureDeviceTokensTable(PDO $pdo): void
{
    static $ready = false;
    if ($ready) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS device_tokens (
        id INT AUTO_INCREMENT PRIMARY KEY,
        token_hash CHAR(64) NOT NULL UNIQUE,
        email VARCHAR(255) NOT NULL,
        user_id INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        last_seen_at DATETIME NOT NULL,
        INDEX idx_dev_email (email),
        INDEX idx_dev_user (user_id)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $ready = true;
}

function setSecureAppCookie(string $name, string $value, int $expiresTimestamp): void
{
    setcookie($name, $value, [
        'expires'  => $expiresTimestamp,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => isHttpsRequest(),
    ]);
}

function createRememberSession(PDO $pdo, int $userId): void
{
    try {
        ensureUserSessionsTable($pdo);
        // Clean up expired sessions occasionally
        $pdo->exec("DELETE FROM user_sessions WHERE expires_at < NOW()");

        $rawToken  = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $uaHash    = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'));

        $stmt = $pdo->prepare("INSERT INTO user_sessions (token_hash, user_id, ua_hash, last_active_at, expires_at)
                               VALUES (:th, :uid, :ua, NOW(), DATE_ADD(NOW(), INTERVAL 14 DAY))");
        $stmt->execute([':th' => $tokenHash, ':uid' => $userId, ':ua' => $uaHash]);

        setSecureAppCookie(REMEMBER_COOKIE_NAME, $rawToken, time() + REMEMBER_TTL_SECONDS);
    } catch (Throwable $ex) {
        error_log('ICNHAEM createRememberSession error: ' . $ex->getMessage());
    }
}

/**
 * Restores a logged-in participant session from the 14-day rolling cookie if still active.
 * If inactive for > 14 days, deletes the DB row and clears the cookie (auto-logout).
 */
function restoreRememberSession(PDO $pdo): bool
{
    if (!empty($_SESSION['user_id'])) {
        // Also slide existing DB remember session if cookie is present
        $raw = (string)($_COOKIE[REMEMBER_COOKIE_NAME] ?? '');
        if ($raw !== '' && strlen($raw) >= 32) {
            try {
                ensureUserSessionsTable($pdo);
                $th = hash('sha256', $raw);
                $pdo->prepare("UPDATE user_sessions SET last_active_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL 14 DAY) WHERE token_hash = :th AND expires_at >= NOW()")
                    ->execute([':th' => $th]);
                setSecureAppCookie(REMEMBER_COOKIE_NAME, $raw, time() + REMEMBER_TTL_SECONDS);
            } catch (Throwable $e) {}
        }
        return true;
    }

    $raw = (string)($_COOKIE[REMEMBER_COOKIE_NAME] ?? '');
    if ($raw === '' || strlen($raw) < 32) {
        return false;
    }

    try {
        ensureUserSessionsTable($pdo);
        $th     = hash('sha256', $raw);
        $uaHash = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'));

        $stmt = $pdo->prepare("SELECT us.id, us.user_id, us.ua_hash, us.expires_at, u.full_name, u.email
                               FROM user_sessions us
                               INNER JOIN users u ON u.id = us.user_id
                               WHERE us.token_hash = :th LIMIT 1");
        $stmt->execute([':th' => $th]);
        $row = $stmt->fetch();

        if (!$row || strtotime((string)$row['expires_at']) < time() || !hash_equals((string)$row['ua_hash'], $uaHash)) {
            if ($row) {
                $pdo->prepare("DELETE FROM user_sessions WHERE id = :id")->execute([':id' => (int)$row['id']]);
            }
            setSecureAppCookie(REMEMBER_COOKIE_NAME, '', time() - 3600);
            return false;
        }

        // Valid within 14-day inactivity window -> restore & slide expiry forward 14 days
        session_regenerate_id(true);
        $_SESSION['user_id']    = (int)$row['user_id'];
        $_SESSION['user_name']  = $row['full_name'];
        $_SESSION['user_email'] = $row['email'];

        $pdo->prepare("UPDATE user_sessions SET last_active_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL 14 DAY) WHERE id = :id")
            ->execute([':id' => (int)$row['id']]);
        setSecureAppCookie(REMEMBER_COOKIE_NAME, $raw, time() + REMEMBER_TTL_SECONDS);
        return true;
    } catch (Throwable $ex) {
        error_log('ICNHAEM restoreRememberSession error: ' . $ex->getMessage());
        return false;
    }
}

function revokeRememberSession(PDO $pdo): void
{
    $raw = (string)($_COOKIE[REMEMBER_COOKIE_NAME] ?? '');
    if ($raw !== '') {
        try {
            ensureUserSessionsTable($pdo);
            $th = hash('sha256', $raw);
            $pdo->prepare("DELETE FROM user_sessions WHERE token_hash = :th")->execute([':th' => $th]);
        } catch (Throwable $e) {}
    }
    setSecureAppCookie(REMEMBER_COOKIE_NAME, '', time() - 3600);
}

function revokeAllUserSessions(PDO $pdo, int $userId): void
{
    try {
        ensureUserSessionsTable($pdo);
        $pdo->prepare("DELETE FROM user_sessions WHERE user_id = :uid")->execute([':uid' => $userId]);
    } catch (Throwable $e) {}
}

/**
 * Registers or refreshes a private browser device token linked to an email/user
 * so accepted abstract notifications show automatically on this phone/browser even after logout.
 */
function registerDeviceToken(PDO $pdo, string $email, ?int $userId = null): void
{
    $email = strtolower(trim($email));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return;
    }
    try {
        ensureDeviceTokensTable($pdo);
        $raw = (string)($_COOKIE[DEVICE_COOKIE_NAME] ?? '');
        if ($raw === '' || strlen($raw) < 32) {
            $raw = bin2hex(random_bytes(32));
        }
        $th = hash('sha256', $raw);

        $stmt = $pdo->prepare("INSERT INTO device_tokens (token_hash, email, user_id, last_seen_at)
                               VALUES (:th, :em, :uid, NOW())
                               ON DUPLICATE KEY UPDATE email = VALUES(email), user_id = COALESCE(VALUES(user_id), user_id), last_seen_at = NOW()");
        $stmt->execute([':th' => $th, ':em' => $email, ':uid' => $userId]);
        setSecureAppCookie(DEVICE_COOKIE_NAME, $raw, time() + DEVICE_TTL_SECONDS);
    } catch (Throwable $ex) {
        error_log('ICNHAEM registerDeviceToken error: ' . $ex->getMessage());
    }
}

function getDeviceTokenRecord(PDO $pdo): ?array
{
    $raw = (string)($_COOKIE[DEVICE_COOKIE_NAME] ?? '');
    if ($raw === '' || strlen($raw) < 32) {
        return null;
    }
    try {
        ensureDeviceTokensTable($pdo);
        $th   = hash('sha256', $raw);
        $stmt = $pdo->prepare("SELECT email, user_id FROM device_tokens WHERE token_hash = :th LIMIT 1");
        $stmt->execute([':th' => $th]);
        $row = $stmt->fetch();
        if ($row) {
            $pdo->prepare("UPDATE device_tokens SET last_seen_at = NOW() WHERE token_hash = :th")->execute([':th' => $th]);
            return $row;
        }
    } catch (Throwable $ex) {
        error_log('ICNHAEM getDeviceTokenRecord error: ' . $ex->getMessage());
    }
    return null;
}
