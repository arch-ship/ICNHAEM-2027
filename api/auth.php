<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/mailer.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Content-Type: application/json');
header('Cache-Control: no-store');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Strict',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

function out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function generateCaptcha(): string
{
    $a = random_int(2, 9);
    $b = random_int(1, 9);
    $_SESSION['captcha_answer'] = (string)($a + $b);
    return "$a + $b = ?";
}

function autoLinkSubmissions(PDO $pdo, int $userId, string $email): void
{
    $stmt1 = $pdo->prepare("UPDATE abstracts SET user_id = :uid WHERE user_id IS NULL AND LOWER(email) = LOWER(:em)");
    $stmt1->execute([':uid' => $userId, ':em' => $email]);

    $stmt2 = $pdo->prepare("UPDATE registrations SET user_id = :uid WHERE user_id IS NULL AND LOWER(email) = LOWER(:em)");
    $stmt2->execute([':uid' => $userId, ':em' => $email]);
}

function sendAccountCreatedMail(string $name, string $email): void
{
    $safeName = preg_replace('/[\r\n]+/', ' ', $name);
    $subject  = CONF_NAME . ': Account Successfully Created';
    $body     = "Dear $safeName,\n\n"
              . "Your Participant Portal account for " . CONF_FULL_NAME . " (" . CONF_NAME . ") has been successfully created.\n\n"
              . "Registered E-mail: $email\n"
              . "Portal Link: https://icnhaem2027.com/portal.html\n\n"
              . "Any abstracts or registrations submitted with this e-mail address are automatically linked to your dashboard.\n\n"
              . "Conference Dates: " . CONF_DATES . "\n"
              . "Venue: " . CONF_VENUE . "\n\n"
              . "Best regards,\n" . CONF_NAME . " Organizing Committee\n" . SITE_EMAIL . "\n";
    sendConferenceMail($email, $subject, $body);
}

$method = $_SERVER['REQUEST_METHOD'];

