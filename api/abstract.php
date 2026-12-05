<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/mailer.php';

sendSecurityHeaders(false);
$csrfToken = startSecureSession('Lax', 3600);

function ensureAbstractsTable(PDO $pdo): void
{
    static $ready = false;
    if ($ready) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS abstracts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        user_id INT DEFAULT NULL,
        temp_id VARCHAR(50) NOT NULL UNIQUE,
        full_abstract_id VARCHAR(50) DEFAULT NULL,
        full_name VARCHAR(255) NOT NULL,
        gender VARCHAR(30) NOT NULL,
        email VARCHAR(255) NOT NULL,
        mobile VARCHAR(60) NOT NULL,
        designation VARCHAR(255) DEFAULT NULL,
        department VARCHAR(255) DEFAULT NULL,
        institute VARCHAR(255) NOT NULL,
        address TEXT DEFAULT NULL,
        country VARCHAR(100) NOT NULL,
        abstract_title TEXT NOT NULL,
        abstract_file VARCHAR(255) NOT NULL,
        comm_author_name VARCHAR(255) DEFAULT NULL,
        comm_author_email VARCHAR(255) DEFAULT NULL,
        comm_author_affiliation TEXT DEFAULT NULL,
        presentation_preference VARCHAR(100) DEFAULT NULL,
        status ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
        agreed TINYINT(1) NOT NULL DEFAULT 0,
        INDEX idx_abstracts_email (email),
        INDEX idx_abstracts_user (user_id)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    try { $pdo->exec("ALTER TABLE abstracts ADD COLUMN user_id INT DEFAULT NULL AFTER created_at"); } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE abstracts ADD COLUMN full_abstract_id VARCHAR(50) DEFAULT NULL AFTER temp_id"); } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE abstracts ADD COLUMN status ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending'"); } catch (Throwable $e) {}
    $ready = true;
}

/** Validate and store the uploaded abstract; returns the stored filename or ''. */
function handleAbstractUpload(string $key, array &$errors): string
{
    $allowed = [
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    ];
    if (!isset($_FILES[$key]) || $_FILES[$key]['error'] !== UPLOAD_ERR_OK) {
        return '';
    }
    $file = $_FILES[$key];
    if ($file['size'] > 10 * 1024 * 1024) {
        $errors[] = 'Abstract file must be under 10 MB.';
        return '';
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!isset($allowed[$mime])) {
        $errors[] = 'Abstract must be a Word document (.doc or .docx).';
        return '';
    }
    $sig = @file_get_contents($file['tmp_name'], false, null, 0, 4);
    if ($allowed[$mime] === 'docx' && substr((string)$sig, 0, 2) !== 'PK') {
        $errors[] = 'Invalid .docx document file.';
        return '';
    }
    if ($allowed[$mime] === 'doc' && $sig !== "\xD0\xCF\x11\xE0") {
        $errors[] = 'Invalid .doc document file.';
        return '';
    }
    if (!is_dir(ABSTRACT_UPLOAD_DIR) && !mkdir(ABSTRACT_UPLOAD_DIR, 0755, true) && !is_dir(ABSTRACT_UPLOAD_DIR)) {
        $errors[] = 'The server could not store the upload. Please try again later.';
        return '';
    }
    $name = 'abstract_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], ABSTRACT_UPLOAD_DIR . $name)) {
        $errors[] = 'The server could not store the upload. Please try again later.';
        return '';
    }
    return $name;
}

function generateTempId(PDO $pdo): string
{
    $stmt = $pdo->query("SELECT MAX(CAST(SUBSTRING(temp_id, 13) AS UNSIGNED)) AS max_num FROM abstracts");
    $row = $stmt->fetch();
    return 'ICNHAEM-ABS-' . str_pad((int)($row['max_num'] ?? 0) + 1, 4, '0', STR_PAD_LEFT);
}

