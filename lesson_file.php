<?php
// Sends a lesson's file to someone who may study the training: an enrolled student, its team, or an admin.
// Files live in uploads/lessons, which the web server never serves directly.
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/courses.php';

$l = row('SELECT l.*, m.training_id FROM lessons l JOIN course_modules m ON m.id = l.module_id WHERE l.id = ?', [query_id()]);
$ok = $l && $l['file'] && preg_match(LESSON_FILE_PATTERN, $l['file'], $m) && isset(LESSON_FILES[$m[1]])
    && can_study(current_user(), $l['training_id']) && is_file($path = LESSON_DIR . '/' . $l['file']);
if (!$ok) {
    http_response_code(404);
    exit;
}
[$type, $inline] = LESSON_FILES[$m[1]];
$name = $l['file_name'] ?: 'lesson.' . $m[1];
header('Content-Type: ' . $type);
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^\x20-\x7E]|["\\\\]/', '_', $name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('Cache-Control: private, max-age=3600');
if ($inline) {
    header_remove('X-Frame-Options');
    header('X-Frame-Options: SAMEORIGIN'); // so a PDF can be shown inside the lesson page
}
header('Content-Security-Policy: ' . ($m[1] === 'pdf' ? "frame-ancestors 'self'" : "default-src 'none'; frame-ancestors 'self'"));
session_write_close(); // a long video download should not hold up the person's other pages

// Videos ask for one part at a time when the learner skips ahead.
$size = filesize($path);
$start = 0;
$end = $size - 1;
header('Accept-Ranges: bytes');
if (preg_match('/^bytes=(\d*)-(\d*)$/D', $_SERVER['HTTP_RANGE'] ?? '', $r) && ($r[1] !== '' || $r[2] !== '')) {
    if ($r[1] === '') $start = max(0, $size - (int)$r[2]); // the last n bytes
    else {
        $start = (int)$r[1];
        if ($r[2] !== '') $end = min($end, (int)$r[2]);
    }
    if ($start > $end) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        exit;
    }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
header('Content-Length: ' . ($end - $start + 1));
$fh = fopen($path, 'rb');
fseek($fh, $start);
for ($left = $end - $start + 1; $left > 0 && !feof($fh); $left -= strlen($chunk)) {
    echo $chunk = (string)fread($fh, min(65536, $left));
}
fclose($fh);
