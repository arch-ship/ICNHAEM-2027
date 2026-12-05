<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/mailer.php';

sendSecurityHeaders(false);
$csrfToken = startSecureSession('Lax', 3600);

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
    // ICNHAEM-ABS- is 12 characters, so the sequence starts at position 13.
    $stmt = $pdo->query("SELECT MAX(CAST(SUBSTRING(temp_id, 13) AS UNSIGNED)) AS max_num FROM abstracts");
    $row = $stmt->fetch();
    return 'ICNHAEM-ABS-' . str_pad((int)($row['max_num'] ?? 0) + 1, 4, '0', STR_PAD_LEFT);
}

function fail(array $errors, int $code = 400): void
{
    http_response_code($code);
    header('Content-Type: application/json');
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
        // Honeypot — real visitors never fill this hidden field.
        if (!empty($_POST['website'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
            exit;
        }
        $now = time();
        $pdoCheck = getDB();
        [$okUpload, $waitUpload] = rateLimitHit($pdoCheck, 'abstract_upload_ip', getClientIp(), 5, 3600, 3600);
        if (!$okUpload) {
            fail(['Too many abstract submissions from your network. Please wait ' . formatRetryWait($waitUpload) . '.'], 429);
        }
        if (isset($_SESSION['last_submit']) && ($now - $_SESSION['last_submit']) < 30) {
            fail(['Please wait a moment before submitting again.'], 429);
        }

        $fullName        = trim($_POST['full_name'] ?? '');
        $gender          = trim($_POST['gender'] ?? '');
        $email           = trim($_POST['email'] ?? '');
        $mobile          = trim($_POST['mobile'] ?? '');
        $designation     = trim($_POST['designation'] ?? '');
        $department      = trim($_POST['department'] ?? '');
        $institute       = trim($_POST['institute'] ?? '');
        $address         = trim($_POST['address'] ?? '');
        $country         = trim($_POST['country'] ?? '');
        $abstractTitle   = trim($_POST['abstract_title'] ?? '');
        $presentationPref = trim($_POST['presentation_preference'] ?? '');
        $agreed          = isset($_POST['agreed']) ? 1 : 0;

        $hasCommAuthor = ($_POST['comm_author_check'] ?? '0') === '1';
        $commAuthorName       = $hasCommAuthor ? trim($_POST['comm_author_name'] ?? '') : '';
        $commAuthorEmail      = $hasCommAuthor ? trim($_POST['comm_author_email'] ?? '') : '';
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
            $errors[] = 'An abstract Word document is required.';
        }

        if ($errors) fail($errors);

        $pdo = getDB();
        $tempId = generateTempId($pdo);
        $ext = pathinfo($abstractFile, PATHINFO_EXTENSION);
        $newName = $tempId . '.' . $ext;
        $oldPath = ABSTRACT_UPLOAD_DIR . $abstractFile;
        if (file_exists($oldPath)) {
            rename($oldPath, ABSTRACT_UPLOAD_DIR . $newName);
            $abstractFile = $newName;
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
            ':user_id' => !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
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
        $subject = CONF_NAME . " Abstract Submission - $tempId - $safeName";
        $message = "NEW ABSTRACT SUBMISSION — " . CONF_NAME . "\n\n";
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

        $headers = 'From: ' . SITE_EMAIL . "\r\n" .
                   'Reply-To: ' . SITE_EMAIL . "\r\n" .
                   "Content-Type: text/plain; charset=utf-8\r\n";
        foreach (NOTIFY_EMAILS as $notifyEmail) {
            sendConferenceMail($notifyEmail, $subject, $message, $email);
        }

        $confirmSubject = CONF_NAME . ": Abstract Received - $tempId";
        $confirmMessage = "Dear $safeName,\n\nThank you for submitting your abstract to " . CONF_FULL_NAME . " (" . CONF_NAME . ").\n\n";
        $confirmMessage .= "Your Abstract ID is: $tempId\n";
        $confirmMessage .= "Please quote this ID in all future correspondence.\n\n";
        $confirmMessage .= "Title: $abstractTitle\n";
        $confirmMessage .= "Presentation preference: $presentationPref\n\n";
        $confirmMessage .= "Conference: " . CONF_DATES . "\nVenue: " . CONF_VENUE . "\n\n";
        $confirmMessage .= "We will notify you of the review decision by e-mail.\n\nBest regards,\n" . CONF_NAME . " Organising Committee\n" . SITE_EMAIL . "\n";
        sendConferenceMail($email, $confirmSubject, $confirmMessage);

        $_SESSION['last_submit'] = $now;
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'temp_id' => $tempId]);
        exit;
    } catch (Throwable $ex) {
        error_log('ICNHAEM abstract error: ' . $ex->getMessage());
        fail(['A server error occurred. Please try again later or contact ' . SITE_EMAIL . '.'], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['csrf'])) {
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo json_encode(['csrf_token' => $csrfToken]);
        exit;
    }
    header('Location: ../abstract.html', true, 302);
    exit;
}
