<?php
// Create class sessions (one, or a repeating timetable), or edit one when ?id= is given.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/session_form.php';
session_form_page(require_admin(), false);
