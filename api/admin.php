<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/mailer.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');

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
if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['admin_csrf'];
$isAdmin = !empty($_SESSION['is_admin']);
$loginError = '';

/* Handle Admin Logout */
if (isset($_GET['logout'])) {
    unset($_SESSION['is_admin']);
    header('Location: admin.php');
    exit;
}

/* Handle Admin Login */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['admin_action'] ?? '') === 'login') {
    $u = trim($_POST['username'] ?? '');
    $p = (string)($_POST['password'] ?? '');
    if (hash_equals(ADMIN_USER, $u) && hash_equals(ADMIN_PASS, $p)) {
        session_regenerate_id(true);
        $_SESSION['is_admin'] = true;
        header('Location: admin.php');
        exit;
    }
    $loginError = 'Invalid admin username or password.';
}

/* Protected Admin Actions */
if ($isAdmin) {
    /* Secure file download (uploads/ is blocked publicly via .htaccess) */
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
        $which = $_GET['export'] === 'registrations' ? 'registrations' : 'abstracts';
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
        if ($id > 0 && in_array($status, $allowed, true)) {
            $stmt = $pdo->prepare("UPDATE $table SET status = :st WHERE id = :id");
            $stmt->execute([':st' => $status, ':id' => $id]);

            // Send Registration Confirmed or Abstract Accepted email
            if ($table === 'registrations' && $status === 'confirmed') {
                $q = $pdo->prepare("SELECT full_name, email, reg_temp_id, fee_category, currency, fee_paid FROM registrations WHERE id = :id LIMIT 1");
                $q->execute([':id' => $id]);
                if ($row = $q->fetch()) {
                    $sub = CONF_NAME . ': Registration Confirmed - ' . $row['reg_temp_id'];
                    $msg = "Dear " . $row['full_name'] . ",\n\n"
                         . "We are pleased to inform you that your registration for " . CONF_FULL_NAME . " (" . CONF_NAME . ") is now CONFIRMED.\n\n"
                         . "Registration ID: " . $row['reg_temp_id'] . "\n"
                         . "Category:        " . $row['fee_category'] . "\n"
                         . "Fee Verified:    " . $row['currency'] . " " . $row['fee_paid'] . "\n\n"
                         . "Conference Dates: " . CONF_DATES . "\nVenue: " . CONF_VENUE . "\n\n"
                         . "Best regards,\n" . CONF_NAME . " Organizing Committee\n" . SITE_EMAIL . "\n";
                    sendConferenceMail($row['email'], $sub, $msg);
                }
            } elseif ($table === 'abstracts' && $status === 'accepted') {
                $q = $pdo->prepare("SELECT full_name, email, temp_id, abstract_title FROM abstracts WHERE id = :id LIMIT 1");
                $q->execute([':id' => $id]);
                if ($row = $q->fetch()) {
                    $sub = CONF_NAME . ': Abstract Accepted - ' . $row['temp_id'];
                    $msg = "Dear " . $row['full_name'] . ",\n\n"
                         . "Congratulations! Your abstract for " . CONF_NAME . " has been ACCEPTED.\n\n"
                         . "Abstract ID: " . $row['temp_id'] . "\n"
                         . "Title:       " . $row['abstract_title'] . "\n\n"
                         . "Please complete your conference registration at https://icnhaem2027.com/registration.html using your Abstract ID.\n\n"
                         . "Best regards,\n" . CONF_NAME . " Organizing Committee\n" . SITE_EMAIL . "\n";
                    sendConferenceMail($row['email'], $sub, $msg);
                }
            }
        }
        header('Location: admin.php?tab=' . $table);
        exit;
    }
}

