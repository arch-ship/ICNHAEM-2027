<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/mailer.php';

sendSecurityHeaders(true);
$csrfToken = startSecureSession('Lax', 3600);

function out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function ensureUserColumns(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN auth_method ENUM('password','otp') NOT NULL DEFAULT 'password'");
    } catch (Throwable $e) {}
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN has_password TINYINT(1) NOT NULL DEFAULT 1");
    } catch (Throwable $e) {}
    try {
        $pdo->exec("ALTER TABLE abstracts ADD COLUMN reviewer_remarks TEXT DEFAULT NULL");
    } catch (Throwable $e) {}
    try {
        $pdo->exec("ALTER TABLE registrations ADD COLUMN admin_remarks TEXT DEFAULT NULL");
    } catch (Throwable $e) {}
    $done = true;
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
    try {
        $pdo->exec("ALTER TABLE password_resets ADD COLUMN attempts INT NOT NULL DEFAULT 0 AFTER token_hash");
    } catch (Throwable $e) {}
}

function getPortalBaseUrl(): string
{
    $scheme = isHttpsRequest() ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'icnhaem2027.com';
    $host   = preg_replace('/[^A-Za-z0-9.\-:]/', '', $host) ?: 'icnhaem2027.com';
    return $scheme . '://' . $host . '/portal';
}

function isStrongPassword(string $pass): bool
{
    return strlen($pass) >= 8
        && preg_match('/[A-Z]/', $pass)
        && preg_match('/[a-z]/', $pass)
        && preg_match('/[0-9]/', $pass)
        && preg_match('/[^A-Za-z0-9]/', $pass);
}

/**
 * Resolves a user account by EITHER e-mail address OR Abstract ID (e.g. ICNHAEM-ABS-0001).
 */
