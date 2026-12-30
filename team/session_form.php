<?php
// Instructors and trainers schedule classes for the trainings they teach. The form is shared with admins.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/session_form.php';
session_form_page(require_class_role(), true);
