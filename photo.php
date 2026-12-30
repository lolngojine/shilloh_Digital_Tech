<?php
// Sends a profile photo to a signed-in person. Students see their own photo and the team's,
// never other students', so photos cannot be collected by trying every id.
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/photos.php';

$viewer = current_user();
$p = $viewer ? row('SELECT id, role, photo FROM users WHERE id = ?', [query_id()]) : null;
$allowed = $p && ($p['id'] === $viewer['id'] || !is_learner($viewer) || !is_learner($p));
$path = $allowed && $p['photo'] && preg_match('/^\d+-[0-9a-f]{16}\.(jpg|png|webp)$/D', $p['photo'], $m) ? PHOTO_DIR . '/' . $p['photo'] : null;

if (!$path || !is_file($path)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$m[1]]);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=31536000, immutable'); // the address changes with each new photo
header('Content-Security-Policy: default-src \'none\'');
readfile($path);