function resolveUserByIdentifier(PDO $pdo, string $identifier): ?array
{
    ensureUserColumns($pdo);
    $id = trim($identifier);
    if ($id === '') return null;

    if (filter_var($id, FILTER_VALIDATE_EMAIL)) {
        $stmt = $pdo->prepare("SELECT id, full_name, email, password_hash, auth_method, has_password FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
        $stmt->execute([':em' => $id]);
        $u = $stmt->fetch();
        return $u ?: null;
    }

    // Lookup by Abstract ID (temp_id or full_abstract_id)
    $aStmt = $pdo->prepare("SELECT user_id, email FROM abstracts WHERE UPPER(temp_id) = UPPER(:aid) OR UPPER(full_abstract_id) = UPPER(:aid2) LIMIT 1");
    $aStmt->execute([':aid' => $id, ':aid2' => $id]);
    $abs = $aStmt->fetch();
    if (!$abs) return null;

    if (!empty($abs['user_id'])) {
        $stmt = $pdo->prepare("SELECT id, full_name, email, password_hash, auth_method, has_password FROM users WHERE id = :uid LIMIT 1");
        $stmt->execute([':uid' => (int)$abs['user_id']]);
        $u = $stmt->fetch();
        if ($u) return $u;
    }

    $stmt = $pdo->prepare("SELECT id, full_name, email, password_hash, auth_method, has_password FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
    $stmt->execute([':em' => $abs['email']]);
    $u = $stmt->fetch();
    return $u ?: null;
}

function fetchUserById(PDO $pdo, int $uid): ?array
{
    ensureUserColumns($pdo);
    $stmt = $pdo->prepare("SELECT id, full_name, email, password_hash, auth_method, has_password FROM users WHERE id = :uid LIMIT 1");
    $stmt->execute([':uid' => $uid]);
    $u = $stmt->fetch();
    return $u ?: null;
}

function formatUserPayload(array $user): array
{
    return [
        'id'           => (int)$user['id'],
        'full_name'    => (string)$user['full_name'],
        'email'        => (string)$user['email'],
        'auth_method'  => (string)($user['auth_method'] ?? 'password'),
        'has_password' => (bool)((int)($user['has_password'] ?? 1)),
    ];
}

function autoLinkSubmissions(PDO $pdo, int $userId, string $email): void
{
    $stmt1 = $pdo->prepare("UPDATE abstracts SET user_id = :uid WHERE user_id IS NULL AND (LOWER(email) = LOWER(:em) OR LOWER(comm_author_email) = LOWER(:em2))");
    $stmt1->execute([':uid' => $userId, ':em' => $email, ':em2' => $email]);

    $stmt2 = $pdo->prepare("UPDATE registrations SET user_id = :uid WHERE user_id IS NULL AND LOWER(email) = LOWER(:em)");
    $stmt2->execute([':uid' => $userId, ':em' => $email]);
}

function establishAuthenticatedSession(PDO $pdo, array $user, bool $promptPwUpdate = false): void
{
    session_regenerate_id(true);
    $_SESSION['user_id']    = (int)$user['id'];
    $_SESSION['user_name']  = $user['full_name'];
    $_SESSION['user_email'] = $user['email'];
    if ($promptPwUpdate) {
        $_SESSION['prompt_pw_update'] = true;
    } else {
        unset($_SESSION['prompt_pw_update']);
    }
    autoLinkSubmissions($pdo, (int)$user['id'], $user['email']);
    createRememberSession($pdo, (int)$user['id']);
    registerDeviceToken($pdo, $user['email'], (int)$user['id']);
}

function sendAccountCreatedMail(string $name, string $email, string $authMethod): void
{
    $safeName = htmlspecialchars(preg_replace('/[\r\n]+/', ' ', $name), ENT_QUOTES, 'UTF-8');
    $safeMail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
    $methodLabel = ($authMethod === 'otp') ? 'One-Time E-mail Code' : 'Password';
    $subject  = '[' . CONF_NAME . '] Your Participant Portal account is ready';

    $inner = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Hello <strong>' . $safeName . '</strong>,</p>'
           . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#24292f;">Your Participant Portal account for <strong>' . htmlspecialchars(CONF_FULL_NAME, ENT_QUOTES, 'UTF-8') . ' (' . CONF_NAME . ')</strong> has been created.</p>'
           . '<div style="background:#f6f8fa;border:1px solid #d0d7de;border-radius:6px;padding:14px 16px;margin:18px 0;font-size:13px;line-height:1.7;color:#24292f;">'
           . '<strong>Registered E-mail:</strong> ' . $safeMail . '<br>'
           . '<strong>Preferred Sign-In:</strong> ' . htmlspecialchars($methodLabel, ENT_QUOTES, 'UTF-8') . '<br>'
           . '<strong>Conference Dates:</strong> ' . htmlspecialchars(CONF_DATES, ENT_QUOTES, 'UTF-8') . '<br>'
           . '<strong>Venue:</strong> ' . htmlspecialchars(CONF_VENUE, ENT_QUOTES, 'UTF-8')
           . '</div>'
           . '<p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#24292f;">Any abstracts or registrations submitted with this e-mail address are automatically linked to your dashboard. You can also sign in using your Abstract ID once submitted.</p>'
           . '<div style="text-align:center;margin:22px 0 8px;">'
           . '<a href="' . htmlspecialchars(getPortalBaseUrl(), ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#7A1216;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;padding:10px 22px;border-radius:6px;">Open Participant Portal</a>'
           . '</div>';

    sendConferenceMail($email, $subject, buildModernEmailHtml('Account Successfully Created', $inner), '', true);
}

function sendPasswordUpdatedMail(string $name, string $email): void
{
    $safeName = htmlspecialchars(preg_replace('/[\r\n]+/', ' ', $name), ENT_QUOTES, 'UTF-8');
    $subject  = '[' . CONF_NAME . '] Your portal password was updated';

    $inner = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Hello <strong>' . $safeName . '</strong>,</p>'
           . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#24292f;">This is a confirmation that the password for your <strong>' . CONF_NAME . '</strong> Participant Portal account has been updated.</p>'
           . '<p style="margin:0 0 20px;font-size:13px;line-height:1.6;color:#57606a;">If you did not make this change, please contact the organizing team immediately at ' . htmlspecialchars(SITE_EMAIL, ENT_QUOTES, 'UTF-8') . '.</p>'
           . '<div style="text-align:center;margin:18px 0 6px;">'
           . '<a href="' . htmlspecialchars(getPortalBaseUrl(), ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#7A1216;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;padding:10px 22px;border-radius:6px;">Open Participant Portal</a>'
           . '</div>';

    sendConferenceMail($email, $subject, buildModernEmailHtml('Password Updated', $inner), '', true);
}

function sendEmailChangedNotice(string $name, string $oldEmail, string $newEmail): void
{
    $safeName = htmlspecialchars(preg_replace('/[\r\n]+/', ' ', $name), ENT_QUOTES, 'UTF-8');
    $safeOld  = htmlspecialchars($oldEmail, ENT_QUOTES, 'UTF-8');
    $safeNew  = htmlspecialchars($newEmail, ENT_QUOTES, 'UTF-8');
    $subject  = '[' . CONF_NAME . '] Your portal e-mail address was updated';

    $inner = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Hello <strong>' . $safeName . '</strong>,</p>'
           . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#24292f;">The e-mail address for your <strong>' . CONF_NAME . '</strong> Participant Portal account has been changed:</p>'
           . '<div style="background:#f6f8fa;border:1px solid #d0d7de;border-radius:6px;padding:14px 16px;margin:16px 0;font-size:13px;line-height:1.7;">'
           . '<strong>Previous E-mail:</strong> ' . $safeOld . '<br>'
           . '<strong>New E-mail:</strong> ' . $safeNew . '</div>'
           . '<p style="margin:0;font-size:13px;line-height:1.6;color:#57606a;">If you did not authorize this change, please contact ' . htmlspecialchars(SITE_EMAIL, ENT_QUOTES, 'UTF-8') . ' immediately.</p>';

    $html = buildModernEmailHtml('E-mail Address Updated', $inner);
    sendConferenceMail($newEmail, $subject, $html, '', true);
    if (strtolower($oldEmail) !== strtolower($newEmail)) {
        sendConferenceMail($oldEmail, $subject, $html, '', true);
    }
}

$method = $_SERVER['REQUEST_METHOD'];
$ip     = getClientIp();

// Automatically restore active 14-day session cookie (or log out if >14 days inactive)
try {
    $pdoBoot = getDB();
    ensureUserColumns($pdoBoot);
    restoreRememberSession($pdoBoot);
} catch (Throwable $e) {
    // Allow static/offline checks to fail gracefully
}

/* ---------- GET endpoints ---------- */
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'me';

    if ($action === 'me') {
        $payload = [
            'logged_in'          => false,
            'csrf_token'         => $csrfToken,
            'captcha_expires_in' => CAPTCHA_TTL_SECONDS,
        ];
        if (!empty($_SESSION['user_id'])) {
            try {
                $user = fetchUserById(getDB(), (int)$_SESSION['user_id']);
                if ($user) {
                    $payload['logged_in'] = true;
                    $payload['user']      = formatUserPayload($user);
                    if (!empty($_SESSION['prompt_pw_update'])) {
                        $payload['show_password_prompt'] = true;
                    }
                }
            } catch (Throwable $e) {}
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

            ensureUserColumns($pdo);
            $aStmt = $pdo->prepare("SELECT id, temp_id, full_abstract_id, full_name, email, institute, abstract_title, abstract_file, presentation_preference, status, reviewer_remarks, created_at
                                    FROM abstracts WHERE user_id = :uid OR LOWER(email) = LOWER(:em) OR LOWER(comm_author_email) = LOWER(:em2) ORDER BY created_at DESC");
            $aStmt->execute([':uid' => $uid, ':em' => $email, ':em2' => $email]);

            $rStmt = $pdo->prepare("SELECT id, reg_temp_id, reg_full_id, full_name, email, institute, fee_category, fee_paid, currency, payment_date, transaction_id, participation_type, publish_journal, abstract_id, status, admin_remarks, created_at
                                    FROM registrations WHERE user_id = :uid OR LOWER(email) = LOWER(:em) ORDER BY created_at DESC");
            $rStmt->execute([':uid' => $uid, ':em' => $email]);

            $revisionOpen = time() <= strtotime('2027-01-30 23:59:59 +0530');
            out([
                'success'          => true,
                'revision_open'    => $revisionOpen,
                'revision_deadline'=> '30 January 2027',
                'abstracts'        => $aStmt->fetchAll(),
                'registrations'    => $rStmt->fetchAll(),
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM portal fetch error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Could not load submissions.'], 500);
        }
    }

    /* 5. Revise / Re-upload Pending Abstract Before Deadline (30 Jan 2027) */
    if ($action === 'revise_abstract') {
        if (empty($_SESSION['user_id'])) {
            out(['success' => false, 'error' => 'Please sign in first.'], 401);
        }
        if (time() > strtotime('2027-01-30 23:59:59 +0530')) {
            out(['success' => false, 'error' => 'The abstract revision window closed on 30 January 2027.'], 403);
        }

        $absId   = (int)($_POST['abstract_id'] ?? 0);
        $newTitle = trim((string)($_POST['abstract_title'] ?? ''));
        $newPref  = trim((string)($_POST['presentation_preference'] ?? ''));
        $uid     = (int)$_SESSION['user_id'];
        $email   = strtolower(trim((string)($_SESSION['user_email'] ?? '')));

        if ($absId <= 0) {
            out(['success' => false, 'error' => 'Invalid abstract selected.'], 400);
        }

        try {
            $pdo = getDB();
            ensureUserColumns($pdo);

            [$okRev, $waitRev] = rateLimitHit($pdo, 'revise_abs_ip', $ip, 10, 3600, 3600);
            if (!$okRev) {
                out(['success' => false, 'error' => 'Too many revision uploads. Please wait ' . formatRetryWait($waitRev) . '.'], 429);
            }

            $q = $pdo->prepare("SELECT id, temp_id, full_abstract_id, full_name, email, abstract_title, abstract_file, presentation_preference, status
                                FROM abstracts
                                WHERE id = :id AND (user_id = :uid OR LOWER(email) = LOWER(:em) OR LOWER(comm_author_email) = LOWER(:em2))
                                LIMIT 1");
            $q->execute([':id' => $absId, ':uid' => $uid, ':em' => $email, ':em2' => $email]);
            $row = $q->fetch();
            if (!$row) {
                out(['success' => false, 'error' => 'Abstract not found under your account.'], 404);
            }
            if (strtolower((string)$row['status']) !== 'pending') {
                out(['success' => false, 'error' => 'Only abstracts with Pending Review status can be revised.'], 400);
            }

            $storedFile = (string)$row['abstract_file'];
            $fileChanged = false;
            if (isset($_FILES['abstract_file']) && $_FILES['abstract_file']['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($_FILES['abstract_file']['error'] !== UPLOAD_ERR_OK) {
                    out(['success' => false, 'error' => 'File upload failed. Please try again.'], 400);
                }
                $file = $_FILES['abstract_file'];
                if ($file['size'] > 10 * 1024 * 1024) {
                    out(['success' => false, 'error' => 'Abstract file must be under 10 MB.'], 400);
                }
                $allowed = [
                    'application/msword' => 'doc',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
                ];
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime  = $finfo->file($file['tmp_name']);
                if (!isset($allowed[$mime])) {
                    out(['success' => false, 'error' => 'Abstract must be a Word document (.doc or .docx).'], 400);
                }
                $sig = @file_get_contents($file['tmp_name'], false, null, 0, 4);
                if ($allowed[$mime] === 'docx' && substr((string)$sig, 0, 2) !== 'PK') {
                    out(['success' => false, 'error' => 'Invalid .docx document file.'], 400);
                }
                if ($allowed[$mime] === 'doc' && $sig !== "\xD0\xCF\x11\xE0") {
                    out(['success' => false, 'error' => 'Invalid .doc document file.'], 400);
                }
                if (!is_dir(ABSTRACT_UPLOAD_DIR) && !mkdir(ABSTRACT_UPLOAD_DIR, 0755, true) && !is_dir(ABSTRACT_UPLOAD_DIR)) {
                    out(['success' => false, 'error' => 'Could not store uploaded revision.'], 500);
                }
                $baseName = preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$row['temp_id']);
                $nextFile = $baseName . '_rev_' . date('YmdHis') . '.' . $allowed[$mime];
                if (!move_uploaded_file($file['tmp_name'], ABSTRACT_UPLOAD_DIR . $nextFile)) {
                    out(['success' => false, 'error' => 'Could not store uploaded revision.'], 500);
                }
                if ($storedFile !== '' && $storedFile !== $nextFile && is_file(ABSTRACT_UPLOAD_DIR . basename($storedFile))) {
                    @unlink(ABSTRACT_UPLOAD_DIR . basename($storedFile));
                }
                $storedFile  = $nextFile;
                $fileChanged = true;
            }

            $finalTitle = $newTitle !== '' ? $newTitle : (string)$row['abstract_title'];
            $allowedPrefs = ['Oral presentation', 'Poster presentation', 'Either'];
            $finalPref  = in_array($newPref, $allowedPrefs, true) ? $newPref : (string)$row['presentation_preference'];

            if (!$fileChanged && $finalTitle === (string)$row['abstract_title'] && $finalPref === (string)$row['presentation_preference']) {
                out(['success' => false, 'error' => 'Please upload a revised .doc/.docx file or update your title/preference.'], 400);
            }

            $upd = $pdo->prepare("UPDATE abstracts SET abstract_title = :t, presentation_preference = :p, abstract_file = :f WHERE id = :id");
            $upd->execute([':t' => $finalTitle, ':p' => $finalPref, ':f' => $storedFile, ':id' => $absId]);

            $aidLabel = $row['full_abstract_id'] ?: $row['temp_id'];
            $subject  = '[' . CONF_NAME . "] Abstract Revision Saved — $aidLabel";
            $inner = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Dear <strong>' . htmlspecialchars((string)$row['full_name'], ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
                   . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#24292f;">Your revised abstract for <strong>' . CONF_NAME . '</strong> has been saved prior to the 30 January 2027 deadline.</p>'
                   . '<div style="background:#f6f8fa;border:1px solid #d0d7de;border-radius:6px;padding:14px 16px;margin:16px 0;font-size:13px;line-height:1.7;">'
                   . '<strong>Abstract ID:</strong> ' . htmlspecialchars((string)$aidLabel, ENT_QUOTES, 'UTF-8') . '<br>'
                   . '<strong>Title:</strong> ' . htmlspecialchars($finalTitle, ENT_QUOTES, 'UTF-8') . '<br>'
                   . '<strong>Presentation:</strong> ' . htmlspecialchars($finalPref, ENT_QUOTES, 'UTF-8') . '<br>'
                   . '<strong>Document Updated:</strong> ' . ($fileChanged ? 'Yes (new Word file uploaded)' : 'No (metadata updated)') . '</div>';
            sendConferenceMail((string)$row['email'], $subject, buildModernEmailHtml('Abstract Revision Received', $inner), '', true);

            out(['success' => true, 'message' => "Revision saved for $aidLabel!"]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM revise_abstract error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Server error while saving revision.'], 500);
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
        try { revokeRememberSession(getDB()); } catch (Throwable $e) {}
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email'], $_SESSION['prompt_pw_update']);
        session_regenerate_id(true);
        out(['success' => true, 'refresh_captcha' => true]);
    }

    if ($action === 'dismiss_pw_prompt') {
        unset($_SESSION['prompt_pw_update']);
        out(['success' => true]);
    }

    /* --- Send Registration Email OTP (Dark Digit-Tile Style + Gmail Native Detection) --- */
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

        // Prevent duplicate accounts right before sending OTP (saves SMTP quota & gives instant feedback)
        try {
            $pdoChk = getDB();
            $dup = $pdoChk->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $dup->execute([':em' => $email]);
            if ($dup->fetch()) {
                out(['success' => false, 'error' => 'An account with this e-mail already exists. Please sign in instead.'], 409);
            }
        } catch (Throwable $ex) {
            error_log('ICNHAEM send_otp dup check error: ' . $ex->getMessage());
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

        $subject = '[' . CONF_NAME . '] Your verification code: ' . $otp;
        $inner   = '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#24292f;">Enter the 6-digit verification code below to finish creating your <strong>' . CONF_NAME . '</strong> Participant Portal account:</p>'
                 . buildOtpCardHtml($otp, 'Code requested', getPortalBaseUrl(), 'Open Portal')
                 . '<p style="margin:0 0 10px;font-size:13px;line-height:1.6;color:#57606a;">This code expires in <strong>10 minutes</strong> and can only be used once.</p>'
                 . '<p style="margin:0;font-size:13px;line-height:1.6;color:#57606a;">If you did not request this code, you can safely ignore this email.</p>';

        $sent = sendConferenceMail($email, $subject, buildModernEmailHtml('Verify your email address', $inner), '', true);
        if (!$sent) {
            out(['success' => false, 'error' => 'Could not send OTP email. Check Hostinger SMTP settings in config.local.php.'], 500);
        }
        out(['success' => true, 'message' => 'A 6-digit verification code has been sent to ' . $email . '.']);
    }

    /* --- Forgot Password Option 1: Send Reset Link (Accepts Email OR Abstract ID) --- */
    if ($action === 'forgot_send_link') {
        $identifier = trim((string)($_POST['email'] ?? $_POST['identifier'] ?? ''));
        if ($identifier === '') {
            out(['success' => false, 'error' => 'Please enter your registered e-mail address or Abstract ID.'], 400);
        }
        try {
            $pdo = getDB();
            ensurePasswordResetsTable($pdo);

            [$okIp, $waitIp] = rateLimitHit($pdo, 'forgot_ip', $ip, 5, 900, 900);
            if (!$okIp) {
                out(['success' => false, 'error' => 'Too many recovery requests from your network. Please wait ' . formatRetryWait($waitIp) . '.'], 429);
            }
            [$okId, $waitId] = rateLimitHit($pdo, 'forgot_em', strtolower($identifier), 3, 900, 900);
            if (!$okId) {
                out(['success' => false, 'error' => 'Too many recovery requests for this account. Please wait ' . formatRetryWait($waitId) . '.'], 429);
            }

            $genericMsg = 'If an account exists for that e-mail or Abstract ID, a password reset link has been sent to the registered inbox.';
            $user = resolveUserByIdentifier($pdo, $identifier);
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

            sendConferenceMail($user['email'], $subject, buildModernEmailHtml('Reset your password', $inner), '', true);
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
            ensureUserColumns($pdo);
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

            $user = fetchUserById($pdo, (int)$row['user_id']);
            if (!$user) {
                out(['success' => false, 'error' => 'Account no longer exists.'], 404);
            }

            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $upd  = $pdo->prepare("UPDATE users SET password_hash = :ph, has_password = 1 WHERE id = :uid");
            $upd->execute([':ph' => $hash, ':uid' => (int)$user['id']]);

            $mark = $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = :uid AND type = 'reset_link' AND used_at IS NULL");
            $mark->execute([':uid' => (int)$user['id']]);

            revokeAllUserSessions($pdo, (int)$user['id']);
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

    /* --- Send One-Time Sign-In Code (Works for Direct OTP Sign-In AND Forgot Password; Email OR Abstract ID) --- */
    if ($action === 'forgot_send_code' || $action === 'send_login_code') {
        $identifier = trim((string)($_POST['identifier'] ?? $_POST['email'] ?? ''));
        if ($identifier === '') {
            out(['success' => false, 'error' => 'Please enter your registered e-mail address or Abstract ID.'], 400);
        }
        try {
            $pdo = getDB();
            ensurePasswordResetsTable($pdo);

            [$okIp, $waitIp] = rateLimitHit($pdo, 'forgot_ip', $ip, 5, 900, 900);
            if (!$okIp) {
                out(['success' => false, 'error' => 'Too many code requests from your network. Please wait ' . formatRetryWait($waitIp) . '.'], 429);
            }
            [$okId, $waitId] = rateLimitHit($pdo, 'forgot_em', strtolower($identifier), 3, 900, 900);
            if (!$okId) {
                out(['success' => false, 'error' => 'Too many code requests for this account. Please wait ' . formatRetryWait($waitId) . '.'], 429);
            }

            $genericMsg = 'If an account exists for that e-mail or Abstract ID, a 6-digit sign-in code has been sent to the registered inbox.';
            $user = resolveUserByIdentifier($pdo, $identifier);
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

            $quickUrl = getPortalBaseUrl() . '?signin_code=' . urlencode($otp) . '&email=' . urlencode($user['email']);
            $safeName = htmlspecialchars(preg_replace('/[\r\n]+/', ' ', $user['full_name']), ENT_QUOTES, 'UTF-8');
            $subject  = '[' . CONF_NAME . '] Your sign-in code: ' . $otp;
            $inner    = '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#24292f;">Hello <strong>' . $safeName . '</strong>,</p>'
                      . '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#24292f;">Use the 6-digit code below (or tap the button) to sign in to your <strong>' . CONF_NAME . '</strong> Participant Portal account:</p>'
                      . buildOtpCardHtml($otp, 'Code requested', $quickUrl, 'Verify & Sign In')
                      . '<p style="margin:0 0 10px;font-size:13px;line-height:1.6;color:#57606a;">This code expires in <strong>10 minutes</strong> and locks after 5 failed attempts.</p>'
                      . '<p style="margin:0;font-size:13px;line-height:1.6;color:#57606a;">If you did not request this code, you can safely ignore this email.</p>';

            sendConferenceMail($user['email'], $subject, buildModernEmailHtml('Your Sign-In Code', $inner), '', true);
            out(['success' => true, 'message' => $genericMsg]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM send_login_code error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Server error while sending sign-in code.'], 500);
        }
    }

    /* --- Verify 6-Digit Sign-In Code (Accepts Email OR Abstract ID; 5-Attempt Cap) --- */
    if ($action === 'login_with_code') {
        $identifier = trim((string)($_POST['identifier'] ?? $_POST['email'] ?? ''));
        $code       = trim((string)($_POST['code'] ?? ''));
        $fromForgot = ($_POST['from_forgot'] ?? '0') === '1';

        if ($identifier === '') {
            out(['success' => false, 'error' => 'Please enter your registered e-mail address or Abstract ID.'], 400);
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

            $user = resolveUserByIdentifier($pdo, $identifier);
            if (!$user) {
                out(['success' => false, 'error' => 'Invalid or expired sign-in code. Please request a new code.'], 401);
            }

            $q = $pdo->prepare("SELECT id, user_id, token_hash, attempts FROM password_resets
                                WHERE user_id = :uid AND type = 'login_otp'
                                  AND used_at IS NULL AND expires_at >= NOW()
                                ORDER BY id DESC LIMIT 1");
            $q->execute([':uid' => (int)$user['id']]);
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

            $mark = $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = :uid AND type = 'login_otp' AND used_at IS NULL");
            $mark->execute([':uid' => (int)$user['id']]);

            rateLimitClear($pdo, 'login_ip_em', $ip . '|' . $user['email']);

            // Show the "Update Password / Later" pop-up ONLY when signing in from Forgot Password for a password-mode account
            $shouldPromptPw = $fromForgot && (($user['auth_method'] ?? 'password') === 'password');
            establishAuthenticatedSession($pdo, $user, $shouldPromptPw);

            out([
                'success'              => true,
                'show_password_prompt' => $shouldPromptPw,
                'user'                 => formatUserPayload($user),
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM login_with_code error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Server error during code sign in.'], 500);
        }
    }

    /* --- Password Sign In (Accepts Email OR Abstract ID + Image Captcha + DB Lockout) --- */
    if ($action === 'login') {
        $identifier = trim((string)($_POST['identifier'] ?? $_POST['email'] ?? ''));
        $pass       = (string)($_POST['password'] ?? '');
        $captcha    = trim((string)($_POST['captcha'] ?? ''));

        try {
            $pdo = getDB();
            [$blkIp, $waitIp] = rateLimitIsBlocked($pdo, 'login_ip', $ip);
            if ($blkIp) {
                out(['success' => false, 'refresh_captcha' => true, 'error' => 'Too many failed sign-in attempts. Please wait ' . formatRetryWait($waitIp) . '.'], 429);
            }
            if ($identifier !== '') {
                [$blkPair, $waitPair] = rateLimitIsBlocked($pdo, 'login_ip_em', $ip . '|' . strtolower($identifier));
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
        if ($identifier === '' || $pass === '') {
            out(['success' => false, 'refresh_captcha' => true, 'error' => 'E-mail/Abstract ID and password are required.'], 400);
        }

        try {
            $pdo  = getDB();
            $user = resolveUserByIdentifier($pdo, $identifier);
            if (!$user) {
                rateLimitHit($pdo, 'login_ip', $ip, 15, 900, 900);
                rateLimitHit($pdo, 'login_ip_em', $ip . '|' . strtolower($identifier), 5, 900, 900);
                out(['success' => false, 'refresh_captcha' => true, 'error' => 'Invalid e-mail/Abstract ID or password.'], 401);
            }

            if ((int)($user['has_password'] ?? 1) === 0) {
                out(['success' => false, 'refresh_captcha' => true, 'error' => 'This account is set to One-Time E-mail Code sign-in (no password set). Switch to "One-Time Code" above to sign in.'], 400);
            }

            if (!password_verify($pass, $user['password_hash'])) {
                rateLimitHit($pdo, 'login_ip', $ip, 15, 900, 900);
                rateLimitHit($pdo, 'login_ip_em', $ip . '|' . strtolower($identifier), 5, 900, 900);
                rateLimitHit($pdo, 'login_ip_em', $ip . '|' . strtolower($user['email']), 5, 900, 900);
                out(['success' => false, 'refresh_captcha' => true, 'error' => 'Invalid e-mail/Abstract ID or password.'], 401);
            }

            rateLimitClear($pdo, 'login_ip_em', $ip . '|' . strtolower($identifier));
            rateLimitClear($pdo, 'login_ip_em', $ip . '|' . strtolower($user['email']));
            establishAuthenticatedSession($pdo, $user, false);

            out([
                'success' => true,
                'user'    => formatUserPayload($user),
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM login error: ' . $ex->getMessage());
            out(['success' => false, 'refresh_captcha' => true, 'error' => 'Server error during sign in.'], 500);
        }
    }

    /* --- Account Creation (With Radio Choice: Password vs One-Time E-mail Code + Image Captcha + OTP) --- */
    if ($action === 'register') {
        $name       = trim($_POST['full_name'] ?? '');
        $email      = strtolower(trim($_POST['email'] ?? ''));
        $authMethod = ($_POST['auth_method'] ?? 'password') === 'otp' ? 'otp' : 'password';
        $pass       = (string)($_POST['password'] ?? '');
        $otp        = trim((string)($_POST['otp'] ?? ''));
        $captcha    = trim((string)($_POST['captcha'] ?? ''));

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
        if ($authMethod === 'password' && !isStrongPassword($pass)) {
            out(['success' => false, 'refresh_captcha' => true, 'error' => 'Password must be at least 8 characters and include uppercase, lowercase, a number, and a special character.'], 400);
        }

        // Verify Email OTP (5-attempt cap)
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
            $pdo = getDB();
            ensureUserColumns($pdo);

            $check = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $check->execute([':em' => $email]);
            if ($check->fetch()) {
                out(['success' => false, 'refresh_captcha' => true, 'error' => 'An account with this e-mail already exists. Please sign in.'], 409);
            }

            $hasPassword = ($authMethod === 'password') ? 1 : 0;
            $hash = ($hasPassword === 1)
                ? password_hash($pass, PASSWORD_DEFAULT)
                : password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

            $ins = $pdo->prepare("INSERT INTO users (full_name, email, password_hash, auth_method, has_password) VALUES (:n, :e, :p, :am, :hp)");
            $ins->execute([':n' => $name, ':e' => $email, ':p' => $hash, ':am' => $authMethod, ':hp' => $hasPassword]);
            $uid = (int)$pdo->lastInsertId();

            unset($_SESSION['reg_otp']);
            $newUser = [
                'id'           => $uid,
                'full_name'    => $name,
                'email'        => $email,
                'auth_method'  => $authMethod,
                'has_password' => $hasPassword,
            ];
            establishAuthenticatedSession($pdo, $newUser, false);
            sendAccountCreatedMail($name, $email, $authMethod);

            out([
                'success' => true,
                'user'    => formatUserPayload($newUser),
            ]);
        } catch (PDOException $pex) {
            if ((string)$pex->getCode() === '23000') {
                out(['success' => false, 'refresh_captcha' => true, 'error' => 'An account with this e-mail already exists. Please sign in.'], 409);
            }
            error_log('ICNHAEM register DB error: ' . $pex->getMessage());
            out(['success' => false, 'refresh_captcha' => true, 'error' => 'Server error while creating account.'], 500);
        } catch (Throwable $ex) {
            error_log('ICNHAEM register error: ' . $ex->getMessage());
            out(['success' => false, 'refresh_captcha' => true, 'error' => 'Server error while creating account.'], 500);
        }
    }

    /* --- Authenticated Account Settings Actions --- */

    /* 1. Update Login Preference (Password vs One-Time E-mail Code) */
    if ($action === 'update_auth_preference') {
        if (empty($_SESSION['user_id'])) {
            out(['success' => false, 'error' => 'Please sign in first.'], 401);
        }
        $pref    = ($_POST['auth_method'] ?? 'password') === 'otp' ? 'otp' : 'password';
        $pass    = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        try {
            $pdo  = getDB();
            $user = fetchUserById($pdo, (int)$_SESSION['user_id']);
            if (!$user) out(['success' => false, 'error' => 'Account not found.'], 404);

            if ($pref === 'password' && (int)$user['has_password'] === 0) {
                if (!isStrongPassword($pass)) {
                    out(['success' => false, 'error' => 'To switch to Password login, please set a strong password (8+ chars, upper, lower, number, special).'], 400);
                }
                if (!hash_equals($pass, $confirm)) {
                    out(['success' => false, 'error' => 'Passwords do not match.'], 400);
                }
                $hash = password_hash($pass, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET auth_method = 'password', has_password = 1, password_hash = :ph WHERE id = :uid")
                    ->execute([':ph' => $hash, ':uid' => (int)$user['id']]);
                sendPasswordUpdatedMail($user['full_name'], $user['email']);
            } else {
                $pdo->prepare("UPDATE users SET auth_method = :am WHERE id = :uid")
                    ->execute([':am' => $pref, ':uid' => (int)$user['id']]);
            }

            $fresh = fetchUserById($pdo, (int)$user['id']);
            $label = ($pref === 'otp') ? 'One-Time E-mail Code' : 'Password';
            out([
                'success' => true,
                'message' => "Preferred sign-in method updated to $label.",
                'user'    => formatUserPayload($fresh),
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM update_auth_preference error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Could not update preference.'], 500);
        }
    }

    /* 2. Change Password (from Dashboard Account Settings OR Post-Code-Login Modal) */
    if ($action === 'update_password' || $action === 'change_password') {
        if (empty($_SESSION['user_id'])) {
            out(['success' => false, 'error' => 'Please sign in first to update your password.'], 401);
        }
        $current = (string)($_POST['current_password'] ?? '');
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
            $user = fetchUserById($pdo, (int)$_SESSION['user_id']);
            if (!$user) out(['success' => false, 'error' => 'Account not found.'], 404);

            // Require current password verification when changing from Account Settings (if they already have one)
            if ($action === 'change_password' && (int)$user['has_password'] === 1) {
                if ($current === '' || !password_verify($current, $user['password_hash'])) {
                    out(['success' => false, 'error' => 'Current password is incorrect.'], 401);
                }
            }

            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password_hash = :ph, has_password = 1 WHERE id = :uid")
                ->execute([':ph' => $hash, ':uid' => (int)$user['id']]);

            unset($_SESSION['prompt_pw_update']);
            // Revoke old remembered sessions on other devices, keep current browser signed in
            revokeAllUserSessions($pdo, (int)$user['id']);
            createRememberSession($pdo, (int)$user['id']);
            sendPasswordUpdatedMail($user['full_name'], $user['email']);

            $fresh = fetchUserById($pdo, (int)$user['id']);
            out([
                'success' => true,
                'message' => 'Your password has been updated successfully!',
                'user'    => formatUserPayload($fresh),
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM change_password error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Could not update password. Please try again.'], 500);
        }
    }

    /* 3. Change E-mail Step 1: Send Verification OTP to New E-mail */
    if ($action === 'send_change_email_otp') {
        if (empty($_SESSION['user_id'])) {
            out(['success' => false, 'error' => 'Please sign in first.'], 401);
        }
        $newEmail = strtolower(trim($_POST['new_email'] ?? ''));
        if ($newEmail === '' || !filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            out(['success' => false, 'error' => 'Please enter a valid new e-mail address.'], 400);
        }
        if ($newEmail === strtolower((string)($_SESSION['user_email'] ?? ''))) {
            out(['success' => false, 'error' => 'That is already your current e-mail address.'], 400);
        }

        try {
            $pdo = getDB();
            [$okIp, $waitIp] = rateLimitHit($pdo, 'chg_email_ip', $ip, 5, 900, 900);
            if (!$okIp) {
                out(['success' => false, 'error' => 'Too many e-mail change requests. Please wait ' . formatRetryWait($waitIp) . '.'], 429);
            }
            $chk = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $chk->execute([':em' => $newEmail]);
            if ($chk->fetch()) {
                out(['success' => false, 'error' => 'That e-mail address is already linked to another account.'], 409);
            }

            $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $_SESSION['email_change_otp'] = [
                'user_id'   => (int)$_SESSION['user_id'],
                'new_email' => $newEmail,
                'code'      => $otp,
                'attempts'  => 0,
                'expires'   => time() + 600,
            ];

            $subject = '[' . CONF_NAME . '] Confirm your new email address: ' . $otp;
            $inner   = '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#24292f;">Enter the 6-digit code below inside your <strong>' . CONF_NAME . '</strong> Account Settings to confirm changing your e-mail address to <strong>' . htmlspecialchars($newEmail, ENT_QUOTES, 'UTF-8') . '</strong>:</p>'
                     . buildOtpCardHtml($otp, 'Code requested', getPortalBaseUrl(), 'Open Portal')
                     . '<p style="margin:0;font-size:13px;line-height:1.6;color:#57606a;">This code expires in <strong>10 minutes</strong>. If you did not request this change, ignore this email.</p>';

            $sent = sendConferenceMail($newEmail, $subject, buildModernEmailHtml('Confirm New E-mail Address', $inner), '', true);
            if (!$sent) {
                out(['success' => false, 'error' => 'Could not send verification code. Check Hostinger SMTP settings.'], 500);
            }
            out(['success' => true, 'message' => 'A 6-digit verification code has been sent to ' . $newEmail . '.']);
        } catch (Throwable $ex) {
            error_log('ICNHAEM send_change_email_otp error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Server error while sending code.'], 500);
        }
    }

    /* 4. Change E-mail Step 2: Verify OTP & Update Account E-mail */
    if ($action === 'verify_change_email') {
        if (empty($_SESSION['user_id'])) {
            out(['success' => false, 'error' => 'Please sign in first.'], 401);
        }
        $newEmail = strtolower(trim($_POST['new_email'] ?? ''));
        $otp      = trim((string)($_POST['otp'] ?? ''));
        $uid      = (int)$_SESSION['user_id'];

        $saved = $_SESSION['email_change_otp'] ?? null;
        if (!$saved || (int)$saved['user_id'] !== $uid || $saved['new_email'] !== $newEmail || time() > (int)$saved['expires']) {
            out(['success' => false, 'error' => 'Invalid or expired verification code. Please click "Send OTP" again.'], 400);
        }
        if (!hash_equals((string)$saved['code'], $otp)) {
            $_SESSION['email_change_otp']['attempts'] = (int)($saved['attempts'] ?? 0) + 1;
            if ($_SESSION['email_change_otp']['attempts'] >= 5) {
                unset($_SESSION['email_change_otp']);
                out(['success' => false, 'error' => 'Too many wrong attempts. Please request a fresh code.'], 400);
            }
            $left = 5 - $_SESSION['email_change_otp']['attempts'];
            out(['success' => false, 'error' => "Incorrect verification code. $left attempt(s) remaining."], 400);
        }

        try {
            $pdo  = getDB();
            $user = fetchUserById($pdo, $uid);
            if (!$user) out(['success' => false, 'error' => 'Account not found.'], 404);
            $oldEmail = $user['email'];

            $chk = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) AND id <> :uid LIMIT 1");
            $chk->execute([':em' => $newEmail, ':uid' => $uid]);
            if ($chk->fetch()) {
                out(['success' => false, 'error' => 'That e-mail address is already in use.'], 409);
            }

            $pdo->prepare("UPDATE users SET email = :em WHERE id = :uid")->execute([':em' => $newEmail, ':uid' => $uid]);
            // Keep existing submissions and device notifications synced
            $pdo->prepare("UPDATE abstracts SET email = :em WHERE user_id = :uid")->execute([':em' => $newEmail, ':uid' => $uid]);
            $pdo->prepare("UPDATE registrations SET email = :em WHERE user_id = :uid")->execute([':em' => $newEmail, ':uid' => $uid]);
            autoLinkSubmissions($pdo, $uid, $newEmail);

            unset($_SESSION['email_change_otp']);
            $_SESSION['user_email'] = $newEmail;
            registerDeviceToken($pdo, $newEmail, $uid);
            sendEmailChangedNotice($user['full_name'], $oldEmail, $newEmail);

            $fresh = fetchUserById($pdo, $uid);
            out([
                'success' => true,
                'message' => 'Your e-mail address has been updated to ' . $newEmail . '.',
                'user'    => formatUserPayload($fresh),
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM verify_change_email error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Could not update e-mail address.'], 500);
        }
    }

    out(['success' => false, 'error' => 'Invalid action.'], 400);
}
