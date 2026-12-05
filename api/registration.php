<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/mailer.php';

sendSecurityHeaders(false);
$csrfToken = startSecureSession('Lax', 3600);

/** Store an uploaded JPG/PNG/PDF using the detected MIME type, never the client's name. */
function handleUpload(string $key, string $prefix, array &$errors, string $customName = ''): string
{
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'application/pdf' => 'pdf',
    ];
    if (!isset($_FILES[$key]) || $_FILES[$key]['error'] !== UPLOAD_ERR_OK) {
        return '';
    }
    $file = $_FILES[$key];
    if ($file['size'] > 10 * 1024 * 1024) {
        $errors[] = ucfirst($prefix) . ' file must be under 10 MB.';
        return '';
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!isset($allowed[$mime])) {
        $errors[] = ucfirst($prefix) . ' must be a JPG, PNG or PDF file.';
        return '';
    }
    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
        $errors[] = 'The server could not store the upload. Please try again later.';
        return '';
    }
    $name = $customName ?: $prefix . '_' . time() . '_' . bin2hex(random_bytes(8));
    $name = preg_replace('/[^A-Za-z0-9_-]/', '_', $name) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . $name)) {
        $errors[] = 'The server could not store the upload. Please try again later.';
        return '';
    }
    return $name;
}

function generateRegTempId(PDO $pdo): string
{
    // ICNHAEM-REG- is 12 characters, so the sequence starts at position 13.
    $stmt = $pdo->query("SELECT MAX(CAST(SUBSTRING(reg_temp_id, 13) AS UNSIGNED)) AS max_num FROM registrations");
    $row = $stmt->fetch();
    return 'ICNHAEM-REG-' . str_pad((int)($row['max_num'] ?? 0) + 1, 4, '0', STR_PAD_LEFT);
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


if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['csrf'])) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode(['csrf_token' => $csrfToken]);
    exit;
}