function fail(array $errors, int $code = 400): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'error'   => implode(' ', $errors),
        'errors'  => $errors,
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = [];
    try {
        $postedToken = $_POST['csrf_token'] ?? '';
        if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $postedToken)) {
            fail(['Invalid or expired session. Please refresh the page and try again.'], 403);
        }
        // Autofill-safe honeypot
        if (!empty($_POST['icnhaem_hp_trap'])) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['success' => true, 'temp_id' => 'ICNHAEM-ABS-0000']);
            exit;
        }
        $now = time();
        $pdo = getDB();
        ensureAbstractsTable($pdo);
        restoreRememberSession($pdo);

        [$okUpload, $waitUpload] = rateLimitHit($pdo, 'abstract_upload_ip', getClientIp(), 5, 3600, 3600);
        if (!$okUpload) {
            fail(['Too many abstract submissions from your network. Please wait ' . formatRetryWait($waitUpload) . '.'], 429);
        }
        if (isset($_SESSION['last_submit']) && ($now - $_SESSION['last_submit']) < 20) {
            fail(['Please wait a few seconds before submitting another abstract.'], 429);
        }

        $fullName         = trim($_POST['full_name'] ?? '');
        $gender           = trim($_POST['gender'] ?? '');
        $email            = strtolower(trim($_POST['email'] ?? ''));
        $mobile           = trim($_POST['mobile'] ?? '');
        $designation      = trim($_POST['designation'] ?? '');
        $department       = trim($_POST['department'] ?? '');
        $institute        = trim($_POST['institute'] ?? '');
        $address          = trim($_POST['address'] ?? '');
        $country          = trim($_POST['country'] ?? '');
        $abstractTitle    = trim($_POST['abstract_title'] ?? '');
        $presentationPref = trim($_POST['presentation_preference'] ?? '');
        $agreed           = isset($_POST['agreed']) ? 1 : 0;

        $hasCommAuthor         = ($_POST['comm_author_check'] ?? '0') === '1';
        $commAuthorName        = $hasCommAuthor ? trim($_POST['comm_author_name'] ?? '') : '';
        $commAuthorEmail       = $hasCommAuthor ? strtolower(trim($_POST['comm_author_email'] ?? '')) : '';
        $commAuthorAffiliation = $hasCommAuthor ? trim($_POST['comm_author_affiliation'] ?? '') : '';

        if ($fullName === '') $errors[] = 'Full name is required.';
        if ($gender === '') $errors[] = 'Gender is required.';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid e-mail address is required.';
        if ($mobile === '') $errors[] = 'Mobile number is required.';
        if ($institute === '') $errors[] = 'Institute / organisation is required.';
        if ($country === '') $errors[] = 'Country is required.';
        if ($abstractTitle === '') $errors[] = 'Abstract title is required.';
        if ($presentationPref === '') $errors[] = 'Presentation preference is required.';
        if ($hasCommAuthor) {
            if ($commAuthorName === '') $errors[] = 'Corresponding author name is required.';
            if ($commAuthorEmail === '' || !filter_var($commAuthorEmail, FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid corresponding author e-mail is required.';
            if ($commAuthorAffiliation === '') $errors[] = 'Corresponding author affiliation is required.';
        }
        if (!$agreed) $errors[] = 'Please agree to the terms before submitting.';

        $abstractFile = handleAbstractUpload('abstract_file', $errors);
        $noFile = !isset($_FILES['abstract_file']) || $_FILES['abstract_file']['error'] === UPLOAD_ERR_NO_FILE;
        if ($abstractFile === '' && $noFile) {
            $errors[] = 'An abstract Word document (.doc or .docx) is required.';
        }

        if ($errors) fail($errors);

        $tempId = generateTempId($pdo);
        $ext = pathinfo($abstractFile, PATHINFO_EXTENSION);
        $newName = $tempId . '.' . $ext;
        $oldPath = ABSTRACT_UPLOAD_DIR . $abstractFile;
        if (file_exists($oldPath)) {
            rename($oldPath, ABSTRACT_UPLOAD_DIR . $newName);
            $abstractFile = $newName;
        }

        // Link to user_id if logged in OR if an existing user matches this email
        $linkedUid = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
        if ($linkedUid === null) {
            try {
                $uFind = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
                $uFind->execute([':em' => $email]);
                $foundUid = $uFind->fetchColumn();
                if ($foundUid) $linkedUid = (int)$foundUid;
            } catch (Throwable $e) {}
        }

        $stmt = $pdo->prepare("INSERT INTO abstracts
            (user_id, temp_id, full_name, gender, email, mobile, designation, department, institute, address, country,
             abstract_title, abstract_file, comm_author_name, comm_author_email, comm_author_affiliation,
             presentation_preference, agreed)
            VALUES
            (:user_id, :temp_id, :full_name, :gender, :email, :mobile, :designation, :department, :institute, :address, :country,
             :abstract_title, :abstract_file, :comm_author_name, :comm_author_email, :comm_author_affiliation,
             :presentation_preference, :agreed)");
        $stmt->execute([
            ':user_id' => $linkedUid,
            ':temp_id' => $tempId,
            ':full_name' => $fullName,
            ':gender' => $gender,
            ':email' => $email,
            ':mobile' => $mobile,
            ':designation' => $designation ?: null,
            ':department' => $department ?: null,
            ':institute' => $institute,
            ':address' => $address ?: null,
            ':country' => $country,
            ':abstract_title' => $abstractTitle,
            ':abstract_file' => $abstractFile,
            ':comm_author_name' => $commAuthorName ?: null,
            ':comm_author_email' => $commAuthorEmail ?: null,
            ':comm_author_affiliation' => $commAuthorAffiliation ?: null,
            ':presentation_preference' => $presentationPref,
            ':agreed' => $agreed,
        ]);

        $safeName = preg_replace('/[\r\n]+/', ' ', $fullName);
        $subject  = CONF_NAME . " Abstract Submission - $tempId - $safeName";
        $message  = "NEW ABSTRACT SUBMISSION — " . CONF_NAME . "\n\n";
        $message .= "Abstract ID:       $tempId\n";
        $message .= "Name:              $fullName\n";
        $message .= "Gender:            $gender\n";
        $message .= "E-mail:            $email\n";
        $message .= "Mobile:            $mobile\n";
        $message .= "Designation:       $designation\n";
        $message .= "Department:        $department\n";
        $message .= "Institute:         $institute\n";
        $message .= "Address:           $address\n";
        $message .= "Country:           $country\n";
        $message .= "Title:             $abstractTitle\n";
        $message .= "Presentation:      $presentationPref\n";
        $message .= "File:              " . ($abstractFile ?: 'N/A') . "\n";
        if ($hasCommAuthor) {
            $message .= "Corresponding:     $commAuthorName ($commAuthorEmail), $commAuthorAffiliation\n";
        }
        $message .= "Submitted:         " . date('Y-m-d H:i:s') . "\n";

        foreach (NOTIFY_EMAILS as $notifyEmail) {
            sendConferenceMail($notifyEmail, $subject, $message, $email);
        }

        // Modern HTML Confirmation Email to Submitting Author
        $confirmSubject = '[' . CONF_NAME . "] Abstract Received — $tempId";
        $inner = '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#24292f;">Dear <strong>' . htmlspecialchars($safeName, ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
               . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#24292f;">Thank you for submitting your abstract to <strong>' . htmlspecialchars(CONF_FULL_NAME, ENT_QUOTES, 'UTF-8') . ' (' . CONF_NAME . ')</strong>.</p>'
               . '<div style="background:#f6f8fa;border:1px solid #d0d7de;border-radius:6px;padding:14px 16px;margin:16px 0;font-size:13px;line-height:1.75;color:#24292f;">'
               . '<strong>Abstract ID:</strong> <span style="font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:14px;color:#7A1216;font-weight:800;">' . htmlspecialchars($tempId, ENT_QUOTES, 'UTF-8') . '</span><br>'
               . '<strong>Status:</strong> <span style="display:inline-block;background:#FFFBEB;color:#92400E;border:1px solid #FDE68A;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;">PENDING REVIEW</span><br>'
               . '<strong>Title:</strong> ' . htmlspecialchars($abstractTitle, ENT_QUOTES, 'UTF-8') . '<br>'
               . '<strong>Presentation:</strong> ' . htmlspecialchars($presentationPref, ENT_QUOTES, 'UTF-8') . '<br>'
               . '<strong>Conference Dates:</strong> ' . htmlspecialchars(CONF_DATES, ENT_QUOTES, 'UTF-8') . '<br>'
               . '<strong>Venue:</strong> ' . htmlspecialchars(CONF_VENUE, ENT_QUOTES, 'UTF-8') . '</div>'
               . '<p style="margin:0 0 18px;font-size:13px;line-height:1.6;color:#57606a;">Please save this Abstract ID — you can use it during registration and also to sign in to the Participant Portal to track review status.</p>'
               . '<div style="text-align:center;margin:20px 0 6px;">'
               . '<a href="https://icnhaem2027.com/portal" style="display:inline-block;background:#7A1216;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;padding:10px 22px;border-radius:6px;">Track Status on Portal</a>'
               . '</div>';

        $confirmHtml = buildModernEmailHtml('Abstract Received', $inner);
        sendConferenceMail($email, $confirmSubject, $confirmHtml, '', true);
        if ($hasCommAuthor && $commAuthorEmail !== '' && $commAuthorEmail !== $email) {
            sendConferenceMail($commAuthorEmail, $confirmSubject, $confirmHtml, '', true);
        }

        registerDeviceToken($pdo, $email, $linkedUid);
        $_SESSION['last_submit'] = $now;

        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'success' => true,
            'temp_id' => $tempId,
            'message' => "Thank you for submitting your abstract! Your Abstract ID ($tempId) has been mailed to you.",
        ]);
        exit;
    } catch (Throwable $ex) {
        error_log('ICNHAEM abstract error: ' . $ex->getMessage());
        fail(['A server error occurred. Please try again later or contact ' . SITE_EMAIL . '.'], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['csrf'])) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['csrf_token' => $csrfToken]);
        exit;
    }
    header('Location: ../abstract', true, 302);
    exit;
}
