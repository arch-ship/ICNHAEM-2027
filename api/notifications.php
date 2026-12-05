<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/security.php';

sendSecurityHeaders(true);
startSecureSession('Lax', 3600);

try {
    $pdo = getDB();
    // Try restoring 14-day rolling session silently
    restoreRememberSession($pdo);

    $userId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    $email  = !empty($_SESSION['user_email']) ? strtolower(trim((string)$_SESSION['user_email'])) : '';

    // Even if logged out (e.g., after 14 days), check private device token cookie
    if (!$userId && $email === '') {
        $dev = getDeviceTokenRecord($pdo);
        if ($dev) {
            $email  = strtolower(trim((string)($dev['email'] ?? '')));
            $userId = !empty($dev['user_id']) ? (int)$dev['user_id'] : null;
        }
    }

    if (!$userId && $email === '') {
        echo json_encode(['has_accepted' => false, 'accepted_abstracts' => []]);
        exit;
    }

    if ($userId && $email !== '') {
        $stmt = $pdo->prepare("SELECT temp_id, full_abstract_id, abstract_title
                               FROM abstracts
                               WHERE status = 'accepted' AND (user_id = :uid OR LOWER(email) = LOWER(:em))
                               ORDER BY created_at DESC LIMIT 5");
        $stmt->execute([':uid' => $userId, ':em' => $email]);
    } elseif ($userId) {
        $stmt = $pdo->prepare("SELECT temp_id, full_abstract_id, abstract_title
                               FROM abstracts
                               WHERE status = 'accepted' AND user_id = :uid
                               ORDER BY created_at DESC LIMIT 5");
        $stmt->execute([':uid' => $userId]);
    } else {
        $stmt = $pdo->prepare("SELECT temp_id, full_abstract_id, abstract_title
                               FROM abstracts
                               WHERE status = 'accepted' AND LOWER(email) = LOWER(:em)
                               ORDER BY created_at DESC LIMIT 5");
        $stmt->execute([':em' => $email]);
    }

    $rows = $stmt->fetchAll();
    $list = [];
    foreach ($rows as $r) {
        $list[] = [
            'id'    => $r['full_abstract_id'] ?: $r['temp_id'],
            'title' => mb_substr((string)$r['abstract_title'], 0, 90),
        ];
    }

    echo json_encode([
        'has_accepted'       => count($list) > 0,
        'logged_in'          => !empty($_SESSION['user_id']),
        'accepted_abstracts' => $list,
    ]);
} catch (Throwable $ex) {
    error_log('ICNHAEM notifications error: ' . $ex->getMessage());
    echo json_encode(['has_accepted' => false, 'accepted_abstracts' => []]);
}
