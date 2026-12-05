<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/mailer.php';

sendSecurityHeaders(true);
$csrfToken = startSecureSession('Lax', 3600); // 60-min idle timeout for participants

function out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function ensurePasswordResetsTable(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        user_id INT NOT NULL,
        email VARCHAR(255) NOT NULL,
        type ENUM('reset_link','login_otp') NOT NULL,
        token_hash CHAR(64) NOT NULL,
        attempts INT NOT NULL DEFAULT 0,
        expires_at DATETIME NOT NULL,
        used_at DATETIME DEFAULT NULL,
        INDEX idx_resets_email_type (email, type),
        INDEX idx_resets_token (token_hash)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    // Safely add attempts column if an older version of password_resets already exists
    try {
        $pdo->exec("ALTER TABLE password_resets ADD COLUMN attempts INT NOT NULL DEFAULT 0 AFTER token_hash");
    } catch (Throwable $e) {
        // Column already exists
    }
}

function getPortalBaseUrl(): string
{
    $scheme = isHttpsRequest() ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'icnhaem2027.com';
    $host   = preg_replace('/[^A-Za-z0-9.\-:]/', '', $host) ?: 'icnhaem2027.com';
    return $scheme . '://' . $host . '/portal.html';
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
           . '<a href="' . htmlspecialchars(getPortalBaseUrl(), ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#7A1216;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;padding:10px 22px;border-radius:6px;">Open Participant Portal</a>'
           . '</div>';

    $html = buildModernEmailHtml('Account Successfully Created', $inner);
    sendConferenceMail($email, $subject, $html, '', true);
}

function sendPasswordUpdatedMail(string $name, string $email): void
{
    $safeName = htmlspecialchars(preg_replace('/[\r\n]+/', ' ', $name), ENT_QUOTES, 'UTF-8');
    $subject  = '[' . CONF_NAME . '] Your portal password was updated';

    $inner = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Hello <strong>' . $safeName . '</strong>,</p>'
           . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#24292f;">This is a confirmation that the password for your <strong>' . CONF_NAME . '</strong> Participant Portal account has been updated.</p>'
           . '<p style="margin:0 0 20px;font-size:13px;line-height:1.6;color:#57606a;">If you did not make this change, please contact the organizing team immediately at ' . htmlspecialchars(SITE_EMAIL, ENT_QUOTES, 'UTF-8') . '.</p>'
           . '<div style="text-align:center;margin:18px 0 6px;">'
           . '<a href="' . htmlspecialchars(getPortalBaseUrl(), ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#7A1216;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;padding:10px 22px;border-radius:6px;">Sign In to Portal</a>'
           . '</div>';

    $html = buildModernEmailHtml('Password Updated', $inner);
    sendConferenceMail($email, $subject, $html, '', true);
}

$method = $_SERVER['REQUEST_METHOD'];
$ip     = getClientIp();

/* ---------- GET endpoints ---------- */
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'me';

    if ($action === 'me') {
        $payload = [
            'logged_in'          => !empty($_SESSION['user_id']),
            'csrf_token'         => $csrfToken,
            'captcha_expires_in' => CAPTCHA_TTL_SECONDS,
        ];
        if (!empty($_SESSION['user_id'])) {
            $payload['user'] = [
                'id'        => (int)$_SESSION['user_id'],
                'full_name' => $_SESSION['user_name'] ?? '',
                'email'     => $_SESSION['user_email'] ?? '',
            ];
            if (!empty($_SESSION['prompt_pw_update'])) {
                $payload['show_password_prompt'] = true;
            }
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
        out(['success' => false, 'error' => 'Invalid or expired session. Please refresh the page and try again.'], 403);
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'logout') {
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email'], $_SESSION['prompt_pw_update']);
        session_regenerate_id(true);
        out(['success' => true, 'refresh_captcha' => true]);
    }

    if ($action === 'dismiss_pw_prompt') {
        unset($_SESSION['prompt_pw_update']);
        out(['success' => true]);
    }

    /* --- Send Registration Email OTP (DB Rate-Limited by IP + Email) --- */
    if ($action === 'send_otp') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            out(['success' => false, 'error' => 'Enter a valid e-mail address first.'], 400);
        }
        try {
            $pdo = getDB();
            [$okIp, $waitIp] = rateLimitHit($pdo, 'mail_otp_ip', $ip, 5, 900, 900);
            if (!$okIp) {
                out(['success' => false, 'error' => 'Too many OTP requests from your network. Please wait ' . formatRetryWait($waitIp) . '.'], 429);
            }
            [$okEm, $waitEm] = rateLimitHit($pdo, 'mail_otp_em', $email, 3, 900, 900);
            if (!$okEm) {
                out(['success' => false, 'error' => 'Too many OTP requests for this e-mail. Please wait ' . formatRetryWait($waitEm) . '.'], 429);
            }
        } catch (Throwable $ex) {
            error_log('ICNHAEM send_otp rl error: ' . $ex->getMessage());
        }

        $now = time();
        if (!empty($_SESSION['otp_last_sent']) && ($now - $_SESSION['otp_last_sent']) < 30) {
            out(['success' => false, 'error' => 'Please wait 30 seconds before requesting another OTP.'], 429);
        }
        $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $_SESSION['reg_otp'] = [
            'email'    => $email,
            'code'     => $otp,
            'attempts' => 0,
            'expires'  => $now + 600,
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

    /* --- Forgot Password Option 1: Send Reset Link (DB Rate-Limited + Non-Enumerating) --- */
    if ($action === 'forgot_send_link') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            out(['success' => false, 'error' => 'Please enter a valid e-mail address.'], 400);
        }
        try {
            $pdo = getDB();
            ensurePasswordResetsTable($pdo);

            [$okIp, $waitIp] = rateLimitHit($pdo, 'forgot_ip', $ip, 5, 900, 900);
            if (!$okIp) {
                out(['success' => false, 'error' => 'Too many recovery requests from your network. Please wait ' . formatRetryWait($waitIp) . '.'], 429);
            }
            [$okEm, $waitEm] = rateLimitHit($pdo, 'forgot_em', $email, 3, 900, 900);
            if (!$okEm) {
                out(['success' => false, 'error' => 'Too many recovery requests for this e-mail. Please wait ' . formatRetryWait($waitEm) . '.'], 429);
            }

            $genericMsg = 'If an account exists for ' . $email . ', a password reset link has been sent. Please check your inbox (and spam folder).';
            $stmt = $pdo->prepare("SELECT id, full_name, email FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $stmt->execute([':em' => $email]);
            $user = $stmt->fetch();
            if (!$user) {
                out(['success' => true, 'message' => $genericMsg]);
            }

            $inv = $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = :uid AND type = 'reset_link' AND used_at IS NULL");
            $inv->execute([':uid' => (int)$user['id']]);

            $rawToken  = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            $ins = $pdo->prepare("INSERT INTO password_resets (user_id, email, type, token_hash, attempts, expires_at)
                                  VALUES (:uid, :em, 'reset_link', :th, 0, DATE_ADD(NOW(), INTERVAL 15 MINUTE))");
            $ins->execute([':uid' => (int)$user['id'], ':em' => $user['email'], ':th' => $tokenHash]);

            $resetUrl = getPortalBaseUrl() . '?reset_token=' . urlencode($rawToken) . '&email=' . urlencode($user['email']);
            $safeName = htmlspecialchars(preg_replace('/[\r\n]+/', ' ', $user['full_name']), ENT_QUOTES, 'UTF-8');
            $safeUrl  = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');
            $subject  = '[' . CONF_NAME . '] Reset your portal password';
            $inner    = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Hello <strong>' . $safeName . '</strong>,</p>'
                      . '<p style="margin:0 0 18px;font-size:14px;line-height:1.6;color:#24292f;">We received a request to reset your <strong>' . CONF_NAME . '</strong> Participant Portal password. Tap the button below to choose a new password:</p>'
                      . '<div style="text-align:center;margin:24px 0;">'
                      . '<a href="' . $safeUrl . '" style="display:inline-block;background:#7A1216;color:#ffffff;font-size:15px;font-weight:700;text-decoration:none;padding:12px 26px;border-radius:6px;">Reset Password</a>'
                      . '</div>'
                      . '<p style="margin:0 0 12px;font-size:13px;line-height:1.6;color:#57606a;">This link expires in <strong>15 minutes</strong> and can only be used once.</p>'
                      . '<div style="background:#f6f8fa;border:1px solid #d0d7de;border-radius:6px;padding:12px 14px;margin:14px 0 0;font-size:12px;color:#57606a;word-break:break-all;">'
                      . 'If the button does not work, copy and paste this link into your browser:<br>'
                      . '<a href="' . $safeUrl . '" style="color:#7A1216;">' . $safeUrl . '</a>'
                      . '</div>';

            $html = buildModernEmailHtml('Reset your password', $inner);
            sendConferenceMail($user['email'], $subject, $html, '', true);
            out(['success' => true, 'message' => $genericMsg]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM forgot_send_link error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Server error while sending reset link.'], 500);
        }
    }

    /* --- Forgot Password Option 1 (Step 2): Complete Reset Using Token --- */
    if ($action === 'reset_password_with_token') {
        $email   = strtolower(trim($_POST['email'] ?? ''));
        $token   = trim((string)($_POST['reset_token'] ?? ''));
        $pass    = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if ($email === '' || $token === '') {
            out(['success' => false, 'error' => 'Invalid password reset request. Please request a new reset link.'], 400);
        }
        if (!isStrongPassword($pass)) {
            out(['success' => false, 'error' => 'Password must be at least 8 characters and include uppercase, lowercase, a number, and a special character.'], 400);
        }
        if (!hash_equals($pass, $confirm)) {
            out(['success' => false, 'error' => 'Passwords do not match. Please re-enter carefully.'], 400);
        }

        try {
            $pdo = getDB();
            ensurePasswordResetsTable($pdo);

            [$okIp, $waitIp] = rateLimitHit($pdo, 'reset_verify_ip', $ip, 10, 900, 900);
            if (!$okIp) {
                out(['success' => false, 'error' => 'Too many reset attempts. Please wait ' . formatRetryWait($waitIp) . '.'], 429);
            }

            $tokenHash = hash('sha256', $token);
            $q = $pdo->prepare("SELECT id, user_id, email FROM password_resets
                                WHERE LOWER(email) = LOWER(:em) AND type = 'reset_link'
                                  AND token_hash = :th AND used_at IS NULL AND expires_at >= NOW()
                                ORDER BY id DESC LIMIT 1");
            $q->execute([':em' => $email, ':th' => $tokenHash]);
            $row = $q->fetch();
            if (!$row) {
                out(['success' => false, 'error' => 'This password reset link is invalid or has expired. Please request a new one.'], 400);
            }

            $uStmt = $pdo->prepare("SELECT id, full_name, email FROM users WHERE id = :uid LIMIT 1");
            $uStmt->execute([':uid' => (int)$row['user_id']]);
            $user = $uStmt->fetch();
            if (!$user) {
                out(['success' => false, 'error' => 'Account no longer exists.'], 404);
            }

            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $upd  = $pdo->prepare("UPDATE users SET password_hash = :ph WHERE id = :uid");
            $upd->execute([':ph' => $hash, ':uid' => (int)$user['id']]);

            $mark = $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = :uid AND type = 'reset_link' AND used_at IS NULL");
            $mark->execute([':uid' => (int)$user['id']]);

            rateLimitClear($pdo, 'login_ip_em', $ip . '|' . $user['email']);
            sendPasswordUpdatedMail($user['full_name'], $user['email']);

            out([
                'success'         => true,
                'refresh_captcha' => true,
                'message'         => 'Password updated successfully! You can now sign in with your new password.',
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM reset_password_with_token error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Server error while updating password.'], 500);
        }
    }

    /* --- Forgot Password Option 2: Send 6-Digit Sign-In Code (DB Rate-Limited + Non-Enumerating) --- */
    if ($action === 'forgot_send_code') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            out(['success' => false, 'error' => 'Please enter a valid e-mail address.'], 400);
        }
        try {
            $pdo = getDB();
            ensurePasswordResetsTable($pdo);

            [$okIp, $waitIp] = rateLimitHit($pdo, 'forgot_ip', $ip, 5, 900, 900);
            if (!$okIp) {
                out(['success' => false, 'error' => 'Too many code requests from your network. Please wait ' . formatRetryWait($waitIp) . '.'], 429);
            }
            [$okEm, $waitEm] = rateLimitHit($pdo, 'forgot_em', $email, 3, 900, 900);
            if (!$okEm) {
                out(['success' => false, 'error' => 'Too many code requests for this e-mail. Please wait ' . formatRetryWait($waitEm) . '.'], 429);
            }

            $genericMsg = 'If an account exists for ' . $email . ', a 6-digit sign-in code has been sent.';
            $stmt = $pdo->prepare("SELECT id, full_name, email FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $stmt->execute([':em' => $email]);
            $user = $stmt->fetch();
            if (!$user) {
                out(['success' => true, 'message' => $genericMsg]);
            }

            $inv = $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = :uid AND type = 'login_otp' AND used_at IS NULL");
            $inv->execute([':uid' => (int)$user['id']]);

            $otp       = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $tokenHash = hash('sha256', $otp);
            $ins = $pdo->prepare("INSERT INTO password_resets (user_id, email, type, token_hash, attempts, expires_at)
                                  VALUES (:uid, :em, 'login_otp', :th, 0, DATE_ADD(NOW(), INTERVAL 10 MINUTE))");
            $ins->execute([':uid' => (int)$user['id'], ':em' => $user['email'], ':th' => $tokenHash]);

            $safeName = htmlspecialchars(preg_replace('/[\r\n]+/', ' ', $user['full_name']), ENT_QUOTES, 'UTF-8');
            $subject  = '[' . CONF_NAME . '] Your one-time sign-in code';
            $inner    = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Hello <strong>' . $safeName . '</strong>,</p>'
                      . '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Use the 6-digit code below to sign in to your <strong>' . CONF_NAME . '</strong> Participant Portal account without a password:</p>'
                      . '<div style="margin:22px 0;padding:18px 16px;background-color:#f6f8fa;border:1px solid #d0d7de;border-radius:8px;text-align:center;">'
                      . '<div style="font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#656d76;margin-bottom:8px;">One-Time Sign-In Code</div>'
                      . '<div style="font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:32px;font-weight:800;letter-spacing:8px;color:#1f2328;">' . $otp . '</div>'
                      . '</div>'
                      . '<p style="margin:0 0 12px;font-size:13px;line-height:1.6;color:#57606a;">This code expires in <strong>10 minutes</strong> and is locked after 5 failed attempts.</p>'
                      . '<p style="margin:0;font-size:13px;line-height:1.6;color:#57606a;">If you did not request this code, you can safely ignore this email.</p>';

            $html = buildModernEmailHtml('Your Sign-In Code', $inner);
            sendConferenceMail($user['email'], $subject, $html, '', true);
            out(['success' => true, 'message' => $genericMsg]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM forgot_send_code error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Server error while sending sign-in code.'], 500);
        }
    }

    /* --- Forgot Password Option 2 (Step 2): Sign In Using 6-Digit Code (Strict 5-Attempt Cap!) --- */
    if ($action === 'login_with_code') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $code  = trim((string)($_POST['code'] ?? ''));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            out(['success' => false, 'error' => 'Please enter your registered e-mail address.'], 400);
        }
        if (!preg_match('/^\d{6}$/', $code)) {
            out(['success' => false, 'error' => 'Please enter the 6-digit code sent to your e-mail.'], 400);
        }

        try {
            $pdo = getDB();
            ensurePasswordResetsTable($pdo);

            [$okIp, $waitIp] = rateLimitHit($pdo, 'code_verify_ip', $ip, 10, 900, 900);
            if (!$okIp) {
                out(['success' => false, 'error' => 'Too many code verification attempts. Please wait ' . formatRetryWait($waitIp) . '.'], 429);
            }

            // Fetch latest active code for this email to enforce per-code attempt limit
            $q = $pdo->prepare("SELECT id, user_id, token_hash, attempts FROM password_resets
                                WHERE LOWER(email) = LOWER(:em) AND type = 'login_otp'
                                  AND used_at IS NULL AND expires_at >= NOW()
                                ORDER BY id DESC LIMIT 1");
            $q->execute([':em' => $email]);
            $row = $q->fetch();
            if (!$row) {
                out(['success' => false, 'error' => 'Invalid or expired sign-in code. Please request a new code.'], 401);
            }

            $tokenHash = hash('sha256', $code);
            if (!hash_equals((string)$row['token_hash'], $tokenHash)) {
                $newAttempts = (int)$row['attempts'] + 1;
                if ($newAttempts >= 5) {
                    $pdo->prepare("UPDATE password_resets SET attempts = :a, used_at = NOW() WHERE id = :id")
                        ->execute([':a' => $newAttempts, ':id' => (int)$row['id']]);
                    out(['success' => false, 'error' => 'Too many wrong code attempts. This code has been invalidated — please request a new one.'], 401);
                } else {
                    $pdo->prepare("UPDATE password_resets SET attempts = :a WHERE id = :id")
                        ->execute([':a' => $newAttempts, ':id' => (int)$row['id']]);
                    $left = 5 - $newAttempts;
                    out(['success' => false, 'error' => "Incorrect sign-in code. $left attempt(s) remaining before this code expires."], 401);
                }
            }

            $uStmt = $pdo->prepare("SELECT id, full_name, email FROM users WHERE id = :uid LIMIT 1");
            $uStmt->execute([':uid' => (int)$row['user_id']]);
            $user = $uStmt->fetch();
            if (!$user) {
                out(['success' => false, 'error' => 'Account not found.'], 404);
            }

            $mark = $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = :uid AND type = 'login_otp' AND used_at IS NULL");
            $mark->execute([':uid' => (int)$user['id']]);

            rateLimitClear($pdo, 'login_ip_em', $ip . '|' . $user['email']);
            session_regenerate_id(true);
            $_SESSION['user_id']          = (int)$user['id'];
            $_SESSION['user_name']        = $user['full_name'];
            $_SESSION['user_email']       = $user['email'];
            $_SESSION['prompt_pw_update'] = true;
            autoLinkSubmissions($pdo, (int)$user['id'], $user['email']);

            out([
                'success'              => true,
                'show_password_prompt' => true,
                'user'                 => ['id' => (int)$user['id'], 'full_name' => $user['full_name'], 'email' => $user['email']],
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM login_with_code error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Server error during code sign in.'], 500);
        }
    }

    /* --- Update Password (From Post-Code-Login Pop-Up Modal) --- */
    if ($action === 'update_password') {
        if (empty($_SESSION['user_id'])) {
            out(['success' => false, 'error' => 'Please sign in first to update your password.'], 401);
        }
        $pass    = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if (!isStrongPassword($pass)) {
            out(['success' => false, 'error' => 'Password must be at least 8 characters and include uppercase, lowercase, a number, and a special character.'], 400);
        }
        if (!hash_equals($pass, $confirm)) {
            out(['success' => false, 'error' => 'Passwords do not match. Please re-enter carefully.'], 400);
        }

        try {
            $pdo  = getDB();
            $uid  = (int)$_SESSION['user_id'];
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $upd  = $pdo->prepare("UPDATE users SET password_hash = :ph WHERE id = :uid");
            $upd->execute([':ph' => $hash, ':uid' => $uid]);

            unset($_SESSION['prompt_pw_update']);
            sendPasswordUpdatedMail((string)($_SESSION['user_name'] ?? 'Participant'), (string)($_SESSION['user_email'] ?? ''));

            out(['success' => true, 'message' => 'Your password has been updated successfully!']);
        } catch (Throwable $ex) {
            error_log('ICNHAEM update_password error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Could not update password. Please try again.'], 500);
        }
    }

    /* --- Login (Image Captcha + DB Brute-Force Protection) --- */
    if ($action === 'login') {
        $email   = strtolower(trim($_POST['email'] ?? ''));
        $pass    = (string)($_POST['password'] ?? '');
        $captcha = trim((string)($_POST['captcha'] ?? ''));

        try {
            $pdo = getDB();
            [$blkIp, $waitIp] = rateLimitIsBlocked($pdo, 'login_ip', $ip);
            if ($blkIp) {
                out(['success' => false, 'refresh_captcha' => true, 'error' => 'Too many failed sign-in attempts. Please wait ' . formatRetryWait($waitIp) . '.'], 429);
            }
            if ($email !== '') {
                [$blkPair, $waitPair] = rateLimitIsBlocked($pdo, 'login_ip_em', $ip . '|' . $email);
                if ($blkPair) {
                    out(['success' => false, 'refresh_captcha' => true, 'error' => 'Too many failed attempts for this account. Please wait ' . formatRetryWait($waitPair) . '.'], 429);
                }
            }
        } catch (Throwable $ex) {
            error_log('ICNHAEM login rl check error: ' . $ex->getMessage());
        }

        [$capOk, $capErr] = verifyImageCaptcha('login', $captcha);
        if (!$capOk) {
            out(['success' => false, 'refresh_captcha' => true, 'error' => $capErr], 400);
        }
        if ($email === '' || $pass === '') {
            out(['success' => false, 'refresh_captcha' => true, 'error' => 'E-mail and password are required.'], 400);
        }
        try {
            $pdo  = getDB();
            $stmt = $pdo->prepare("SELECT id, full_name, email, password_hash FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $stmt->execute([':em' => $email]);
            $user = $stmt->fetch();
            if (!$user || !password_verify($pass, $user['password_hash'])) {
                rateLimitHit($pdo, 'login_ip', $ip, 15, 900, 900);
                rateLimitHit($pdo, 'login_ip_em', $ip . '|' . $email, 5, 900, 900);
                out(['success' => false, 'refresh_captcha' => true, 'error' => 'Invalid e-mail or password.'], 401);
            }

            rateLimitClear($pdo, 'login_ip_em', $ip . '|' . $email);
            session_regenerate_id(true);
            $_SESSION['user_id']    = (int)$user['id'];
            $_SESSION['user_name']  = $user['full_name'];
            $_SESSION['user_email'] = $user['email'];
            unset($_SESSION['prompt_pw_update']);
            autoLinkSubmissions($pdo, (int)$user['id'], $user['email']);
            out([
                'success' => true,
                'user'    => ['id' => (int)$user['id'], 'full_name' => $user['full_name'], 'email' => $user['email']],
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM login error: ' . $ex->getMessage());
            out(['success' => false, 'refresh_captcha' => true, 'error' => 'Server error during sign in.'], 500);
        }
    }

    /* --- Account Creation (Image Captcha + DB Rate Limit + Strong Password + 5-Attempt OTP Cap) --- */
    if ($action === 'register') {
        $name    = trim($_POST['full_name'] ?? '');
        $email   = strtolower(trim($_POST['email'] ?? ''));
        $pass    = (string)($_POST['password'] ?? '');
        $otp     = trim((string)($_POST['otp'] ?? ''));
        $captcha = trim((string)($_POST['captcha'] ?? ''));

        try {
            $pdo = getDB();
            [$okIp, $waitIp] = rateLimitHit($pdo, 'register_ip', $ip, 5, 900, 900);
            if (!$okIp) {
                out(['success' => false, 'refresh_captcha' => true, 'error' => 'Too many sign-up attempts from your network. Please wait ' . formatRetryWait($waitIp) . '.'], 429);
            }
        } catch (Throwable $ex) {
            error_log('ICNHAEM register rl error: ' . $ex->getMessage());
        }

        [$capOk, $capErr] = verifyImageCaptcha('register', $captcha);
        if (!$capOk) {
            out(['success' => false, 'refresh_captcha' => true, 'error' => $capErr], 400);
        }
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            out(['success' => false, 'refresh_captcha' => true, 'error' => 'Please provide a valid full name and e-mail address.'], 400);
        }
        if (!isStrongPassword($pass)) {
            out(['success' => false, 'refresh_captcha' => true, 'error' => 'Password must be at least 8 characters and include uppercase, lowercase, a number, and a special character.'], 400);
        }

        // Verify Email OTP with 5-attempt cap
        $saved = $_SESSION['reg_otp'] ?? null;
        if (!$saved || $saved['email'] !== $email || time() > (int)$saved['expires']) {
            out(['success' => false, 'refresh_captcha' => true, 'error' => 'Invalid or expired e-mail OTP. Please click "Send OTP" and enter the 6-digit code.'], 400);
        }
        if (!hash_equals((string)$saved['code'], $otp)) {
            $_SESSION['reg_otp']['attempts'] = (int)($saved['attempts'] ?? 0) + 1;
            if ($_SESSION['reg_otp']['attempts'] >= 5) {
                unset($_SESSION['reg_otp']);
                out(['success' => false, 'refresh_captcha' => true, 'error' => 'Too many wrong OTP attempts. Please click "Send OTP" to get a fresh code.'], 400);
            }
            $left = 5 - $_SESSION['reg_otp']['attempts'];
            out(['success' => false, 'refresh_captcha' => true, 'error' => "Incorrect e-mail OTP. $left attempt(s) remaining."], 400);
        }

        try {
            $pdo   = getDB();
            $check = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $check->execute([':em' => $email]);
            if ($check->fetch()) {
                out(['success' => false, 'refresh_captcha' => true, 'error' => 'An account with this e-mail already exists. Please sign in.'], 409);
            }
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $ins  = $pdo->prepare("INSERT INTO users (full_name, email, password_hash) VALUES (:n, :e, :p)");
            $ins->execute([':n' => $name, ':e' => $email, ':p' => $hash]);
            $uid = (int)$pdo->lastInsertId();

            unset($_SESSION['reg_otp'], $_SESSION['prompt_pw_update']);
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
            out(['success' => false, 'refresh_captcha' => true, 'error' => 'Server error while creating account.'], 500);
        }
    }

    out(['success' => false, 'error' => 'Invalid action.'], 400);
}
