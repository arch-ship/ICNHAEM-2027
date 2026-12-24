<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/mailer.php';

sendSecurityHeaders(false);
$csrf    = startSecureSession('Strict', 1800); // 30-min idle timeout for Admin Panel
$isAdmin = !empty($_SESSION['is_admin']);
$loginError = '';
$ip = getClientIp();

/* Handle Admin Logout */
if (isset($_GET['logout'])) {
    unset($_SESSION['is_admin']);
    session_regenerate_id(true);
    header('Location: admin.php');
    exit;
}

/* Handle Admin Login (CSRF + DB Brute-Force Lockout + Image Captcha + Hash-Ready Password Check) */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['admin_action'] ?? '') === 'login') {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    $u = trim((string)($_POST['username'] ?? ''));
    $p = (string)($_POST['password'] ?? '');
    $cap = trim((string)($_POST['captcha'] ?? ''));

    $blocked = false;
    $waitSec = 0;
    try {
        $pdoRl = getDB();
        [$blocked, $waitSec] = rateLimitIsBlocked($pdoRl, 'admin_login_ip', $ip);
    } catch (Throwable $e) {
        // Proceed if DB not yet initialized
    }

    if ($blocked) {
        $loginError = 'Too many failed admin login attempts. Locked for ' . formatRetryWait($waitSec) . '.';
    } elseif (!hash_equals($csrf, $postedCsrf)) {
        $loginError = 'Invalid or expired session. Please refresh and try again.';
    } else {
        [$capOk, $capErr] = verifyImageCaptcha('admin', $cap);
        if (!$capOk) {
            $loginError = $capErr;
        } elseif (hash_equals(ADMIN_USER, $u) && verifyAdminPassword($p)) {
            try { rateLimitClear(getDB(), 'admin_login_ip', $ip); } catch (Throwable $e) {}
            session_regenerate_id(true);
            $_SESSION['is_admin'] = true;
            header('Location: admin.php');
            exit;
        } else {
            try { rateLimitHit(getDB(), 'admin_login_ip', $ip, 5, 900, 900); } catch (Throwable $e) {}
            $loginError = 'Invalid admin username or password.';
        }
    }
}

function ensureSupportTicketsTableAdmin(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS support_tickets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        ticket_id VARCHAR(50) NOT NULL UNIQUE,
        full_name VARCHAR(255) NOT NULL,
        email VARCHAR(255) NOT NULL,
        subject VARCHAR(255) NOT NULL,
        message TEXT NOT NULL,
        status ENUM('open','resolved') NOT NULL DEFAULT 'open',
        resolution_note TEXT DEFAULT NULL,
        closed_at DATETIME DEFAULT NULL,
        INDEX idx_tickets_email (email),
        INDEX idx_tickets_status (status)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    try { $pdo->exec("ALTER TABLE support_tickets ADD COLUMN resolution_note TEXT DEFAULT NULL"); } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE support_tickets ADD COLUMN closed_at DATETIME DEFAULT NULL"); } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE abstracts ADD COLUMN reviewer_remarks TEXT DEFAULT NULL"); } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE registrations ADD COLUMN admin_remarks TEXT DEFAULT NULL"); } catch (Throwable $e) {}
}

