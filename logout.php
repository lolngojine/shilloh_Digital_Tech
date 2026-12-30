<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
if (is_post()) {
    $_SESSION = [];
    session_regenerate_id(true);
}
redirect('');