$activeTab = ($_GET['tab'] ?? 'abstracts') === 'registrations' ? 'registrations' : 'abstracts';
$abstracts = [];
$registrations = [];
$dbError = '';
if ($isAdmin) {
    try {
        $pdo = getDB();
        $abstracts = $pdo->query("SELECT * FROM abstracts ORDER BY created_at DESC")->fetchAll();
        $registrations = $pdo->query("SELECT * FROM registrations ORDER BY created_at DESC")->fetchAll();
    } catch (Throwable $ex) {
        $dbError = 'Database connection failed. Please check DB credentials in config.php and import schema.sql.';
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
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css?v=3.5">
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a href="../index.html" class="brand">
            <img src="../assets/images/bhu-emblem.png" alt="BHU Logo" class="brand-logo-full">
        </a>
        <div style="display:flex; align-items:center; gap:10px;">
            <a href="../index.html" class="btn btn-ghost btn-small">View Site</a>
            <?php if ($isAdmin): ?>
                <a href="admin.php?logout=1" class="btn btn-primary btn-small">Sign Out</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<main class="section">
    <div class="container">
        <?php if (!$isAdmin): ?>
            <div class="auth-shell">
                <div class="form-card">
                    <span class="eyebrow">Organizing Committee</span>
                    <h1 class="panel-title">Admin Panel Login</h1>
                    <?php if ($loginError): ?>
                        <div class="alert alert-error show"><?php echo h($loginError); ?></div>
                    <?php endif; ?>
                    <form method="POST">
                        <input type="hidden" name="admin_action" value="login">
                        <div class="form-grid" style="grid-template-columns:1fr;">
                            <div class="field">
                                <label for="admin_user">Username</label>
                                <input id="admin_user" name="username" type="text" required autocomplete="username">
                            </div>
                            <div class="field">
                                <label for="admin_pass_display">Password</label>
                                <div class="password-wrap">
                                    <input id="admin_pass_display" type="text" required placeholder="Enter admin password" autocomplete="off" spellcheck="false">
                                    <input id="admin_pass" name="password" type="hidden" value="">
                                    <div class="pw-actions">
                                        <button type="button" class="pw-icon-btn" id="toggleAdminPw" title="Show/hide password" aria-label="Show or hide password">
                                            <span class="material-symbols-rounded" aria-hidden="true">visibility</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="form-footer">
                            <button type="submit" class="btn btn-primary" style="width:100%;">Sign In to Admin</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <?php
                $accCount = count(array_filter($abstracts, fn($a) => $a['status'] === 'accepted'));
                $confCount = count(array_filter($registrations, fn($r) => $r['status'] === 'confirmed'));
                $totalFees = array_sum(array_map(fn($r) => is_numeric($r['fee_paid']) ? (float)$r['fee_paid'] : 0, $registrations));
            ?>
            <div style="display:flex; justify-content:space-between; align-items:center; gap:14px; flex-wrap:wrap; margin-bottom:24px;">
                <div>
                    <span class="eyebrow">ICNHAEM-2027 Control Desk</span>
                    <h1 class="section-title" style="margin:0;">Submissions &amp; Registrations</h1>
                </div>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <a href="admin.php?export=abstracts" class="btn btn-ghost btn-small">Export Abstracts CSV</a>
                    <a href="admin.php?export=registrations" class="btn btn-primary btn-small">Export Registrations CSV</a>
                </div>
            </div>

            <?php if ($dbError): ?>
                <div class="alert alert-error show"><?php echo h($dbError); ?></div>
            <?php endif; ?>

            <div class="stats" style="margin-bottom:26px;">
                <div class="stat"><div class="stat-value"><?php echo count($abstracts); ?></div><div class="stat-label">Total Abstracts</div></div>
                <div class="stat"><div class="stat-value"><?php echo $accCount; ?></div><div class="stat-label">Accepted Abstracts</div></div>
                <div class="stat"><div class="stat-value"><?php echo count($registrations); ?></div><div class="stat-label">Total Registrations</div></div>
                <div class="stat"><div class="stat-value"><?php echo $confCount; ?></div><div class="stat-label">Confirmed (₹<?php echo number_format($totalFees); ?>)</div></div>
            </div>

            <div class="committee-tabs" style="margin-bottom:18px;">
                <a href="admin.php?tab=abstracts" class="tab-btn <?php echo $activeTab === 'abstracts' ? 'active' : ''; ?>">Abstracts (<?php echo count($abstracts); ?>)</a>
                <a href="admin.php?tab=registrations" class="tab-btn <?php echo $activeTab === 'registrations' ? 'active' : ''; ?>">Registrations (<?php echo count($registrations); ?>)</a>
            </div>

            <?php if ($activeTab === 'abstracts'): ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th>ID</th><th>Author &amp; Institute</th><th>Title &amp; Preference</th><th>File</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            <?php if (!$abstracts): ?>
                                <tr><td colspan="5" style="text-align:center; color:var(--muted);">No abstracts submitted yet.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($abstracts as $a): ?>
                                <tr>
                                    <td><strong><?php echo h($a['temp_id']); ?></strong><br><small style="color:var(--muted);"><?php echo h(substr($a['created_at'], 0, 10)); ?></small></td>
                                    <td><strong><?php echo h($a['full_name']); ?></strong><br><small><?php echo h($a['email']); ?> · <?php echo h($a['mobile']); ?></small><br><small style="color:var(--muted);"><?php echo h($a['institute']); ?></small></td>
                                    <td><?php echo h($a['abstract_title']); ?><br><small style="color:var(--muted);"><?php echo h($a['presentation_preference']); ?></small></td>
                                    <td><?php if ($a['abstract_file']): ?><a href="admin.php?download=abstract&file=<?php echo urlencode($a['abstract_file']); ?>" class="btn btn-ghost btn-small">Download</a><?php endif; ?></td>
                                    <td>
                                        <form method="POST" style="display:flex; gap:6px; align-items:center;">
                                            <input type="hidden" name="admin_action" value="update_status">
                                            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                                            <input type="hidden" name="table" value="abstracts">
                                            <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                                            <select name="status" onchange="this.form.submit()" style="padding:6px 8px; border-radius:7px; border:1px solid var(--line-strong);">
                                                <option value="pending" <?php echo $a['status']==='pending'?'selected':''; ?>>Pending</option>
                                                <option value="accepted" <?php echo $a['status']==='accepted'?'selected':''; ?>>Accepted</option>
                                                <option value="rejected" <?php echo $a['status']==='rejected'?'selected':''; ?>>Rejected</option>
                                            </select>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th>Reg ID</th><th>Participant</th><th>Category &amp; Payment</th><th>Proofs</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            <?php if (!$registrations): ?>
                                <tr><td colspan="5" style="text-align:center; color:var(--muted);">No registrations submitted yet.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($registrations as $r): ?>
                                <tr>
                                    <td><strong><?php echo h($r['reg_temp_id']); ?></strong><br><small style="color:var(--muted);"><?php echo h(substr($r['created_at'], 0, 10)); ?></small></td>
                                    <td><strong><?php echo h($r['full_name']); ?></strong><br><small><?php echo h($r['email']); ?> · <?php echo h($r['mobile']); ?></small><br><small style="color:var(--muted);"><?php echo h($r['institute']); ?></small></td>
                                    <td><strong><?php echo h($r['fee_category']); ?></strong><br><small><?php echo h($r['currency'] . ' ' . $r['fee_paid']); ?> · Txn: <?php echo h($r['transaction_id']); ?></small><?php if ($r['abstract_id']): ?><br><small>Abs ID: <?php echo h($r['abstract_id']); ?></small><?php endif; ?></td>
                                    <td style="display:flex; gap:6px; flex-wrap:wrap;">
                                        <?php if ($r['payment_proof']): ?><a href="admin.php?download=registration&file=<?php echo urlencode($r['payment_proof']); ?>" class="btn btn-ghost btn-small">Payment</a><?php endif; ?>
                                        <?php if ($r['student_doc']): ?><a href="admin.php?download=registration&file=<?php echo urlencode($r['student_doc']); ?>" class="btn btn-ghost btn-small">Student ID</a><?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="POST" style="display:flex; gap:6px; align-items:center;">
                                            <input type="hidden" name="admin_action" value="update_status">
                                            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                                            <input type="hidden" name="table" value="registrations">
                                            <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                            <select name="status" onchange="this.form.submit()" style="padding:6px 8px; border-radius:7px; border:1px solid var(--line-strong);">
                                                <option value="pending" <?php echo $r['status']==='pending'?'selected':''; ?>>Pending</option>
                                                <option value="confirmed" <?php echo $r['status']==='confirmed'?'selected':''; ?>>Confirmed</option>
                                                <option value="rejected" <?php echo $r['status']==='rejected'?'selected':''; ?>>Rejected</option>
                                            </select>
                                        </form>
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
    if (!disp || !hidden) return;
    var masked = true;
    function render() {
        disp.value = masked ? '*'.repeat(hidden.value.length) : hidden.value;
        if (eye) eye.querySelector('span').textContent = masked ? 'visibility' : 'visibility_off';
    }
    disp.addEventListener('beforeinput', function (e) {
        if (!masked) return;
        e.preventDefault();
        var val = hidden.value, s = disp.selectionStart || 0, end = disp.selectionEnd || 0, next = val, pos = s;
        if (e.inputType === 'insertText' || e.inputType === 'insertFromPaste') {
            var ins = e.data || ''; next = val.slice(0, s) + ins + val.slice(end); pos = s + ins.length;
        } else if (e.inputType === 'deleteContentBackward') {
            if (s === end && s > 0) { next = val.slice(0, s - 1) + val.slice(end); pos = s - 1; }
            else { next = val.slice(0, s) + val.slice(end); pos = s; }
        } else if (e.inputType === 'deleteContentForward') {
            next = (s === end) ? val.slice(0, s) + val.slice(end + 1) : val.slice(0, s) + val.slice(end);
        } else if (e.inputType === 'deleteByCut' || e.inputType === 'deleteContent') {
            next = val.slice(0, s) + val.slice(end);
        } else { return; }
        hidden.value = next; render(); disp.setSelectionRange(pos, pos);
    });
    disp.addEventListener('input', function () { if (!masked) hidden.value = disp.value; });
    if (eye) eye.addEventListener('click', function () { masked = !masked; render(); });
})();
</script>
</body>
</html>