/* Protected Admin Actions */
if ($isAdmin) {
    /* Secure file download (uploads/ is blocked publicly via uploads/.htaccess) */
    if (isset($_GET['download'], $_GET['file'])) {
        $type = $_GET['download'];
        $file = basename((string)$_GET['file']);
        $dir = ($type === 'abstract') ? ABSTRACT_UPLOAD_DIR : UPLOAD_DIR;
        $path = $dir . $file;
        if ($file !== '' && is_file($path)) {
            $mime = mime_content_type($path) ?: 'application/octet-stream';
            header('Content-Type: ' . $mime);
            header('Content-Disposition: attachment; filename="' . $file . '"');
            header('Content-Length: ' . filesize($path));
            readfile($path);
            exit;
        }
        http_response_code(404);
        exit('File not found.');
    }

    /* CSV Export */
    if (isset($_GET['export'])) {
        $pdo = getDB();
        $reqExport = (string)$_GET['export'];
        if ($reqExport === 'registrations') {
            $which = 'registrations';
        } elseif ($reqExport === 'tickets') {
            ensureSupportTicketsTableAdmin($pdo);
            $which = 'support_tickets';
        } else {
            $which = 'abstracts';
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="icnhaem2027_' . $which . '_' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w');
        $rows = $pdo->query("SELECT * FROM $which ORDER BY created_at DESC")->fetchAll();
        if ($rows) {
            fputcsv($out, array_keys($rows[0]));
            foreach ($rows as $r) fputcsv($out, $r);
        }
        fclose($out);
        exit;
    }

    /* Bulk ZIP Download of Uploaded Abstracts (All or Accepted Only) */
    if (isset($_GET['export_zip'])) {
        if (!class_exists('ZipArchive')) {
            http_response_code(500);
            exit('PHP ZipArchive extension is not enabled on this server.');
        }
        $pdo = getDB();
        $onlyAccepted = ($_GET['export_zip'] === 'accepted');
        $sql = $onlyAccepted
            ? "SELECT temp_id, full_abstract_id, abstract_file FROM abstracts WHERE status = 'accepted' AND abstract_file IS NOT NULL AND abstract_file <> '' ORDER BY created_at DESC"
            : "SELECT temp_id, full_abstract_id, abstract_file FROM abstracts WHERE abstract_file IS NOT NULL AND abstract_file <> '' ORDER BY created_at DESC";
        $rows = $pdo->query($sql)->fetchAll();

        $tmpZip = tempnam(sys_get_temp_dir(), 'icnhaem_abs_');
        $zip = new ZipArchive();
        if ($zip->open($tmpZip, ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpZip);
            http_response_code(500);
            exit('Could not create ZIP archive.');
        }
        $added = 0;
        foreach ($rows as $r) {
            $fn = basename((string)$r['abstract_file']);
            $fullPath = ABSTRACT_UPLOAD_DIR . $fn;
            if ($fn !== '' && is_file($fullPath)) {
                $prefix = preg_replace('/[^A-Za-z0-9_-]/', '_', (string)($r['full_abstract_id'] ?: $r['temp_id']));
                $ext = pathinfo($fn, PATHINFO_EXTENSION);
                $entryName = $prefix . ($ext ? '.' . $ext : '');
                if ($zip->locateName($entryName) !== false) {
                    $entryName = $prefix . '_' . $fn;
                }
                $zip->addFile($fullPath, $entryName);
                $added++;
            }
        }
        $zip->close();
        if ($added === 0) {
            @unlink($tmpZip);
            header('Location: admin.php?tab=abstracts&msg=no_files');
            exit;
        }
        $zipFilename = 'icnhaem2027_' . ($onlyAccepted ? 'accepted_' : 'all_') . 'abstracts_' . date('Ymd') . '.zip';
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $zipFilename . '"');
        header('Content-Length: ' . filesize($tmpZip));
        readfile($tmpZip);
        @unlink($tmpZip);
        exit;
    }

    /* Bulk Status Update */
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['admin_action'] ?? '') === 'bulk_status') {
        if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
            http_response_code(403);
            exit('Invalid CSRF token');
        }
        $pdo = getDB();
        ensureSupportTicketsTableAdmin($pdo);
        $table  = ($_POST['table'] ?? '') === 'registrations' ? 'registrations' : 'abstracts';
        $status = (string)($_POST['bulk_status_val'] ?? '');
        $ids    = isset($_POST['selected_ids']) && is_array($_POST['selected_ids'])
            ? array_values(array_filter(array_map('intval', $_POST['selected_ids']), fn($v) => $v > 0))
            : [];
        $allowed = ($table === 'abstracts') ? ['pending', 'accepted', 'rejected'] : ['pending', 'confirmed', 'rejected'];
        if ($ids && in_array($status, $allowed, true)) {
            $stmt = $pdo->prepare("UPDATE $table SET status = :st WHERE id = :id");
            foreach ($ids as $rid) {
                $stmt->execute([':st' => $status, ':id' => $rid]);
            }
        }
        header('Location: admin.php?tab=' . $table);
        exit;
    }

    /* Close or Re-open Support Ticket (+ Send Ticket Closed Email) */
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['admin_action'] ?? '', ['close_ticket', 'reopen_ticket'], true)) {
        if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
            http_response_code(403);
            exit('Invalid CSRF token');
        }
        $pdo = getDB();
        ensureSupportTicketsTableAdmin($pdo);
        $tid  = (int)($_POST['id'] ?? 0);
        $note = trim((string)($_POST['resolution_note'] ?? ''));

        if ($tid > 0) {
            if (($_POST['admin_action'] ?? '') === 'close_ticket') {
                $stmt = $pdo->prepare("UPDATE support_tickets SET status = 'resolved', resolution_note = :note, closed_at = NOW() WHERE id = :id");
                $stmt->execute([':note' => $note !== '' ? $note : null, ':id' => $tid]);

                $q = $pdo->prepare("SELECT ticket_id, full_name, email, subject FROM support_tickets WHERE id = :id LIMIT 1");
                $q->execute([':id' => $tid]);
                if ($row = $q->fetch()) {
                    $sub = '[' . CONF_NAME . '] Support Ticket Closed (' . $row['ticket_id'] . ')';
                    $noteBlock = ($note !== '')
                        ? '<br><strong>Resolution Note:</strong><br><span style="color:#24292f;">' . nl2br(htmlspecialchars($note, ENT_QUOTES, 'UTF-8')) . '</span>'
                        : '';
                    $inner = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Dear <strong>' . htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
                           . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#24292f;">Your support ticket for <strong>' . CONF_NAME . '</strong> has been marked as <strong>CLOSED / RESOLVED</strong> by our organizing team.</p>'
                           . '<div style="background:#f6f8fa;border:1px solid #d0d7de;border-radius:6px;padding:14px 16px;margin:16px 0;font-size:13px;line-height:1.7;">'
                           . '<strong>Ticket ID:</strong> ' . htmlspecialchars($row['ticket_id'], ENT_QUOTES, 'UTF-8') . '<br>'
                           . '<strong>Status:</strong> <span style="display:inline-block;background:#ECFDF5;color:#166534;border:1px solid #A7F3D0;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;">CLOSED</span><br>'
                           . '<strong>Subject:</strong> ' . htmlspecialchars($row['subject'], ENT_QUOTES, 'UTF-8')
                           . $noteBlock
                           . '</div>'
                           . '<p style="margin:0;font-size:13px;line-height:1.6;color:#57606a;">If you still need assistance, feel free to reply to ' . htmlspecialchars(SITE_EMAIL, ENT_QUOTES, 'UTF-8') . ' or raise a new ticket on our Contact page.</p>';
                    sendConferenceMail($row['email'], $sub, buildModernEmailHtml('Support Ticket Closed', $inner), '', true);
                }
            } else {
                $pdo->prepare("UPDATE support_tickets SET status = 'open', closed_at = NULL WHERE id = :id")->execute([':id' => $tid]);
            }
        }
        header('Location: admin.php?tab=tickets');
        exit;
    }

    /* Status Update */
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['admin_action'] ?? '') === 'update_status') {
        if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
            http_response_code(403);
            exit('Invalid CSRF token');
        }
        $pdo = getDB();
        $table = ($_POST['table'] ?? '') === 'registrations' ? 'registrations' : 'abstracts';
        $id = (int)($_POST['id'] ?? 0);
        $status = (string)($_POST['status'] ?? '');
        $allowed = ($table === 'abstracts') ? ['pending', 'accepted', 'rejected'] : ['pending', 'confirmed', 'rejected'];
        $officialId = trim((string)($_POST['official_id'] ?? ''));
        $remarks    = trim((string)($_POST['remarks'] ?? ''));
        $sendMail   = ($_POST['notify_email'] ?? '1') === '1';

        if ($id > 0 && in_array($status, $allowed, true)) {
            ensureSupportTicketsTableAdmin($pdo);
            if ($table === 'abstracts') {
                $stmt = $pdo->prepare("UPDATE abstracts SET status = :st, full_abstract_id = :oid, reviewer_remarks = :rem WHERE id = :id");
            } else {
                $stmt = $pdo->prepare("UPDATE registrations SET status = :st, reg_full_id = :oid, admin_remarks = :rem WHERE id = :id");
            }
            $stmt->execute([
                ':st'  => $status,
                ':oid' => $officialId !== '' ? $officialId : null,
                ':rem' => $remarks !== '' ? $remarks : null,
                ':id'  => $id,
            ]);

            $remarksHtml = ($remarks !== '')
                ? '<br><strong>Committee Remarks:</strong> ' . nl2br(htmlspecialchars($remarks, ENT_QUOTES, 'UTF-8'))
                : '';

            if ($sendMail && $table === 'registrations' && $status === 'confirmed') {
                $q = $pdo->prepare("SELECT full_name, email, reg_temp_id, reg_full_id, fee_category, currency, fee_paid FROM registrations WHERE id = :id LIMIT 1");
                $q->execute([':id' => $id]);
                if ($row = $q->fetch()) {
                    $dispId = $row['reg_full_id'] ?: $row['reg_temp_id'];
                    $sub = '[' . CONF_NAME . '] Registration Confirmed - ' . $dispId;
                    $inner = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Dear <strong>' . htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
                           . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#24292f;">Your registration for <strong>' . htmlspecialchars(CONF_FULL_NAME, ENT_QUOTES, 'UTF-8') . ' (' . CONF_NAME . ')</strong> is now <strong>CONFIRMED</strong>.</p>'
                           . '<div style="background:#f6f8fa;border:1px solid #d0d7de;border-radius:6px;padding:14px 16px;margin:16px 0;font-size:13px;line-height:1.7;">'
                           . '<strong>Registration ID:</strong> ' . htmlspecialchars($dispId, ENT_QUOTES, 'UTF-8') . '<br>'
                           . '<strong>Category:</strong> ' . htmlspecialchars($row['fee_category'], ENT_QUOTES, 'UTF-8') . '<br>'
                           . '<strong>Fee Verified:</strong> ' . htmlspecialchars($row['currency'] . ' ' . $row['fee_paid'], ENT_QUOTES, 'UTF-8') . '<br>'
                           . '<strong>Dates:</strong> ' . htmlspecialchars(CONF_DATES, ENT_QUOTES, 'UTF-8') . '<br>'
                           . '<strong>Venue:</strong> ' . htmlspecialchars(CONF_VENUE, ENT_QUOTES, 'UTF-8') . $remarksHtml . '</div>';
                    sendConferenceMail($row['email'], $sub, buildModernEmailHtml('Registration Confirmed', $inner), '', true);
                }
            } elseif ($sendMail && $table === 'abstracts' && $status === 'accepted') {
                $q = $pdo->prepare("SELECT full_name, email, temp_id, full_abstract_id, abstract_title FROM abstracts WHERE id = :id LIMIT 1");
                $q->execute([':id' => $id]);
                if ($row = $q->fetch()) {
                    $dispId = $row['full_abstract_id'] ?: $row['temp_id'];
                    $sub = '[' . CONF_NAME . '] Abstract Accepted - ' . $dispId;
                    $inner = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Dear <strong>' . htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
                           . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#24292f;">Congratulations! Your abstract for <strong>' . CONF_NAME . '</strong> has been <strong>ACCEPTED</strong>.</p>'
                           . '<div style="background:#f6f8fa;border:1px solid #d0d7de;border-radius:6px;padding:14px 16px;margin:16px 0;font-size:13px;line-height:1.7;">'
                           . '<strong>Abstract ID:</strong> ' . htmlspecialchars($dispId, ENT_QUOTES, 'UTF-8') . '<br>'
                           . '<strong>Title:</strong> ' . htmlspecialchars($row['abstract_title'], ENT_QUOTES, 'UTF-8') . $remarksHtml . '</div>'
                           . '<div style="text-align:center;margin:20px 0 8px;">'
                           . '<a href="https://icnhaem2027.com/registration" style="display:inline-block;background:#7A1216;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;padding:10px 22px;border-radius:6px;">Complete Registration</a></div>';
                    sendConferenceMail($row['email'], $sub, buildModernEmailHtml('Abstract Accepted', $inner), '', true);
                }
            } elseif ($sendMail && $table === 'abstracts' && $status === 'rejected') {
                $q = $pdo->prepare("SELECT full_name, email, temp_id, full_abstract_id, abstract_title FROM abstracts WHERE id = :id LIMIT 1");
                $q->execute([':id' => $id]);
                if ($row = $q->fetch()) {
                    $dispId = $row['full_abstract_id'] ?: $row['temp_id'];
                    $sub = '[' . CONF_NAME . '] Abstract Review Update - ' . $dispId;
                    $inner = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Dear <strong>' . htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
                           . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#24292f;">Thank you for submitting your abstract to <strong>' . CONF_NAME . '</strong>. Following peer review by the scientific committee, we regret to inform you that this abstract was <strong>not accepted</strong> for presentation.</p>'
                           . '<div style="background:#f6f8fa;border:1px solid #d0d7de;border-radius:6px;padding:14px 16px;margin:16px 0;font-size:13px;line-height:1.7;">'
                           . '<strong>Abstract ID:</strong> ' . htmlspecialchars($dispId, ENT_QUOTES, 'UTF-8') . '<br>'
                           . '<strong>Title:</strong> ' . htmlspecialchars($row['abstract_title'], ENT_QUOTES, 'UTF-8') . $remarksHtml . '</div>'
                           . '<p style="margin:0;font-size:13px;line-height:1.6;color:#57606a;">You are still welcome to attend the conference as a participant. For any questions, please contact ' . htmlspecialchars(SITE_EMAIL, ENT_QUOTES, 'UTF-8') . '.</p>';
                    sendConferenceMail($row['email'], $sub, buildModernEmailHtml('Abstract Review Update', $inner), '', true);
                }
            } elseif ($sendMail && $table === 'registrations' && $status === 'rejected') {
                $q = $pdo->prepare("SELECT full_name, email, reg_temp_id, reg_full_id, transaction_id FROM registrations WHERE id = :id LIMIT 1");
                $q->execute([':id' => $id]);
                if ($row = $q->fetch()) {
                    $dispId = $row['reg_full_id'] ?: $row['reg_temp_id'];
                    $sub = '[' . CONF_NAME . '] Registration Verification Update - ' . $dispId;
                    $inner = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Dear <strong>' . htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
                           . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#24292f;">We could not verify the payment or supporting proof for your <strong>' . CONF_NAME . '</strong> registration, so it has been marked as <strong>not approved</strong>.</p>'
                           . '<div style="background:#f6f8fa;border:1px solid #d0d7de;border-radius:6px;padding:14px 16px;margin:16px 0;font-size:13px;line-height:1.7;">'
                           . '<strong>Registration ID:</strong> ' . htmlspecialchars($dispId, ENT_QUOTES, 'UTF-8') . '<br>'
                           . '<strong>Transaction ID:</strong> ' . htmlspecialchars($row['transaction_id'], ENT_QUOTES, 'UTF-8') . $remarksHtml . '</div>'
                           . '<p style="margin:0;font-size:13px;line-height:1.6;color:#57606a;">Please re-verify your payment proof or reply to ' . htmlspecialchars(SITE_EMAIL, ENT_QUOTES, 'UTF-8') . ' with the correct receipt so we can assist you.</p>';
                    sendConferenceMail($row['email'], $sub, buildModernEmailHtml('Registration Verification Update', $inner), '', true);
                }
            }
        }
        header('Location: admin.php?tab=' . $table);
        exit;
    }
}

