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

const CAPTCHA_TTL_SECONDS = 180; // Captcha expires in 3 minutes

function out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

/**
 * Generates an expiring math captcha for a specific form ('login' or 'register'),
 * guaranteeing it is always different from the other form's active captcha.
 */
function generateCaptcha(string $form): string
{
    $key      = ($form === 'register') ? 'captcha_register' : 'captcha_login';
    $otherKey = ($form === 'register') ? 'captcha_login'    : 'captcha_register';
    $otherQ   = $_SESSION[$otherKey]['question'] ?? '';
    $otherAns = $_SESSION[$otherKey]['answer'] ?? '';

    $question = '';
    $answer   = '';
    for ($i = 0; $i < 12; $i++) {
        $a = random_int(2, 9);
        $b = random_int(1, 9);
        $q = "$a + $b = ?";
        $ans = (string)($a + $b);
        if ($q !== $otherQ && $ans !== $otherAns) {
            $question = $q;
            $answer   = $ans;
            break;
        }
    }
    if ($question === '') {
        $a = random_int(10, 15);
        $b = random_int(2, 9);
        $question = "$a + $b = ?";
        $answer   = (string)($a + $b);
    }

    $_SESSION[$key] = [
        'question' => $question,
        'answer'   => $answer,
        'expires'  => time() + CAPTCHA_TTL_SECONDS,
    ];
    return $question;
}

/**
 * Validates captcha for the given form; returns [bool $ok, string $errorMsg, string $nextQuestion].
 */
function verifyCaptcha(string $form, string $submitted): array
{
    $key   = ($form === 'register') ? 'captcha_register' : 'captcha_login';
    $saved = $_SESSION[$key] ?? null;
    $nextQ = generateCaptcha($form);

    if (!$saved || empty($saved['answer']) || empty($saved['expires'])) {
        return [false, 'Captcha session missing. Please solve the new captcha.', $nextQ];
    }
    if (time() > (int)$saved['expires']) {
        return [false, 'Captcha expired (valid for 3 minutes). Please solve the new captcha.', $nextQ];
    }
    if (!hash_equals((string)$saved['answer'], trim($submitted))) {
        return [false, 'Incorrect captcha answer. Please try again.', $nextQ];
    }
    return [true, '', $nextQ];
}

function isStrongPassword(string $pass): bool
{
    return strlen($pass) >= 8
        && preg_match('/[A-Z]/', $pass)
        && preg_match('/[a-z]/', $pass)
        && preg_match('/[0-9]/', $pass)
        && preg_match('/[^A-Za-z0-9]/', $pass);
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
    $safeName = htmlspecialchars(preg_replace('/[\r\n]+/', ' ', $name), ENT_QUOTES, 'UTF-8');
    $safeMail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
    $subject  = '[' . CONF_NAME . '] Your Participant Portal account is ready';

    $inner = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Hello <strong>' . $safeName . '</strong>,</p>'
           . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#24292f;">Your Participant Portal account for <strong>' . htmlspecialchars(CONF_FULL_NAME, ENT_QUOTES, 'UTF-8') . ' (' . CONF_NAME . ')</strong> has been created.</p>'
           . '<div style="background:#f6f8fa;border:1px solid #d0d7de;border-radius:6px;padding:14px 16px;margin:18px 0;font-size:13px;line-height:1.6;color:#24292f;">'
           . '<strong>Registered E-mail:</strong> ' . $safeMail . '<br>'
           . '<strong>Conference Dates:</strong> ' . htmlspecialchars(CONF_DATES, ENT_QUOTES, 'UTF-8') . '<br>'
           . '<strong>Venue:</strong> ' . htmlspecialchars(CONF_VENUE, ENT_QUOTES, 'UTF-8')
           . '</div>'
           . '<p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#24292f;">Any abstracts or registrations submitted with this e-mail address are automatically linked to your dashboard.</p>'
           . '<div style="text-align:center;margin:22px 0 8px;">'
           . '<a href="https://icnhaem2027.com/portal.html" style="display:inline-block;background:#7A1216;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;padding:10px 22px;border-radius:6px;">Open Participant Portal</a>'
           . '</div>';

    $html = buildModernEmailHtml('Account Successfully Created', $inner);
    sendConferenceMail($email, $subject, $html, '', true);
}

$method = $_SERVER['REQUEST_METHOD'];

