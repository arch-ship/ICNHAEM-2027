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

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['csrf'])) {
    echo json_encode(['csrf_token' => $_SESSION['csrf_token']]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
    exit;
}

$postedToken = $_POST['csrf_token'] ?? '';
if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $postedToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid or expired session. Please refresh the page.']);
    exit;
}
if (!empty($_POST['website'])) {
    echo json_encode(['success' => true, 'ticket_id' => 'ICNHAEM-TKT-0000']);
    exit;
}
$now = time();
if (!empty($_SESSION['last_support']) && ($now - $_SESSION['last_support']) < 30) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Please wait 30 seconds before raising another ticket.']);
    exit;
}

$name    = trim($_POST['name'] ?? '');
$email   = trim($_POST['email'] ?? '');
$subject = trim($_POST['subject'] ?? 'General enquiry');
$message = trim($_POST['message'] ?? '');

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $message === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Please fill in your name, a valid e-mail, and your message.']);
    exit;
}

$ticketId = 'ICNHAEM-TKT-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

try {
    $pdo = getDB();
    $stmt = $pdo->prepare("INSERT INTO support_tickets (ticket_id, full_name, email, subject, message) VALUES (:tid, :n, :e, :s, :m)");
    $stmt->execute([':tid' => $ticketId, ':n' => $name, ':e' => $email, ':s' => $subject, ':m' => $message]);
} catch (Throwable $ex) {
    // Even if support_tickets table hasn't been imported yet, still send the support emails
    error_log('ICNHAEM support DB note: ' . $ex->getMessage());
}

$safeName = preg_replace('/[\r\n]+/', ' ', $name);

// Email to Conference Organizing Committee
$adminSubject = CONF_NAME . " Support Ticket [$ticketId] - $subject";
$adminBody    = "NEW SUPPORT TICKET — " . CONF_NAME . "\n\n"
              . "Ticket ID: $ticketId\n"
              . "Name:      $safeName\n"
              . "E-mail:    $email\n"
              . "Subject:   $subject\n"
              . "Submitted: " . date('Y-m-d H:i:s') . "\n\n"
              . "Message:\n$message\n";
sendConferenceMail(SITE_EMAIL, $adminSubject, $adminBody, $email);

// Confirmation Email to User
$userSubject = CONF_NAME . ": Support Ticket Raised [$ticketId]";
$userBody    = "Dear $safeName,\n\n"
             . "We have received your support request for " . CONF_NAME . ".\n\n"
             . "Ticket ID: $ticketId\n"
             . "Subject:   $subject\n\n"
             . "Our organizing team will review your query and get back to you shortly. Please quote your Ticket ID in any follow-up correspondence.\n\n"
             . "Best regards,\n" . CONF_NAME . " Support Desk\n" . SITE_EMAIL . "\n";
sendConferenceMail($email, $userSubject, $userBody);

$_SESSION['last_support'] = $now;
echo json_encode(['success' => true, 'ticket_id' => $ticketId]);
