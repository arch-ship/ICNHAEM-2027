<?php
require_once __DIR__ . '/config.php';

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

/** Auto-link any guest submissions matching this email to the user account. */
function autoLinkSubmissions(PDO $pdo, int $userId, string $email): void
{
    $stmt1 = $pdo->prepare("UPDATE abstracts SET user_id = :uid WHERE user_id IS NULL AND LOWER(email) = LOWER(:em)");
    $stmt1->execute([':uid' => $userId, ':em' => $email]);

    $stmt2 = $pdo->prepare("UPDATE registrations SET user_id = :uid WHERE user_id IS NULL AND LOWER(email) = LOWER(:em)");
    $stmt2->execute([':uid' => $userId, ':em' => $email]);
}

$action = $_REQUEST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'me') {
        $loggedIn = !empty($_SESSION['user_id']);
        out([
            'logged_in'  => $loggedIn,
            'csrf_token' => $csrfToken,
            'user'       => $loggedIn ? [
                'id'        => (int)$_SESSION['user_id'],
                'full_name' => (string)($_SESSION['user_name'] ?? ''),
                'email'     => (string)($_SESSION['user_email'] ?? ''),
            ] : null,
        ]);
    }

    if ($action === 'submissions') {
        if (empty($_SESSION['user_id'])) {
            out(['success' => false, 'error' => 'Please sign in first.'], 401);
        }
        try {
            $pdo = getDB();
            $uid = (int)$_SESSION['user_id'];
            $email = (string)$_SESSION['user_email'];

            // Ensure any recent guest submissions with the same email are linked
            autoLinkSubmissions($pdo, $uid, $email);

            $aStmt = $pdo->prepare("SELECT temp_id, full_abstract_id, abstract_title, presentation_preference, status, created_at
                                    FROM abstracts
                                    WHERE user_id = :uid OR LOWER(email) = LOWER(:em)
                                    ORDER BY created_at DESC");
            $aStmt->execute([':uid' => $uid, ':em' => $email]);

            $rStmt = $pdo->prepare("SELECT reg_temp_id, reg_full_id, participation_type, fee_category, fee_paid, currency, transaction_id, status, created_at
                                    FROM registrations
                                    WHERE user_id = :uid OR LOWER(email) = LOWER(:em)
                                    ORDER BY created_at DESC");
            $rStmt->execute([':uid' => $uid, ':em' => $email]);

            out([
                'success'       => true,
                'abstracts'     => $aStmt->fetchAll(),
                'registrations' => $rStmt->fetchAll(),
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM portal fetch error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Unable to load submissions right now.'], 500);
        }
    }

    out(['success' => false, 'error' => 'Unknown action.'], 400);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $postedToken)) {
        out(['success' => false, 'error' => 'Session expired. Please refresh and try again.'], 403);
    }

    if ($action === 'logout') {
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email']);
        out(['success' => true]);
    }

    if ($action === 'register') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($fullName === '') out(['success' => false, 'error' => 'Full name is required.'], 400);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) out(['success' => false, 'error' => 'Valid e-mail address is required.'], 400);
        if (strlen($password) < 6) out(['success' => false, 'error' => 'Password must be at least 6 characters.'], 400);

        try {
            $pdo = getDB();
            $check = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $check->execute([':em' => $email]);
            if ($check->fetch()) {
                out(['success' => false, 'error' => 'An account with this e-mail already exists. Please sign in instead.'], 409);
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $pdo->prepare("INSERT INTO users (full_name, email, password_hash) VALUES (:fn, :em, :pw)");
            $ins->execute([':fn' => $fullName, ':em' => $email, ':pw' => $hash]);
            $userId = (int)$pdo->lastInsertId();

            autoLinkSubmissions($pdo, $userId, $email);

            session_regenerate_id(true);
            $_SESSION['user_id']    = $userId;
            $_SESSION['user_name']  = $fullName;
            $_SESSION['user_email'] = $email;

            out([
                'success' => true,
                'user'    => ['id' => $userId, 'full_name' => $fullName, 'email' => $email],
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM register error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Could not create account. Please try again later.'], 500);
        }
    }

    if ($action === 'login') {
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            out(['success' => false, 'error' => 'E-mail and password are required.'], 400);
        }

        try {
            $pdo = getDB();
            $stmt = $pdo->prepare("SELECT id, full_name, email, password_hash FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $stmt->execute([':em' => $email]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password_hash'])) {
                out(['success' => false, 'error' => 'Invalid e-mail or password.'], 401);
            }

            autoLinkSubmissions($pdo, (int)$user['id'], $user['email']);

            session_regenerate_id(true);
            $_SESSION['user_id']    = (int)$user['id'];
            $_SESSION['user_name']  = $user['full_name'];
            $_SESSION['user_email'] = $user['email'];

            out([
                'success' => true,
                'user'    => ['id' => (int)$user['id'], 'full_name' => $user['full_name'], 'email' => $user['email']],
            ]);
        } catch (Throwable $ex) {
            error_log('ICNHAEM login error: ' . $ex->getMessage());
            out(['success' => false, 'error' => 'Sign in failed. Please try again later.'], 500);
        }
    }

    out(['success' => false, 'error' => 'Invalid request.'], 400);
}