/* ---------- GET endpoints ---------- */
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'me';

    if ($action === 'captcha') {
        $form = ($_GET['form'] ?? 'login') === 'register' ? 'register' : 'login';
        out([
            'form'             => $form,
            'captcha_question' => generateCaptcha($form),
            'expires_in'       => CAPTCHA_TTL_SECONDS,
        ]);
    }

    if ($action === 'me') {
        $loginQ = generateCaptcha('login');
        $regQ   = generateCaptcha('register');
        $payload = [
            'logged_in'                 => !empty($_SESSION['user_id']),
            'csrf_token'                => $csrfToken,
            'login_captcha_question'    => $loginQ,
            'register_captcha_question' => $regQ,
            'captcha_expires_in'        => CAPTCHA_TTL_SECONDS,
        ];
        if (!empty($_SESSION['user_id'])) {
            $payload['user'] = [
                'id'        => (int)$_SESSION['user_id'],
                'full_name' => $_SESSION['user_name'] ?? '',
                'email'     => $_SESSION['user_email'] ?? '',
            ];
        }
        out($payload);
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
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email']);
        out([
            'success'                   => true,
            'login_captcha_question'    => generateCaptcha('login'),
            'register_captcha_question' => generateCaptcha('register'),
        ]);
    }

    /* --- Send Email OTP (GitHub-style modern HTML email) --- */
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

        $subject = '[' . CONF_NAME . '] Please verify your email address';
        $inner   = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">To complete your <strong>' . CONF_NAME . '</strong> Participant Portal sign-up, enter the verification code below:</p>'
                 . '<div style="margin:22px 0;padding:18px 16px;background-color:#f6f8fa;border:1px solid #d0d7de;border-radius:8px;text-align:center;">'
                 . '<div style="font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#656d76;margin-bottom:8px;">Verification Code</div>'
                 . '<div style="font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:32px;font-weight:800;letter-spacing:8px;color:#1f2328;">' . $otp . '</div>'
                 . '</div>'
                 . '<p style="margin:0 0 12px;font-size:13px;line-height:1.6;color:#57606a;">This code expires in <strong>10 minutes</strong> and can only be used once.</p>'
                 . '<p style="margin:0;font-size:13px;line-height:1.6;color:#57606a;">If you did not request this code, you can safely ignore this email. Never share this code with anyone.</p>';

        $html = buildModernEmailHtml('Verify your email address', $inner);
        $sent = sendConferenceMail($email, $subject, $html, '', true);
        if (!$sent) {
            out(['success' => false, 'error' => 'Could not send OTP email. Check Hostinger SMTP settings in config.local.php.'], 500);
        }
        out(['success' => true, 'message' => 'A 6-digit verification code has been sent to ' . $email . '.']);
    }

    /* --- Login with Expiring Login Captcha --- */
    if ($action === 'login') {
        $email   = strtolower(trim($_POST['email'] ?? ''));
        $pass    = (string)($_POST['password'] ?? '');
        $captcha = trim((string)($_POST['captcha'] ?? ''));

        [$ok, $capErr, $nextQ] = verifyCaptcha('login', $captcha);
        if (!$ok) {
            out(['success' => false, 'error' => $capErr, 'login_captcha_question' => $nextQ], 400);
        }
        if ($email === '' || $pass === '') {
            out(['success' => false, 'error' => 'E-mail and password are required.', 'login_captcha_question' => $nextQ], 400);
        }
        try {
            $pdo  = getDB();
            $stmt = $pdo->prepare("SELECT id, full_name, email, password_hash FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $stmt->execute([':em' => $email]);
            $user = $stmt->fetch();
            if (!$user || !password_verify($pass, $user['password_hash'])) {
                out(['success' => false, 'error' => 'Invalid e-mail or password.', 'login_captcha_question' => $nextQ], 401);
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

    /* --- Account Creation (Expiring Register Captcha + Strong Password + Email OTP) --- */
    if ($action === 'register') {
        $name    = trim($_POST['full_name'] ?? '');
        $email   = strtolower(trim($_POST['email'] ?? ''));
        $pass    = (string)($_POST['password'] ?? '');
        $otp     = trim((string)($_POST['otp'] ?? ''));
        $captcha = trim((string)($_POST['captcha'] ?? ''));

        [$ok, $capErr, $nextQ] = verifyCaptcha('register', $captcha);
        if (!$ok) {
            out(['success' => false, 'error' => $capErr, 'register_captcha_question' => $nextQ], 400);
        }
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            out(['success' => false, 'error' => 'Please provide a valid full name and e-mail address.', 'register_captcha_question' => $nextQ], 400);
        }
        if (!isStrongPassword($pass)) {
            out(['success' => false, 'error' => 'Password must be at least 8 characters and include uppercase, lowercase, a number, and a special character.', 'register_captcha_question' => $nextQ], 400);
        }

        // Verify Email OTP
        $saved = $_SESSION['reg_otp'] ?? null;
        if (!$saved || $saved['email'] !== $email || time() > $saved['expires'] || !hash_equals($saved['code'], $otp)) {
            out(['success' => false, 'error' => 'Invalid or expired e-mail OTP. Please click "Send OTP" and enter the 6-digit code.', 'register_captcha_question' => $nextQ], 400);
        }

        try {
            $pdo   = getDB();
            $check = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $check->execute([':em' => $email]);
            if ($check->fetch()) {
                out(['success' => false, 'error' => 'An account with this e-mail already exists. Please sign in.', 'register_captcha_question' => $nextQ], 409);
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

    out(['success' => false, 'error' => 'Invalid action.'], 400);
}
