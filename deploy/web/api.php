<?php
// Progress storage: GET returns data/progress.json, POST replaces it. Login required.
require __DIR__ . '/auth.php';
require_login_or_403();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$dir  = __DIR__ . '/data';
$file = $dir . '/progress.json';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo is_file($file) ? file_get_contents($file) : '{}';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input', false, null, 0, 200000);
    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['start']) || !is_string($data['start'])
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['start'])
        || !isset($data['done']) || !is_array($data['done'])) {
        http_response_code(400);
        exit('{"error":"bad progress data"}');
    }
    $done = [];
    foreach ($data['done'] as $day => $v) {
        if (ctype_digit((string) $day) && (int) $day >= 1 && (int) $day <= 400 && $v) $done[(string) $day] = true;
    }
    $clean = ['start' => $data['start'], 'done' => (object) $done, 'saved' => gmdate('c')];
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    // keep the previous version as a backup, then write atomically
    if (is_file($file)) copy($file, $dir . '/progress.prev.json');
    $tmp = $file . '.tmp';
    file_put_contents($tmp, json_encode($clean, JSON_PRETTY_PRINT), LOCK_EX);
    rename($tmp, $file);
    echo json_encode(['ok' => true, 'saved' => $clean['saved']]);
    exit;
}

http_response_code(405);
echo '{"error":"method not allowed"}';