$tabParam  = (string)($_GET['tab'] ?? 'abstracts');
$activeTab = in_array($tabParam, ['abstracts', 'registrations', 'tickets'], true) ? $tabParam : 'abstracts';
$abstracts = [];
$registrations = [];
$tickets = [];
$dbError = '';
if ($isAdmin) {
    try {
        $pdo = getDB();
        ensureSupportTicketsTableAdmin($pdo);
        $abstracts = $pdo->query("SELECT * FROM abstracts ORDER BY created_at DESC")->fetchAll();
        $registrations = $pdo->query("SELECT * FROM registrations ORDER BY created_at DESC")->fetchAll();
        $tickets = $pdo->query("SELECT * FROM support_tickets ORDER BY FIELD(status, 'open', 'resolved'), created_at DESC")->fetchAll();
    } catch (Throwable $ex) {
        $dbError = 'Database connection failed. Please check DB credentials in config.local.php and import schema.sql.';
    }
}
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel | ICNHAEM-2027</title>
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" type="image/svg+xml" href="../assets/images/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Material+Symbols+Rounded:opsz,wght@24,400&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css?v=5.6">
    <link rel="stylesheet" href="../assets/css/forms-portal.css?v=5.6">
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a href="../" class="brand">
            <img src="../assets/images/bhu-emblem.png" alt="BHU Logo" class="brand-logo-full">
        </a>
        <div class="admin-header-actions">
            <a href="../" class="btn btn-ghost btn-small">View Site</a>
            <?php if ($isAdmin): ?>
                <a href="admin.php?logout=1" class="btn btn-primary btn-small">Sign Out</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<?php if (!$isAdmin): ?>
