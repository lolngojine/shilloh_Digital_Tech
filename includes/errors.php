<?php
// What visitors see when something breaks. Technical details go to the server log only,
// next to the same reference number the visitor sees. Loaded first by bootstrap.php.
declare(strict_types=1);

// Uses no database or login session, because either may be what failed.
function error_page(int $status, string $title, string $message, string $ref = '', string $details = ''): void
{
    while (ob_get_level() > 0) ob_end_clean(); // drop any half-finished page
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        if ($status === 503) header('Retry-After: 300');
    } ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title) ?> | Shilloh Digital Tech</title>
<link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body>
<header class="site-header">
  <div class="wrap bar">
    <a class="brand" href="<?= e(url()) ?>"><span class="mark" aria-hidden="true">S</span>Shilloh Digital Tech</a>
  </div>
</header>
<main class="auth-box">
  <h1><?= e($title) ?></h1>
  <p><?= e($message) ?></p>
  <div class="button-row">
    <a class="btn" href="">Try again</a>
    <a class="btn btn-outline" href="<?= e(url()) ?>">Go to the home page</a>
  </div>
  <?php if ($ref !== ''): ?><p class="more"><small>If it keeps happening, contact us and give this reference: <strong><?= e($ref) ?></strong></small></p><?php endif ?>
  <?php if ($details !== ''): ?><pre class="keep-lines"><?= e($details) ?></pre><?php endif ?>
</main>
</body>
</html>
<?php }

function report_error(Throwable $ex): void
{
    global $config;
    $ref = strtoupper(bin2hex(random_bytes(4)));
    error_log("[ref $ref] " . ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . ($_SERVER['SCRIPT_NAME'] ?? '') . ' ' . $ex);
    $details = !empty($config['debug']) ? (string)$ex : '';

    // Cannot connect, wrong login, or the database or its tables are missing.
    $dbCodes = [1040, 1044, 1045, 1049, 1146, 2002, 2006, 2013];
    if ($ex instanceof PDOException && in_array((int)($ex->errorInfo[1] ?? $ex->getCode()), $dbCodes, true)) {
        error_log("[ref $ref] The database is not ready. Start MySQL, check config.php, then open install.php.");
        error_page(503, 'We will be back shortly', 'The site is temporarily unavailable. Please try again in a few minutes.', $ref, $details);
    } else {
        error_page(500, 'Something went wrong', 'Sorry, we could not complete that. The problem has been recorded. Please try again.', $ref, $details);
    }
}

ob_start(); // hold the page back until it is complete, so a crash never shows half of it
set_exception_handler('report_error');
register_shutdown_function(function () { // fatal errors do not reach the exception handler
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        report_error(new ErrorException($err['message'], 0, $err['type'], $err['file'], $err['line']));
    }
});
