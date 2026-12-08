<?php
// Serves PDFs from sources/ and readings/, and the plan's fonts from assets/fonts/, to a logged-in reader only. Supports byte ranges.
require __DIR__ . '/auth.php';
require_login_or_403();

$rel = (string) ($_GET['f'] ?? '');
$isFont = (bool) preg_match('#^assets/fonts/[A-Za-z0-9_-]+\.ttf$#', $rel);
if (!$isFont && !preg_match('#^(sources|readings)/[A-Za-z0-9_./-]+\.pdf$#', $rel) || strpos($rel, '..') !== false) {
    http_response_code(404); exit('Not found.');
}
$base = realpath(__DIR__);
$path = realpath(__DIR__ . '/' . $rel);
if ($path === false || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
    http_response_code(404); exit('Not found.');
}

$size = filesize($path);
$start = 0; $end = $size - 1;
header('Content-Type: ' . ($isFont ? 'font/ttf' : 'application/pdf'));
header('Content-Disposition: inline; filename="' . basename($path) . '"');
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=' . ($isFont ? 2592000 : 86400));
header('X-Robots-Tag: noindex, nofollow');
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
    if ($m[1] !== '') { $start = (int) $m[1]; if ($m[2] !== '') $end = min((int) $m[2], $size - 1); }
    elseif ($m[2] !== '') { $start = max(0, $size - (int) $m[2]); }
    if ($start > $end || $start >= $size) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
header('Content-Length: ' . ($end - $start + 1));
$fh = fopen($path, 'rb');
fseek($fh, $start);
$left = $end - $start + 1;
while ($left > 0 && !feof($fh)) {
    $chunk = fread($fh, min(1 << 20, $left));
    echo $chunk; $left -= strlen($chunk);
    flush();
}
fclose($fh);