<section class="page-hero">
    <div class="container">
        <div class="page-hero-top">
            <div class="breadcrumb"><a href="../">Home</a><span>/</span>Admin Panel</div>
            <span class="page-conf-tag">ICNHAEM-2027 · Control Desk</span>
        </div>
        <h1>Organizing Committee Control Desk</h1>
        <p>Authorized access for reviewing abstracts, verifying registration payments, exporting CSV reports, and sending acceptance confirmations.</p>
    </div>
</section>
<?php endif; ?>

<main class="section">
    <div class="container">
        <?php if (!$isAdmin): ?>
            <div class="portal-layout">
                <!-- Left Column: Admin Control Desk Overview & Security Details -->
                <div class="portal-info-stack">
                    <div class="panel">
                        <span class="eyebrow">Control Desk Overview</span>
                        <h2 class="panel-title">Manage ICNHAEM-2027 Submissions</h2>
                        <p style="font-size:0.93rem;">Sign in with your Organizing Committee credentials to review incoming abstracts, confirm registration fee receipts, and trigger automated notification e-mails.</p>
                        <div class="portal-feature-grid">
                            <div class="portal-mini-card">
                                <span class="material-symbols-rounded" aria-hidden="true">description</span>
                                <h4>Abstract Review</h4>
                                <p>Download uploaded Word documents and mark abstracts Accepted or Rejected.</p>
                            </div>
                            <div class="portal-mini-card">
                                <span class="material-symbols-rounded" aria-hidden="true">verified</span>
                                <h4>Payment Approval</h4>
                                <p>Inspect payment receipts and PhD student IDs before confirming seats.</p>
                            </div>
                            <div class="portal-mini-card">
                                <span class="material-symbols-rounded" aria-hidden="true">mark_email_read</span>
                                <h4>Auto E-mails</h4>
                                <p>Status updates send instant confirmation mails via Hostinger SMTP.</p>
                            </div>
                            <div class="portal-mini-card">
                                <span class="material-symbols-rounded" aria-hidden="true">download</span>
                                <h4>CSV Exports</h4>
                                <p>Export full abstract and registration sheets for committee records.</p>
                            </div>
                        </div>
                    </div>

                    <div class="panel">
                        <span class="eyebrow">Active Protection</span>
                        <h3 class="panel-title">Security Safeguards</h3>
                        <ul class="info-list">
                            <li><span class="material-symbols-rounded" aria-hidden="true">shield</span><span><strong>Brute-Force Lockout:</strong> 5 failed attempts trigger a 15-minute cooldown.</span></li>
                            <li><span class="material-symbols-rounded" aria-hidden="true">timer</span><span><strong>Session Timeout:</strong> Admin sessions expire automatically after 30 minutes of inactivity.</span></li>
                            <li><span class="material-symbols-rounded" aria-hidden="true">lock</span><span><strong>Private Uploads:</strong> Abstracts and payment proofs are served exclusively through this authenticated desk.</span></li>
                        </ul>
                    </div>
                </div>

                <!-- Right Column: Admin Login Card -->
                <div class="form-card">
                    <span class="eyebrow">Organizing Committee</span>
                    <h2 class="panel-title">Admin Panel Login</h2>
                    <?php if ($loginError): ?>
                        <div class="alert alert-error show"><?php echo h($loginError); ?></div>
                    <?php endif; ?>
                    <form method="POST">
                        <input type="hidden" name="admin_action" value="login">
                        <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                        <div class="form-grid" style="grid-template-columns:1fr;">
                            <div class="field">
                                <label for="admin_user">Username <span class="req">*</span></label>
                                <input id="admin_user" name="username" type="text" required placeholder="Enter admin username" autocomplete="username">
                            </div>
                            <div class="field">
                                <label for="admin_pass_display">Password <span class="req">*</span></label>
                                <div class="pw-field-row">
                                    <input id="admin_pass_display" type="text" required placeholder="Enter admin password" autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false">
                                    <input id="admin_pass" name="password" type="hidden" value="">
                                    <div class="pw-ext-actions">
                                        <button type="button" class="pw-ext-btn" id="toggleAdminPw" title="Show/hide password" aria-label="Show or hide password">
                                            <span class="material-symbols-rounded" aria-hidden="true">visibility</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="field">
                                <label for="admin_captcha">Security Captcha <span class="req">*</span></label>
                                <div class="captcha-row">
                                    <div class="captcha-img-wrap">
                                        <img id="adminCaptchaImg" class="captcha-img" src="captcha_img.php?form=admin&amp;t=<?php echo time(); ?>" alt="Security captcha code" width="156" height="46">
                                    </div>
                                    <button type="button" class="pw-ext-btn" id="refreshAdminCaptcha" title="Refresh captcha" aria-label="Refresh captcha">
                                        <span class="material-symbols-rounded" aria-hidden="true">refresh</span>
                                    </button>
                                    <input id="admin_captcha" name="captcha" type="text" maxlength="6" required placeholder="Enter 5-char code" autocomplete="off" autocorrect="off" autocapitalize="characters" spellcheck="false">
                                </div>
                                <span class="field-hint">Captcha expires every 3 minutes. Locked for 15 mins after 5 failed attempts.</span>
                            </div>
                        </div>
                        <div class="form-footer">
                            <button type="submit" class="btn btn-primary" style="width:100%;">Sign In to Admin <span class="material-symbols-rounded" aria-hidden="true">login</span></button>
                        </div>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <?php
                $accCount = count(array_filter($abstracts, fn($a) => $a['status'] === 'accepted'));
                $confCount = count(array_filter($registrations, fn($r) => $r['status'] === 'confirmed'));
                $openTickets = count(array_filter($tickets, fn($t) => ($t['status'] ?? 'open') === 'open'));
                $confirmedRegs = array_filter($registrations, fn($r) => ($r['status'] ?? '') === 'confirmed');
                $totalInr = array_sum(array_map(fn($r) => (strtoupper((string)($r['currency'] ?? 'INR')) !== 'USD' && is_numeric($r['fee_paid'])) ? (float)$r['fee_paid'] : 0, $confirmedRegs));
                $totalUsd = array_sum(array_map(fn($r) => (strtoupper((string)($r['currency'] ?? 'INR')) === 'USD' && is_numeric($r['fee_paid'])) ? (float)$r['fee_paid'] : 0, $confirmedRegs));
                $feeSummaryParts = [];
                if ($totalInr > 0 || $totalUsd == 0) $feeSummaryParts[] = '₹' . number_format($totalInr);
                if ($totalUsd > 0) $feeSummaryParts[] = '$' . number_format($totalUsd);
                $feeSummaryText = implode(' + ', $feeSummaryParts);
            ?>
            <div class="admin-top-bar">
                <div>
                    <span class="eyebrow">ICNHAEM-2027 Control Desk</span>
                    <h1 class="section-title" style="margin:0;">Submissions, Registrations &amp; Support</h1>
                </div>
                <div class="admin-export-bar">
                    <a href="admin.php?export_zip=abstracts" class="btn btn-gold btn-small"><span class="material-symbols-rounded" aria-hidden="true">folder_zip</span> Abstracts ZIP</a>
                    <a href="admin.php?export=abstracts" class="btn btn-ghost btn-small"><span class="material-symbols-rounded" aria-hidden="true">download</span> Abstracts CSV</a>
                    <a href="admin.php?export=registrations" class="btn btn-ghost btn-small"><span class="material-symbols-rounded" aria-hidden="true">download</span> Registrations CSV</a>
                    <a href="admin.php?export=tickets" class="btn btn-primary btn-small"><span class="material-symbols-rounded" aria-hidden="true">download</span> Tickets CSV</a>
                </div>
            </div>

            <?php if ($dbError): ?>
                <div class="alert alert-error show"><?php echo h($dbError); ?></div>
            <?php endif; ?>

            <div class="stats admin-stats-5" style="margin-bottom:26px;">
                <div class="stat"><div class="stat-value"><?php echo count($abstracts); ?></div><div class="stat-label">Total Abstracts</div></div>
                <div class="stat"><div class="stat-value"><?php echo $accCount; ?></div><div class="stat-label">Accepted Abstracts</div></div>
                <div class="stat"><div class="stat-value"><?php echo count($registrations); ?></div><div class="stat-label">Total Registrations</div></div>
                <div class="stat"><div class="stat-value"><?php echo $confCount; ?></div><div class="stat-label">Confirmed (<?php echo h($feeSummaryText); ?>)</div></div>
                <div class="stat"><div class="stat-value"><?php echo $openTickets; ?> / <?php echo count($tickets); ?></div><div class="stat-label">Open Support Tickets</div></div>
            </div>

            <div class="committee-toolbar" style="margin-bottom:18px;">
                <div class="committee-tabs">
                    <a href="admin.php?tab=abstracts" class="tab-btn <?php echo $activeTab === 'abstracts' ? 'active' : ''; ?>">Abstracts (<?php echo count($abstracts); ?>)</a>
                    <a href="admin.php?tab=registrations" class="tab-btn <?php echo $activeTab === 'registrations' ? 'active' : ''; ?>">Registrations (<?php echo count($registrations); ?>)</a>
                    <a href="admin.php?tab=tickets" class="tab-btn <?php echo $activeTab === 'tickets' ? 'active' : ''; ?>">Support Tickets (<?php echo $openTickets; ?> open)</a>
                </div>
                <div class="admin-filter-controls">
                    <input type="search" id="adminTableSearch" class="committee-search" placeholder="Search ID, name, e-mail, title..." aria-label="Search current admin table">
                    <select id="adminStatusFilter" aria-label="Filter by status" style="min-width:155px;">
                        <option value="">All Statuses</option>
                        <?php if ($activeTab === 'abstracts'): ?>
                            <option value="pending">Pending</option>
                            <option value="accepted">Accepted</option>
                            <option value="rejected">Rejected</option>
                        <?php elseif ($activeTab === 'registrations'): ?>
                            <option value="pending">Pending</option>
                            <option value="confirmed">Confirmed</option>
                            <option value="rejected">Rejected</option>
                        <?php else: ?>
                            <option value="open">Open</option>
                            <option value="resolved">Closed</option>
                        <?php endif; ?>
                    </select>
                    <span id="adminRowCount" style="font-size:0.82rem; font-weight:700; color:var(--muted);"></span>
                </div>
            </div>

            <?php if ($activeTab === 'abstracts'): ?>
                <?php if (($_GET['msg'] ?? '') === 'no_files'): ?>
                    <div class="alert alert-error show">No uploaded abstract files were found on disk to bundle into a ZIP.</div>
                <?php endif; ?>
                <form method="POST" id="bulkActionForm" class="admin-bulk-bar">
                    <input type="hidden" name="admin_action" value="bulk_status">
                    <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                    <input type="hidden" name="table" value="abstracts">
                    <label class="checkbox-field" style="margin:0; font-size:0.84rem; font-weight:700;"><input type="checkbox" id="bulkSelectAll"> Select all visible</label>
                    <select name="bulk_status_val" aria-label="Bulk status">
                        <option value="">Bulk Action...</option>
                        <option value="accepted">Mark Selected Accepted</option>
                        <option value="pending">Mark Selected Pending</option>
                        <option value="rejected">Mark Selected Rejected</option>
                    </select>
                    <button type="submit" class="btn btn-ghost btn-small">Apply Bulk Status</button>
                    <a href="admin.php?export_zip=accepted" class="btn btn-ghost btn-small"><span class="material-symbols-rounded" aria-hidden="true">folder_zip</span> Accepted Only ZIP</a>
                </form>
                <p class="table-scroll-hint"><span class="material-symbols-rounded" aria-hidden="true">swipe</span> Swipe horizontally to view all columns</p>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th style="width:36px;"></th><th>ID</th><th>Author &amp; Institute</th><th>Title &amp; Preference</th><th>File</th><th>Review, Official ID &amp; Remarks</th></tr>
                        </thead>
                        <tbody>
                            <?php if (!$abstracts): ?>
                                <tr><td colspan="6" style="text-align:center; color:var(--muted);">No abstracts submitted yet.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($abstracts as $a): ?>
                                <tr class="admin-data-row" data-status="<?php echo h(strtolower((string)$a['status'])); ?>">
                                    <td><input type="checkbox" form="bulkActionForm" name="selected_ids[]" value="<?php echo (int)$a['id']; ?>" class="bulk-row-cb" aria-label="Select <?php echo h($a['temp_id']); ?>"></td>
                                    <td>
                                        <strong><?php echo h($a['full_abstract_id'] ?: $a['temp_id']); ?></strong>
                                        <?php if (!empty($a['full_abstract_id'])): ?><br><small style="color:var(--muted);">Temp: <?php echo h($a['temp_id']); ?></small><?php endif; ?>
                                        <br><small style="color:var(--muted);"><?php echo h(substr($a['created_at'], 0, 10)); ?></small>
                                    </td>
                                    <td><strong><?php echo h($a['full_name']); ?></strong><br><small><?php echo h($a['email']); ?> · <?php echo h($a['mobile']); ?></small><br><small style="color:var(--muted);"><?php echo h($a['institute']); ?></small></td>
                                    <td><?php echo h($a['abstract_title']); ?><br><small style="color:var(--muted);"><?php echo h($a['presentation_preference']); ?></small></td>
                                    <td><?php if ($a['abstract_file']): ?><a href="admin.php?download=abstract&amp;file=<?php echo urlencode($a['abstract_file']); ?>" class="btn btn-ghost btn-small">Download</a><?php endif; ?></td>
                                    <td style="min-width:240px;">
                                        <form method="POST" class="admin-review-form">
                                            <input type="hidden" name="admin_action" value="update_status">
                                            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                                            <input type="hidden" name="table" value="abstracts">
                                            <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                                            <select name="status" style="padding:6px 8px; border-radius:7px; border:1px solid var(--line-strong);">
                                                <option value="pending" <?php echo $a['status']==='pending'?'selected':''; ?>>Pending</option>
                                                <option value="accepted" <?php echo $a['status']==='accepted'?'selected':''; ?>>Accepted</option>
                                                <option value="rejected" <?php echo $a['status']==='rejected'?'selected':''; ?>>Rejected</option>
                                            </select>
                                            <input type="text" name="official_id" value="<?php echo h($a['full_abstract_id'] ?? ''); ?>" placeholder="Official Track ID (e.g. T1-O-01)" class="admin-mini-input">
                                            <input type="text" name="remarks" value="<?php echo h($a['reviewer_remarks'] ?? ''); ?>" placeholder="Committee remarks (visible to author)" class="admin-mini-input">
                                            <button type="submit" class="btn btn-primary btn-small" style="width:100%;">Save &amp; Notify</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php elseif ($activeTab === 'registrations'): ?>
                <form method="POST" id="bulkActionForm" class="admin-bulk-bar">
                    <input type="hidden" name="admin_action" value="bulk_status">
                    <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                    <input type="hidden" name="table" value="registrations">
                    <label class="checkbox-field" style="margin:0; font-size:0.84rem; font-weight:700;"><input type="checkbox" id="bulkSelectAll"> Select all visible</label>
                    <select name="bulk_status_val" aria-label="Bulk status">
                        <option value="">Bulk Action...</option>
                        <option value="confirmed">Mark Selected Confirmed</option>
                        <option value="pending">Mark Selected Pending</option>
                        <option value="rejected">Mark Selected Rejected</option>
                    </select>
                    <button type="submit" class="btn btn-ghost btn-small">Apply Bulk Status</button>
                </form>
                <p class="table-scroll-hint"><span class="material-symbols-rounded" aria-hidden="true">swipe</span> Swipe horizontally to view all columns</p>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th style="width:36px;"></th><th>Reg ID</th><th>Participant</th><th>Category &amp; Payment</th><th>Proofs</th><th>Verify, Official ID &amp; Remarks</th></tr>
                        </thead>
                        <tbody>
                            <?php if (!$registrations): ?>
                                <tr><td colspan="6" style="text-align:center; color:var(--muted);">No registrations submitted yet.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($registrations as $r): ?>
                                <tr class="admin-data-row" data-status="<?php echo h(strtolower((string)$r['status'])); ?>">
                                    <td><input type="checkbox" form="bulkActionForm" name="selected_ids[]" value="<?php echo (int)$r['id']; ?>" class="bulk-row-cb" aria-label="Select <?php echo h($r['reg_temp_id']); ?>"></td>
                                    <td>
                                        <strong><?php echo h($r['reg_full_id'] ?: $r['reg_temp_id']); ?></strong>
                                        <?php if (!empty($r['reg_full_id'])): ?><br><small style="color:var(--muted);">Temp: <?php echo h($r['reg_temp_id']); ?></small><?php endif; ?>
                                        <br><small style="color:var(--muted);"><?php echo h(substr($r['created_at'], 0, 10)); ?></small>
                                    </td>
                                    <td><strong><?php echo h($r['full_name']); ?></strong><br><small><?php echo h($r['email']); ?> · <?php echo h($r['mobile']); ?></small><br><small style="color:var(--muted);"><?php echo h($r['institute']); ?></small></td>
                                    <td><strong><?php echo h($r['fee_category']); ?></strong><br><small><?php echo h($r['currency'] . ' ' . $r['fee_paid']); ?> · Txn: <?php echo h($r['transaction_id']); ?></small><?php if ($r['abstract_id']): ?><br><small>Abs ID: <?php echo h($r['abstract_id']); ?></small><?php endif; ?></td>
                                    <td style="display:flex; gap:6px; flex-wrap:wrap;">
                                        <?php if ($r['payment_proof']): ?><a href="admin.php?download=registration&amp;file=<?php echo urlencode($r['payment_proof']); ?>" class="btn btn-ghost btn-small">Payment</a><?php endif; ?>
                                        <?php if ($r['student_doc']): ?><a href="admin.php?download=registration&amp;file=<?php echo urlencode($r['student_doc']); ?>" class="btn btn-ghost btn-small">Student ID</a><?php endif; ?>
                                    </td>
                                    <td style="min-width:240px;">
                                        <form method="POST" class="admin-review-form">
                                            <input type="hidden" name="admin_action" value="update_status">
                                            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                                            <input type="hidden" name="table" value="registrations">
                                            <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                            <select name="status" style="padding:6px 8px; border-radius:7px; border:1px solid var(--line-strong);">
                                                <option value="pending" <?php echo $r['status']==='pending'?'selected':''; ?>>Pending</option>
                                                <option value="confirmed" <?php echo $r['status']==='confirmed'?'selected':''; ?>>Confirmed</option>
                                                <option value="rejected" <?php echo $r['status']==='rejected'?'selected':''; ?>>Rejected</option>
                                            </select>
                                            <input type="text" name="official_id" value="<?php echo h($r['reg_full_id'] ?? ''); ?>" placeholder="Official Delegate ID (e.g. DEL-001)" class="admin-mini-input">
                                            <input type="text" name="remarks" value="<?php echo h($r['admin_remarks'] ?? ''); ?>" placeholder="Committee remarks (visible to delegate)" class="admin-mini-input">
                                            <button type="submit" class="btn btn-primary btn-small" style="width:100%;">Save &amp; Notify</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="table-scroll-hint"><span class="material-symbols-rounded" aria-hidden="true">swipe</span> Swipe horizontally to view all columns</p>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th>Ticket ID</th><th>Participant</th><th>Subject &amp; Message</th><th>Status</th><th>Action</th></tr>
                        </thead>
                        <tbody>
                            <?php if (!$tickets): ?>
                                <tr><td colspan="5" style="text-align:center; color:var(--muted);">No support tickets raised yet.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($tickets as $t): ?>
                                <?php $isOpenTkt = (($t['status'] ?? 'open') === 'open'); ?>
                                <tr class="admin-data-row" data-status="<?php echo h(strtolower((string)($t['status'] ?? 'open'))); ?>">
                                    <td>
                                        <strong><?php echo h($t['ticket_id']); ?></strong><br>
                                        <small style="color:var(--muted);"><?php echo h(substr((string)$t['created_at'], 0, 16)); ?></small>
                                    </td>
                                    <td>
                                        <strong><?php echo h($t['full_name']); ?></strong><br>
                                        <small><a href="mailto:<?php echo h($t['email']); ?>"><?php echo h($t['email']); ?></a></small>
                                    </td>
                                    <td style="max-width:380px;">
                                        <strong><?php echo h($t['subject']); ?></strong><br>
                                        <div style="font-size:0.86rem; color:var(--ink-soft); margin-top:4px; white-space:pre-wrap;"><?php echo h($t['message']); ?></div>
                                        <?php if (!empty($t['resolution_note'])): ?>
                                            <div style="margin-top:8px; padding:8px 10px; border-radius:8px; background:var(--success-bg); color:var(--success); font-size:0.82rem;">
                                                <strong>Resolution Note:</strong> <?php echo h($t['resolution_note']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($isOpenTkt): ?>
                                            <span class="status-badge status-pending">Open</span>
                                        <?php else: ?>
                                            <span class="status-badge status-confirmed">Closed</span>
                                            <?php if (!empty($t['closed_at'])): ?>
                                                <br><small style="color:var(--muted);"><?php echo h(substr((string)$t['closed_at'], 0, 10)); ?></small>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td style="min-width:220px;">
                                        <?php if ($isOpenTkt): ?>
                                            <form method="POST" style="display:flex; flex-direction:column; gap:6px;">
                                                <input type="hidden" name="admin_action" value="close_ticket">
                                                <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                                                <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
                                                <input type="text" name="resolution_note" placeholder="Optional closing note to user..." style="padding:7px 9px; border-radius:7px; border:1px solid var(--line-strong); font-size:0.83rem;">
                                                <button type="submit" class="btn btn-primary btn-small" style="width:100%;">Close Ticket &amp; Notify</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST">
                                                <input type="hidden" name="admin_action" value="reopen_ticket">
                                                <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                                                <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
                                                <button type="submit" class="btn btn-ghost btn-small">Re-open Ticket</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</main>

<script>
(function () {
    var disp = document.getElementById('admin_pass_display');
    var hidden = document.getElementById('admin_pass');
    var eye = document.getElementById('toggleAdminPw');
    var capImg = document.getElementById('adminCaptchaImg');
    var capBtn = document.getElementById('refreshAdminCaptcha');
    var capInp = document.getElementById('admin_captcha');

    if (capBtn && capImg) {
        function refreshCap() {
            capImg.src = 'captcha_img.php?form=admin&t=' + Date.now();
            if (capInp) capInp.value = '';
        }
        capBtn.addEventListener('click', refreshCap);
        setInterval(refreshCap, 180000);
    }

    if (!disp || !hidden) return;
    var masked = true;
    function render(pos) {
        disp.value = masked ? '*'.repeat(hidden.value.length) : hidden.value;
        if (eye) eye.querySelector('span').textContent = masked ? 'visibility' : 'visibility_off';
        if (typeof pos === 'number' && document.activeElement === disp) {
            try { disp.setSelectionRange(pos, pos); } catch (e) {}
        }
    }
    function sync() {
        if (!masked) { hidden.value = disp.value; return; }
        var oldVal = hidden.value, dispVal = disp.value;
        var rawPos = typeof disp.selectionStart === 'number' ? disp.selectionStart : dispVal.length;
        var firstNon = -1, lastNon = -1;
        for (var i = 0; i < dispVal.length; i++) {
            if (dispVal.charAt(i) !== '*') { if (firstNon === -1) firstNon = i; lastNon = i; }
        }
        var nextVal = oldVal, newPos = rawPos;
        if (firstNon === -1) {
            var newLen = dispVal.length, oldLen = oldVal.length, pos = Math.max(0, Math.min(rawPos, newLen));
            if (newLen === 0) { nextVal = ''; newPos = 0; }
            else if (newLen < oldLen) { nextVal = oldVal.slice(0, pos) + oldVal.slice(pos + (oldLen - newLen)); newPos = pos; }
            else if (newLen > oldLen) { var add = newLen - oldLen, ins = Math.max(0, pos - add); nextVal = oldVal.slice(0, ins) + '*'.repeat(add) + oldVal.slice(ins); newPos = pos; }
        } else {
            var pre = firstNon, suf = dispVal.length - 1 - lastNon;
            if (pre + suf > oldVal.length) suf = Math.max(0, oldVal.length - pre);
            var insStr = dispVal.slice(firstNon, lastNon + 1);
            nextVal = oldVal.slice(0, pre) + insStr + (suf > 0 ? oldVal.slice(oldVal.length - suf) : '');
            newPos = pre + insStr.length;
        }
        hidden.value = nextVal;
        render(newPos);
    }
    disp.addEventListener('input', sync);
    disp.addEventListener('compositionend', sync);
    if (eye) eye.addEventListener('click', function () { masked = !masked; render(hidden.value.length); });
})();
</script>
<script src="../assets/js/smart-select.js?v=5.6" defer></script>
<script>
(function () {
    var search = document.getElementById('adminTableSearch');
    var filter = document.getElementById('adminStatusFilter');
    var countEl = document.getElementById('adminRowCount');
    var rows = Array.prototype.slice.call(document.querySelectorAll('tr.admin-data-row'));
    if (!rows.length) return;
    function applyFilter() {
        var q = (search ? search.value : '').trim().toLowerCase();
        var st = (filter ? filter.value : '').trim().toLowerCase();
        var shown = 0;
        rows.forEach(function (tr) {
            var matchText = !q || tr.textContent.toLowerCase().indexOf(q) !== -1;
            var matchSt = !st || (tr.getAttribute('data-status') || '') === st;
            var ok = matchText && matchSt;
            tr.style.display = ok ? '' : 'none';
            if (ok) shown++;
        });
        if (countEl) countEl.textContent = 'Showing ' + shown + ' of ' + rows.length;
    }
    if (search) search.addEventListener('input', applyFilter);
    if (filter) filter.addEventListener('change', applyFilter);
    applyFilter();

    var selAll = document.getElementById('bulkSelectAll');
    if (selAll) {
        selAll.addEventListener('change', function () {
            rows.forEach(function (tr) {
                if (tr.style.display === 'none') return;
                var cb = tr.querySelector('.bulk-row-cb');
                if (cb) cb.checked = selAll.checked;
            });
        });
    }
})();
</script>
</body>
</html>