/* ---------- GET endpoints ---------- */
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'me';

    if ($action === 'captcha') {
        out(['captcha_question' => generateCaptcha()]);
    }

    if ($action === 'me') {
        $question = generateCaptcha();
        if (!empty($_SESSION['user_id'])) {
            out([
                'logged_in'        => true,
                'csrf_token'       => $csrfToken,
                'captcha_question' => $question,
                'google_client_id' => defined('GOOGLE_CLIENT_ID') ? GOOGLE_CLIENT_ID : '',
                'user'             => [
                    'id'        => (int)$_SESSION['user_id'],
                    'full_name' => $_SESSION['user_name'] ?? '',
                    'email'     => $_SESSION['user_email'] ?? '',
                ],
            ]);
        }
        out([
            'logged_in'        => false,
            'csrf_token'       => $csrfToken,
            'captcha_question' => $question,
            'google_client_id' => defined('GOOGLE_CLIENT_ID') ? GOOGLE_CLIENT_ID : '',
        ]);
    }

    if ($action === 'submissions') {
        if (empty($_SESSION['user_id'])) {
            out(['success' => false, 'error' => 'Not signed in.'], 401);
        }
        try {
            $pdo   = getDB();
            $uid   = (int)$_SESSION['user_id'];
            $email = (string)($_SESSION['user_email'] ?? '');
            autoLinkSubmissions($pdo, $uid, $email);

            $aStmt = $pdo->prepare("SELECT temp_id, full_abstract_id, abstract_title, presentation_preference, status, created_at
                                    FROM abstracts WHERE user_id = :uid OR LOWER(email) = LOWER(:em) ORDER BY created_at DESC");
            $aStmt->execute([':uid' => $uid, ':em' => $email]);

            $rStmt = $pdo->prepare("SELECT reg_temp_id, reg_full_id, fee_category, fee_paid, currency, transaction_id, participation_type, status, created_at
                                    FROM registrations WHERE user_id = :uid OR LOWER(email) = LOWER(:em) ORDER BY created_at DESC");
            $rStmt->execute([':uid' => $uid, ':em' => $email]);

            out([
                'success'       => true,
                'abstracts'     => $aStmt->fetchAll(),
                'registrations' => $rStmt->fetchAll(),
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM portal fetch error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Could not load submissions.'], 500);
        }
    }
    out(['success' => false, 'error' => 'Invalid action.'], 400);
}

/* ---------- POST endpoints ---------- */
if ($method === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $postedToken)) {
        out(['success' => false, 'error' => 'Invalid or expired session. Please refresh and try again.'], 403);
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'logout') {
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email'], $_SESSION['google_pending']);
        out(['success' => true]);
    }

    /* --- Send Email OTP --- */
    if ($action === 'send_otp') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            out(['success' => false, 'error' => 'Enter a valid e-mail address first.'], 400);
        }
        $now = time();
        if (!empty($_SESSION['otp_last_sent']) && ($now - $_SESSION['otp_last_sent']) < 30) {
            out(['success' => false, 'error' => 'Please wait 30 seconds before requesting another OTP.'], 429);
        }
        $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $_SESSION['reg_otp'] = [
            'email'   => $email,
            'code'    => $otp,
            'expires' => $now + 600,
        ];
        $_SESSION['otp_last_sent'] = $now;

        $subject = CONF_NAME . " Verification OTP: $otp";
        $body    = "Hello,\n\nYour 6-digit verification OTP for " . CONF_NAME . " Participant Portal is:\n\n"
                 . "    $otp\n\n"
                 . "This OTP is valid for 10 minutes. Do not share it with anyone.\n\n"
                 . "Best regards,\n" . CONF_NAME . " Organizing Committee\n" . SITE_EMAIL . "\n";
        $sent = sendConferenceMail($email, $subject, $body);
        if (!$sent) {
            out(['success' => false, 'error' => 'Could not send OTP email. Check Hostinger SMTP settings in config.local.php.'], 500);
        }
        out(['success' => true, 'message' => 'A 6-digit OTP has been sent to ' . $email . '.']);
    }

    /* --- Login with Captcha --- */
    if ($action === 'login') {
        $email   = strtolower(trim($_POST['email'] ?? ''));
        $pass    = (string)($_POST['password'] ?? '');
        $captcha = trim((string)($_POST['captcha'] ?? ''));

        $expected = (string)($_SESSION['captcha_answer'] ?? '');
        $nextQ    = generateCaptcha();
        if ($expected === '' || !hash_equals($expected, $captcha)) {
            out(['success' => false, 'error' => 'Incorrect captcha answer. Please try again.', 'captcha_question' => $nextQ], 400);
        }
        if ($email === '' || $pass === '') {
            out(['success' => false, 'error' => 'E-mail and password are required.', 'captcha_question' => $nextQ], 400);
        }
        try {
            $pdo  = getDB();
            $stmt = $pdo->prepare("SELECT id, full_name, email, password_hash FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $stmt->execute([':em' => $email]);
            $user = $stmt->fetch();
            if (!$user || !password_verify($pass, $user['password_hash'])) {
                out(['success' => false, 'error' => 'Invalid e-mail or password.', 'captcha_question' => $nextQ], 401);
            }
            session_regenerate_id(true);
            $_SESSION['user_id']    = (int)$user['id'];
            $_SESSION['user_name']  = $user['full_name'];
            $_SESSION['user_email'] = $user['email'];
            autoLinkSubmissions($pdo, (int)$user['id'], $user['email']);
            out([
                'success' => true,
                'user'    => ['id' => (int)$user['id'], 'full_name' => $user['full_name'], 'email' => $user['email']],
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM login error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Server error during sign in.'], 500);
        }
    }

    /* --- Standard Account Creation (with Captcha + Email OTP verification) --- */
    if ($action === 'register') {
        $name    = trim($_POST['full_name'] ?? '');
        $email   = strtolower(trim($_POST['email'] ?? ''));
        $pass    = (string)($_POST['password'] ?? '');
        $otp     = trim((string)($_POST['otp'] ?? ''));
        $captcha = trim((string)($_POST['captcha'] ?? ''));

        $expected = (string)($_SESSION['captcha_answer'] ?? '');
        $nextQ    = generateCaptcha();
        if ($expected === '' || !hash_equals($expected, $captcha)) {
            out(['success' => false, 'error' => 'Incorrect captcha answer. Please try again.', 'captcha_question' => $nextQ], 400);
        }

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            out(['success' => false, 'error' => 'Please provide a valid full name and e-mail address.'], 400);
        }
        if (strlen($pass) < 6) {
            out(['success' => false, 'error' => 'Password must be at least 6 characters.'], 400);
        }

        // Verify Email OTP
        $saved = $_SESSION['reg_otp'] ?? null;
        if (!$saved || $saved['email'] !== $email || time() > $saved['expires'] || !hash_equals($saved['code'], $otp)) {
            out(['success' => false, 'error' => 'Invalid or expired e-mail OTP. Please click "Send OTP" and enter the 6-digit code.'], 400);
        }

        try {
            $pdo   = getDB();
            $check = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $check->execute([':em' => $email]);
            if ($check->fetch()) {
                out(['success' => false, 'error' => 'An account with this e-mail already exists. Please sign in.'], 409);
            }
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $ins  = $pdo->prepare("INSERT INTO users (full_name, email, password_hash) VALUES (:n, :e, :p)");
            $ins->execute([':n' => $name, ':e' => $email, ':p' => $hash]);
            $uid = (int)$pdo->lastInsertId();

            unset($_SESSION['reg_otp']);
            session_regenerate_id(true);
            $_SESSION['user_id']    = $uid;
            $_SESSION['user_name']  = $name;
            $_SESSION['user_email'] = $email;
            autoLinkSubmissions($pdo, $uid, $email);
            sendAccountCreatedMail($name, $email);

            out([
                'success' => true,
                'user'    => ['id' => $uid, 'full_name' => $name, 'email' => $email],
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM register error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Server error while creating account.'], 500);
        }
    }

    /* --- Step 1: Continue with Google (Verify ID Token) --- */
    if ($action === 'google_verify') {
        $credential = trim((string)($_POST['credential'] ?? ''));
        if ($credential === '') {
            out(['success' => false, 'error' => 'Missing Google credential.'], 400);
        }
        $clientId = defined('GOOGLE_CLIENT_ID') ? GOOGLE_CLIENT_ID : '';
        if ($clientId === '') {
            out(['success' => false, 'error' => 'Google Sign-In is not configured yet. Add GOOGLE_CLIENT_ID in api/config.local.php.'], 500);
        }

        $resp = @file_get_contents('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($credential));
        $info = $resp ? json_decode($resp, true) : null;
        if (
            !$info ||
            empty($info['email']) ||
            ($info['email_verified'] ?? '') !== 'true' ||
            ($info['aud'] ?? '') !== $clientId
        ) {
            out(['success' => false, 'error' => 'Could not verify your Google account. Please try again.'], 401);
        }

        $gEmail = strtolower(trim($info['email']));
        $gName  = trim($info['name'] ?? explode('@', $gEmail)[0]);

        try {
            $pdo  = getDB();
            $stmt = $pdo->prepare("SELECT id, full_name, email FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $stmt->execute([':em' => $gEmail]);
            $existing = $stmt->fetch();

            if ($existing) {
                session_regenerate_id(true);
                $_SESSION['user_id']    = (int)$existing['id'];
                $_SESSION['user_name']  = $existing['full_name'];
                $_SESSION['user_email'] = $existing['email'];
                autoLinkSubmissions($pdo, (int)$existing['id'], $existing['email']);
                out([
                    'success'        => true,
                    'needs_password' => false,
                    'user'           => ['id' => (int)$existing['id'], 'full_name' => $existing['full_name'], 'email' => $existing['email']],
                ]);
            }

            // New Google user -> return to portal to set password + confirm password
            $_SESSION['google_pending'] = [
                'email'   => $gEmail,
                'name'    => $gName,
                'expires' => time() + 900,
            ];
            out([
                'success'        => true,
                'needs_password' => true,
                'email'          => $gEmail,
                'full_name'      => $gName,
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM google_verify error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Server error during Google sign in.'], 500);
        }
    }

    /* --- Step 2: Complete Google Sign-Up by Setting Password --- */
    if ($action === 'google_complete') {
        $pending = $_SESSION['google_pending'] ?? null;
        if (!$pending || time() > $pending['expires']) {
            out(['success' => false, 'error' => 'Google session expired. Please click Continue with Google again.'], 400);
        }
        $pass    = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if (strlen($pass) < 6) {
            out(['success' => false, 'error' => 'Password must be at least 6 characters.'], 400);
        }
        if (!hash_equals($pass, $confirm)) {
            out(['success' => false, 'error' => 'Passwords do not match. Please re-enter carefully.'], 400);
        }

        try {
            $pdo   = getDB();
            $email = $pending['email'];
            $name  = $pending['name'];
            $hash  = password_hash($pass, PASSWORD_DEFAULT);

            $ins = $pdo->prepare("INSERT INTO users (full_name, email, password_hash) VALUES (:n, :e, :p)");
            $ins->execute([':n' => $name, ':e' => $email, ':p' => $hash]);
            $uid = (int)$pdo->lastInsertId();

            unset($_SESSION['google_pending']);
            session_regenerate_id(true);
            $_SESSION['user_id']    = $uid;
            $_SESSION['user_name']  = $name;
            $_SESSION['user_email'] = $email;
            autoLinkSubmissions($pdo, $uid, $email);
            sendAccountCreatedMail($name, $email);

            out([
                'success' => true,
                'user'    => ['id' => $uid, 'full_name' => $name, 'email' => $email],
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM google_complete error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Could not complete account setup.'], 500);
        }
    }

    out(['success' => false, 'error' => 'Invalid action.'], 400);
}
