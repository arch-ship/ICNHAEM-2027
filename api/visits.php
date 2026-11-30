<?php
header('X-Content-Type-Options: nosniff');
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

$dir  = dirname(__DIR__) . '/uploads';
$file = $dir . '/visits.txt';

if (!is_dir($dir)) {
    @mkdir($dir, 0755, true);
}

$count = 0;
$fp = @fopen($file, 'c+');
if ($fp) {
    if (flock($fp, LOCK_EX)) {
        $raw = stream_get_contents($fp);
        $count = (int)trim((string)$raw);
        if (empty($_SESSION['icnhaem_visited'])) {
            $count++;
            $_SESSION['icnhaem_visited'] = true;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string)$count);
            fflush($fp);
        }
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

echo json_encode(['visits' => max(1, $count)]);
