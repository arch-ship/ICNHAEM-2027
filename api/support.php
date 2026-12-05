<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/mailer.php';

sendSecurityHeaders(true);
$csrfToken = startSecureSession('Lax', 3600);
$ip = getClientIp();

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['csrf'])) {
    echo json_encode(['csrf_token' => $csrfToken]);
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

$name    = trim($_POST['name'] ?? '');
$email   = strtolower(trim($_POST['email'] ?? ''));
$subject = trim($_POST['subject'] ?? 'General enquiry');
$message = trim($_POST['message'] ?? '');

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $message === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Please fill in your name, a valid e-mail, and your message.']);
    exit;
}
if (strlen($message) > 5000) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Message is too long (maximum 5,000 characters).']);
    exit;
}

try {
    $pdo = getDB();
    [$okIp, $waitIp] = rateLimitHit($pdo, 'support_ip', $ip, 5, 1800, 1800);
    if (!$okIp) {
        http_response_code(429);
        echo json_encode(['success' => false, 'error' => 'Too many support requests from your network. Please wait ' . formatRetryWait($waitIp) . '.']);
        exit;
    }
    [$okEm, $waitEm] = rateLimitHit($pdo, 'support_em', $email, 3, 1800, 1800);
    if (!$okEm) {
        http_response_code(429);
        echo json_encode(['success' => false, 'error' => 'Too many support requests for this e-mail. Please wait ' . formatRetryWait($waitEm) . '.']);
        exit;
    }
} catch (Throwable $ex) {
    error_log('ICNHAEM support rl error: ' . $ex->getMessage());
}

$ticketId = 'ICNHAEM-TKT-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

try {
    $pdo = getDB();
    $stmt = $pdo->prepare("INSERT INTO support_tickets (ticket_id, full_name, email, subject, message) VALUES (:tid, :n, :e, :s, :m)");
    $stmt->execute([':tid' => $ticketId, ':n' => $name, ':e' => $email, ':s' => $subject, ':m' => $message]);
} catch (Throwable $ex) {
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

// Modern HTML Confirmation Email to User
$userSubject = '[' . CONF_NAME . "] Support Ticket Raised ($ticketId)";
$inner = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Dear <strong>' . htmlspecialchars($safeName, ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
       . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#24292f;">We have received your support query for <strong>' . CONF_NAME . '</strong>.</p>'
       . '<div style="background:#f6f8fa;border:1px solid #d0d7de;border-radius:6px;padding:14px 16px;margin:16px 0;font-size:13px;line-height:1.7;">'
       . '<strong>Ticket ID:</strong> ' . htmlspecialchars($ticketId, ENT_QUOTES, 'UTF-8') . '<br>'
       . '<strong>Subject:</strong> ' . htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') . '</div>'
       . '<p style="margin:0;font-size:13px;line-height:1.6;color:#57606a;">Our organizing team will review your query and respond shortly. Please mention your Ticket ID in any follow-up email.</p>';
sendConferenceMail($email, $userSubject, buildModernEmailHtml('Support Ticket Received', $inner), '', true);

echo json_encode(['success' => true, 'ticket_id' => $ticketId]);