/* ---------- Abstract ID lookup ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['lookup_abstract'])) {
    header('Content-Type: application/json');
    try {
        $id = trim((string)$_GET['lookup_abstract']);
        if ($id === '') {
            echo json_encode(['found' => false, 'error' => 'Please enter an abstract ID.']);
            exit;
        }
        $pdo = getDB();
        [$okLook, $waitLook] = rateLimitHit($pdo, 'lookup_abs_ip', getClientIp(), 20, 900, 900);
        if (!$okLook) {
            http_response_code(429);
            echo json_encode(['found' => false, 'error' => 'Too many lookup requests. Please wait ' . formatRetryWait($waitLook) . '.']);
            exit;
        }
        $stmt = $pdo->prepare("SELECT temp_id, full_abstract_id, full_name, abstract_title, comm_author_name
                               FROM abstracts WHERE temp_id = :id OR full_abstract_id = :id2 LIMIT 1");
        $stmt->execute([':id' => $id, ':id2' => $id]);
        $row = $stmt->fetch();
        if ($row) {
            echo json_encode([
                'found'  => true,
                'title'  => $row['abstract_title'],
                'author' => $row['comm_author_name'] ?: $row['full_name'],
            ]);
        } else {
            echo json_encode(['found' => false, 'error' => 'No abstract found with this ID.']);
        }
    } catch (Throwable $ex) {
        error_log('ICNHAEM lookup error: ' . $ex->getMessage());
        echo json_encode(['found' => false, 'error' => 'Lookup is temporarily unavailable.']);
    }
    exit;
}

/* ---------- Registration submission ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = [];
    try {
        $postedToken = $_POST['csrf_token'] ?? '';
        if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $postedToken)) {
            fail(['Invalid or expired session. Please refresh the page and try again.'], 403);
        }
        if (!empty($_POST['website'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
            exit;
        }
        $now = time();
        $pdoCheck = getDB();
        [$okRegUpload, $waitRegUpload] = rateLimitHit($pdoCheck, 'reg_upload_ip', getClientIp(), 5, 3600, 3600);
        if (!$okRegUpload) {
            fail(['Too many registration attempts from your network. Please wait ' . formatRetryWait($waitRegUpload) . '.'], 429);
        }
        if (isset($_SESSION['last_submit']) && ($now - $_SESSION['last_submit']) < 30) {
            fail(['Please wait a moment before submitting again.'], 429);
        }

        $fullName          = trim($_POST['full_name'] ?? '');
        $gender            = trim($_POST['gender'] ?? '');
        $email             = trim($_POST['email'] ?? '');
        $mobile            = trim($_POST['mobile'] ?? '');
        $designation       = trim($_POST['designation'] ?? '');
        $department        = trim($_POST['department'] ?? '');
        $institute         = trim($_POST['institute'] ?? '');
        $address           = trim($_POST['address'] ?? '');
        $country           = trim($_POST['country'] ?? '');
        $participationType = trim($_POST['participation_type'] ?? '');
        $themes            = (isset($_POST['themes']) && is_array($_POST['themes'])) ? implode(', ', array_map('strval', $_POST['themes'])) : '';
        $publishJournal    = trim($_POST['publish_journal'] ?? '');
        $abstractId        = trim($_POST['abstract_id'] ?? '');
        $feeCategory       = trim($_POST['fee_category'] ?? '');
        $feePaid           = trim($_POST['fee_paid'] ?? '');
        $currency          = trim($_POST['currency'] ?? 'INR');
        $paymentDate       = trim($_POST['payment_date'] ?? '');
        $transactionId     = trim($_POST['transaction_id'] ?? '');
        $agreed            = isset($_POST['agreed']) ? 1 : 0;

        if ($fullName === '') $errors[] = 'Full name is required.';
        if ($gender === '') $errors[] = 'Gender is required.';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid e-mail address is required.';
        if ($mobile === '') $errors[] = 'Mobile number is required.';
        if ($institute === '') $errors[] = 'Institute / organisation is required.';
        if ($country === '') $errors[] = 'Country is required.';
        if ($participationType === '') $errors[] = 'Participation type is required.';
        if ($publishJournal === '') $errors[] = 'Please select a publication option.';
        if ($publishJournal !== 'Registration without publication' && $abstractId === '') {
            $errors[] = 'Abstract ID is required when registering with publication.';
        }
        if ($feeCategory === '') $errors[] = 'Registration category is required.';
        if ($feePaid === '' || !is_numeric($feePaid)) $errors[] = 'A valid fee amount is required.';
        if ($paymentDate === '') $errors[] = 'Date of payment is required.';
        if ($transactionId === '') $errors[] = 'Payment transaction ID is required.';
        if (!$agreed) $errors[] = 'Please agree to the terms before submitting.';

        $noFile = function ($k) {
            return !isset($_FILES[$k]) || $_FILES[$k]['error'] === UPLOAD_ERR_NO_FILE;
        };
        $paymentProof = handleUpload('payment_proof', 'payment', $errors, 'PAY_' . $transactionId);
        if ($paymentProof === '' && $noFile('payment_proof')) {
            $errors[] = 'Payment proof upload is required.';
        }
        $isStudent = strpos($feeCategory, 'PhD') !== false;
        $studentDoc = $isStudent ? handleUpload('student_doc', 'student', $errors, 'ID_' . $transactionId) : '';
        if ($isStudent && $studentDoc === '' && $noFile('student_doc')) {
            $errors[] = 'A student proof document is required for PhD student registration.';
        }

        if ($errors) fail($errors);

        $pdo = getDB();
        $regTempId = generateRegTempId($pdo);

        $abstractTitle = '';
        if ($abstractId !== '') {
            try {
                $absStmt = $pdo->prepare("SELECT abstract_title FROM abstracts WHERE temp_id = :id OR full_abstract_id = :id2 LIMIT 1");
                $absStmt->execute([':id' => $abstractId, ':id2' => $abstractId]);
                $abstractTitle = (string)($absStmt->fetchColumn() ?: '');
            } catch (Throwable $e) {
                // Lookup is optional; continue with the submitted ID.
            }
        }

        $stmt = $pdo->prepare("INSERT INTO registrations
            (user_id, reg_temp_id, full_name, gender, email, mobile, designation, department, institute, address, country,
             participation_type, themes, publish_journal, abstract_id, fee_category, fee_paid, currency,
             payment_date, transaction_id, payment_proof, student_doc, agreed)
            VALUES
            (:user_id, :reg_temp_id, :full_name, :gender, :email, :mobile, :designation, :department, :institute, :address, :country,
             :participation_type, :themes, :publish_journal, :abstract_id, :fee_category, :fee_paid, :currency,
             :payment_date, :transaction_id, :payment_proof, :student_doc, :agreed)");
        $stmt->execute([
            ':user_id' => !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
            ':reg_temp_id' => $regTempId,
            ':full_name' => $fullName,
            ':gender' => $gender,
            ':email' => $email,
            ':mobile' => $mobile,
            ':designation' => $designation ?: null,
            ':department' => $department ?: null,
            ':institute' => $institute,
            ':address' => $address ?: null,
            ':country' => $country,
            ':participation_type' => $participationType,
            ':themes' => $themes ?: null,
            ':publish_journal' => $publishJournal ?: null,
            ':abstract_id' => $abstractId ?: null,
            ':fee_category' => $feeCategory,
            ':fee_paid' => $feePaid,
            ':currency' => $currency,
            ':payment_date' => $paymentDate,
            ':transaction_id' => $transactionId,
            ':payment_proof' => $paymentProof,
            ':student_doc' => $studentDoc ?: null,
            ':agreed' => $agreed,
        ]);

        $safeName = preg_replace('/[\r\n]+/', ' ', $fullName);
        $subject = CONF_NAME . " Registration - $safeName";
        $message = "NEW REGISTRATION — " . CONF_NAME . "\n\n";
        $message .= "Registration ID:   $regTempId\n";
        $message .= "Name:              $fullName\n";
        $message .= "Gender:            $gender\n";
        $message .= "E-mail:            $email\n";
        $message .= "Mobile:            $mobile\n";
        $message .= "Designation:       $designation\n";
        $message .= "Department:        $department\n";
        $message .= "Institute:         $institute\n";
        $message .= "Country:           $country\n";
        $message .= "Participation:     $participationType\n";
        $message .= "Themes:            $themes\n";
        $message .= "Publication:       $publishJournal\n";
        if ($abstractId !== '') $message .= "Abstract ID:       $abstractId\n";
        if ($abstractTitle !== '') $message .= "Abstract title:    $abstractTitle\n";
        $message .= "Category:          $feeCategory\n";
        $message .= "Fee paid:          $currency $feePaid\n";
        $message .= "Payment date:      $paymentDate\n";
        $message .= "Transaction ID:    $transactionId\n";
        $message .= "Payment proof:     " . ($paymentProof ?: 'N/A') . "\n";
        $message .= "Student proof:     " . ($studentDoc ?: 'N/A') . "\n";
        $message .= "Submitted:         " . date('Y-m-d H:i:s') . "\n";

        $headers = 'From: ' . SITE_EMAIL . "\r\n" .
                   'Reply-To: ' . SITE_EMAIL . "\r\n" .
                   "Content-Type: text/plain; charset=utf-8\r\n";
        foreach (NOTIFY_EMAILS as $notifyEmail) {
            sendConferenceMail($notifyEmail, $subject, $message, $email);
        }

        $confirmSubject = CONF_NAME . ": Registration Received - $regTempId";
        $confirmMessage = "Dear $safeName,\n\nThank you for registering for " . CONF_FULL_NAME . " (" . CONF_NAME . ").\n\n";
        $confirmMessage .= "Your temporary registration ID is: $regTempId\n";
        $confirmMessage .= "Please quote this ID in all future correspondence. We will review your payment details and share confirmation separately.\n\n";
        if ($abstractId !== '') $confirmMessage .= "Abstract ID: $abstractId\n";
        $confirmMessage .= "Fee paid: $currency $feePaid\nTransaction ID: $transactionId\n\n";
        $confirmMessage .= "Conference: " . CONF_DATES . "\nVenue: " . CONF_VENUE . "\n\n";
        $confirmMessage .= "Best regards,\n" . CONF_NAME . " Organising Committee\n" . SITE_EMAIL . "\n";
        sendConferenceMail($email, $confirmSubject, $confirmMessage);

        $_SESSION['last_submit'] = $now;
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'reg_temp_id' => $regTempId]);
        exit;
    } catch (Throwable $ex) {
        error_log('ICNHAEM registration error: ' . $ex->getMessage());
        fail(['A server error occurred. Please try again later or contact ' . SITE_EMAIL . '.'], 500);
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Location: ../registration.html', true, 302);
    exit;
}
