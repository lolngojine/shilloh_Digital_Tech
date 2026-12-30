<?php
// Loaded first by every page: settings, database, login session and helpers.
declare(strict_types=1);

const ROOT = __DIR__ . '/..';
const PATHWAYS = ['Red Hat Academy', 'IBM SkillsBuild', 'JKUAT', 'Shilloh Digital Tech'];
const SELF_PACED = 'Self-paced'; // learners join straight away and work through the course content in their own time
const CLASS_MODES = ['Online', 'In person', 'Online and in person']; // for a class session
const MODES = [...CLASS_MODES, SELF_PACED]; // for a whole training
const TOPICS = ['Mentorship', 'Choosing a course or certification', 'Help with a lab or project', 'CV and interview preparation', 'Corporate or group training', 'Something else'];
const WEEKDAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
const MIN_PASSWORD = 10;
// Role => name, and what the person can do. The order is the same as in the database.
const ROLES = [
    'owner' => ['Owner', 'everything an admin can do, and manages the admins'],
    'admin' => ['Admin', 'manages people, trainings, sessions and bookings'],
    'instructor' => ['Instructor', 'admits students to their trainings and marks attendance'],
    'trainer' => ['Trainer', 'sees the students in their trainings and marks attendance'],
    'mentor' => ['Mentor', 'follows the progress of students in their trainings'],
    'investor' => ['Investor', 'sees the progress report, without student names'],
    'class_rep' => ['Class representative', 'a student who also marks attendance for their class'],
    'student' => ['Student', 'joins trainings and books appointments'],
];
const TEACHING_ROLES = ['instructor', 'trainer', 'mentor']; // work in the trainings an admin assigns them to

date_default_timezone_set('Africa/Nairobi');

$config = is_file(ROOT . '/config.php') ? require ROOT . '/config.php' : [];
ini_set('display_errors', !empty($config['debug']) ? '1' : '0');
ini_set('log_errors', '1');

require __DIR__ . '/errors.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

// ---------- Addresses ----------

// The folder the site lives in ("" or "/shilloh"), so links work wherever it is installed.
function base_path(): string
{
    static $base = null;
    if ($base === null) {
        $script = str_replace('\\', '/', (string)realpath($_SERVER['SCRIPT_FILENAME']));
        $root = str_replace('\\', '/', (string)realpath(ROOT));
        $inside = substr($script, strlen($root)); // e.g. /admin/index.php
        $base = substr($_SERVER['SCRIPT_NAME'], 0, -strlen($inside)) ?: '';
    }
    return $base;
}
// Encoded, because browsers ignore a login cookie whose path has a raw space ("/jane mugi").
function url(string $path = ''): string { return str_replace('%2F', '/', rawurlencode(base_path())) . '/' . $path; }
// CSS and JavaScript addresses change when the file does, so browsers never show an old copy.
function asset(string $path): string { return url($path) . '?v=' . (int)@filemtime(ROOT . '/' . $path); }
function is_https(): bool { return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }
function full_url(string $path): string { return (is_https() ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . url($path); }
function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}
function this_page(): string
{
    return ltrim(substr($_SERVER['SCRIPT_NAME'], strlen(base_path())), '/') . (query_id() ? '?id=' . query_id() : '');
}
function not_found(): never
{
    http_response_code(404);
    require_once __DIR__ . '/layout.php';
    public_header('Page not found');
    echo '<section class="section"><div class="wrap"><h1>Page not found</h1><p>It may have been moved or removed.</p><a class="btn" href="' . url() . '">Go to the home page</a></div></section>';
    public_footer();
    exit;
}

// ---------- Database ----------

function connect(array $c, bool $withDb = true): PDO
{
    $dsn = 'mysql:host=' . ($c['db_host'] ?? '127.0.0.1') . ($withDb ? ';dbname=' . ($c['db_name'] ?? '') : '') . ';charset=utf8mb4';
    $pdo = new PDO($dsn, $c['db_user'] ?? '', $c['db_pass'] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+03:00'"); // Nairobi, same as PHP
    return $pdo;
}
function db(): PDO
{
    static $pdo = null;
    global $config;
    return $pdo ??= connect($config);
}
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function rows(string $sql, array $params = []): array { return q($sql, $params)->fetchAll(); }
function row(string $sql, array $params = []): ?array { return q($sql, $params)->fetch() ?: null; }
function val(string $sql, array $params = []): mixed { return q($sql, $params)->fetchColumn(); }
function is_duplicate(PDOException $ex): bool { return ($ex->errorInfo[1] ?? 0) === 1062; }

// Runs $work in a transaction, undoing everything if it fails.
function transaction(callable $work): mixed
{
    db()->beginTransaction();
    try {
        $result = $work();
        db()->commit();
        return $result;
    } catch (Throwable $ex) {
        db()->rollBack();
        throw $ex;
    }
}

// ---------- Text and dates ----------

function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function when(string $dt): string { return date('D j M Y, H:i', strtotime($dt)); }
function day(?string $d): string { return $d ? date('j M Y', strtotime($d)) : ''; }
function date_range(array $t): string
{
    if (!$t['starts_on']) return ($t['mode'] ?? '') === SELF_PACED ? 'Start any time' : 'Dates to be announced';
    return day($t['starts_on']) . ($t['ends_on'] ? ' to ' . day($t['ends_on']) : '');
}
function fee(?int $kes): string { return $kes === null ? '' : ($kes === 0 ? 'Free' : 'KES ' . number_format($kes)); }
function plural(int $n, string $word): string { return "$n $word" . ($n === 1 ? '' : 's'); }
function whatsapp(?string $phone): ?string
{
    $n = preg_replace('/\D/', '', (string)$phone);
    if (preg_match('/^0\d{9}$/', $n)) $n = '254' . substr($n, 1);
    return strlen($n) >= 10 ? "https://wa.me/$n" : null;
}
// "0712 345 678", "+254 712 345 678" and "712345678" all become "254712345678".
// Numbers from other countries need their + code. Returns null for anything else.
function normal_phone(?string $v): ?string
{
    $v = trim((string)$v);
    $n = preg_replace('/\D/', '', $v);
    if (preg_match('/^(?:254|0)?([17]\d{8})$/D', $n, $m)) return '254' . $m[1];
    if (str_starts_with($v, '+') && preg_match('/^[1-9]\d{9,14}$/D', $n) && !str_starts_with($n, '254')) return $n;
    return null;
}
// "254712345678" => "+254 712 345 678"
function show_phone(string $n): string
{
    return preg_match('/^254(\d{3})(\d{3})(\d{3})$/D', $n, $m) ? "+254 $m[1] $m[2] $m[3]" : "+$n";
}

// ---------- Reading form input ----------

function post(string $key, int $max = 190): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}
// Passwords are read as typed: no trimming or shortening.
function post_raw(string $key): string { return is_string($_POST[$key] ?? null) ? $_POST[$key] : ''; }
function post_int(string $key): ?int
{
    $v = filter_var(post($key), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000000]]);
    return $v === false ? null : $v;
}
function query_str(string $key): string { return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : ''; }
function query_id(): int { return max(0, (int)filter_var(query_str('id'), FILTER_VALIDATE_INT)); }
function valid_date(string $v, string $format = 'Y-m-d'): ?DateTimeImmutable
{
    $d = DateTimeImmutable::createFromFormat('!' . $format, $v);
    return $d && $d->format($format) === $v ? $d : null;
}
function valid_url(string $v): bool { return preg_match('~^https?://~i', $v) && filter_var($v, FILTER_VALIDATE_URL) !== false; }
function posted_weekdays(): array
{
    $days = array_map('intval', array_filter((array)($_POST['days'] ?? []), 'is_string'));
    return array_values(array_intersect(array_keys(WEEKDAYS), $days));
}
// ---------- Names ----------
// Names are kept in parts, exactly as typed, because certificates are printed from them.
// users.name holds the full name joined up, for everywhere else on the site.

const NAME_PARTS = ['first_name' => 'First name', 'middle_name' => 'Middle name', 'last_name' => 'Surname'];
const NAME_MAX = 60;

function full_name(array $p): string
{
    return implode(' ', array_filter([$p['first_name'] ?? '', $p['middle_name'] ?? '', $p['last_name'] ?? ''], 'strlen'));
}
// Text that is not valid UTF-8 gets "?" in place of the bad bytes, which name_error() then turns down.
function clean_name(string $v): string { return mb_substr(trim(preg_replace('/\s+/u', ' ', mb_scrub($v, 'UTF-8'))), 0, NAME_MAX); }
// Returns the problem with one part of a name, or null when it is fine.
function name_error(string $key, string $v): ?string
{
    $label = strtolower(NAME_PARTS[$key]);
    if ($v === '') return $key === 'middle_name' ? null : "Enter the $label.";
    if (!preg_match('/^[\p{L}\p{M}][\p{L}\p{M}\'’ .-]*$/uD', $v)) return "Use only letters, spaces, hyphens and apostrophes in the $label.";
    return null;
}
// Reads the three name fields from a form. Problems are added to $errors.
function posted_name(array &$errors): array
{
    $p = [];
    foreach (array_keys(NAME_PARTS) as $k) {
        $p[$k] = clean_name(post($k, 200));
        if ($err = name_error($k, $p[$k])) $errors[$k] = $err;
    }
    $p['name'] = full_name($p);
    return $p;
}
// For old full names with no parts: first word, last word, and everything between.
function split_name(string $full): array
{
    $w = preg_split('/\s+/u', trim($full)) ?: [''];
    $first = array_shift($w);
    $last = array_pop($w) ?? '';
    return ['first_name' => clean_name($first), 'middle_name' => clean_name(implode(' ', $w)), 'last_name' => clean_name($last)];
}

// Returns field name => message, empty when the password is fine.
function password_errors(string $pw, string $again): array
{
    if (strlen($pw) < MIN_PASSWORD) return ['password' => 'Use a password of at least ' . MIN_PASSWORD . ' characters.'];
    if (strlen($pw) > 72) return ['password' => 'Use a password of at most 72 characters.'];
    return $pw === $again ? [] : ['password2' => 'The two passwords do not match.'];
}

// ---------- Login session, messages and form protection ----------

ini_set('session.use_strict_mode', '1');
session_name('shilloh');
session_set_cookie_params(['path' => url(), 'httponly' => true, 'samesite' => 'Lax', 'secure' => is_https()]);
session_start();

function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'][] = [$type, $msg]; }
function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }

// True when a form was submitted. Rejects forms that did not come from this site.
function is_post(): bool
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return false;
    // PHP throws the whole form away when an upload is over its size limit.
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('That was too large to send, so nothing was saved. Try a smaller file.', 'error');
        redirect(this_page());
    }
    if (!hash_equals(csrf_token(), post('csrf'))) {
        flash('For your security, that form timed out and nothing was saved. Please fill it in again.', 'error');
        redirect(this_page());
    }
    return true;
}
// Only lets "next" point at a page inside this site.
function safe_next(string $v): ?string
{
    return preg_match('~^[a-z][a-z0-9_/]*\.php(\?id=\d+)?$~D', $v) ? $v : null;
}

function login(array $user): void
{
    session_regenerate_id(true);
    unset($_SESSION['csrf']);
    $_SESSION['uid'] = $user['id'];
    $_SESSION['pw'] = hash('sha256', $user['password_hash']);
    q('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
}
// Checked against the database on every page, so suspending someone or
// changing a password signs them out straight away.
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (isset($_SESSION['uid'])) {
            $u = row("SELECT * FROM users WHERE id = ? AND status = 'active'", [$_SESSION['uid']]);
            if ($u && $u['password_hash'] && hash_equals(hash('sha256', $u['password_hash']), $_SESSION['pw'] ?? '')) $user = $u;
            else unset($_SESSION['uid'], $_SESSION['pw']);
        }
    }
    return $user;
}
function is_admin(?array $u): bool { return $u && in_array($u['role'], ['owner', 'admin'], true); }
// Class representatives are students with one extra job, so they can do everything a student can.
function is_learner(?array $u): bool { return $u && in_array($u['role'], ['student', 'class_rep'], true); }
function home_for(array $u): string
{
    return match (true) {
        is_admin($u) => 'admin/index.php',
        is_learner($u) => 'student/index.php',
        $u['role'] === 'investor' => 'team/report.php',
        default => 'team/index.php',
    };
}
function require_login(): array
{
    return current_user() ?? redirect('login.php?next=' . urlencode(this_page()));
}
function require_student(): array
{
    $u = require_login();
    if (!is_learner($u)) {
        flash('That page is for student accounts.', 'error');
        redirect(home_for($u));
    }
    return $u;
}
function require_admin(): array
{
    $u = require_login();
    if (!is_admin($u)) redirect(home_for($u));
    return $u;
}
// Instructors, trainers, mentors and class representatives. Admins may open these pages too.
function require_class_role(): array
{
    $u = require_login();
    if (!is_admin($u) && $u['role'] !== 'class_rep' && !in_array($u['role'], TEACHING_ROLES, true)) redirect(home_for($u));
    return $u;
}
// Is this training one of theirs? Checked on every page that shows a class. Admins see every training.
function in_class(array $u, int $trainingId): bool
{
    if (is_admin($u)) return (bool)val('SELECT 1 FROM trainings WHERE id = ?', [$trainingId]);
    return (bool)($u['role'] === 'class_rep'
        ? val("SELECT 1 FROM enrolments WHERE training_id = ? AND student_id = ? AND status = 'approved'", [$trainingId, $u['id']])
        : val('SELECT 1 FROM training_staff WHERE training_id = ? AND user_id = ?', [$trainingId, $u['id']]));
}
// Instructors and trainers run their own classes: they schedule them, post notices, set and mark assignments.
// Mentors and class representatives only follow along.
function can_teach(array $u, int $trainingId): bool
{
    return in_class($u, $trainingId) && (is_admin($u) || in_array($u['role'], ['instructor', 'trainer'], true));
}
function audit(string $action): void
{
    q('INSERT INTO audit_log (user_name, action) VALUES (?, ?)', [current_user()['name'] ?? 'System', mb_substr($action, 0, 255)]);
}
// Lets someone who typed a correct one-time code choose a password. Only a hash is stored.
function password_page(int $userId): string
{
    $token = bin2hex(random_bytes(32));
    q('REPLACE INTO user_tokens (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL 1 HOUR)', [$userId, hash('sha256', $token)]);
    return 'set_password.php?token=' . $token;
}

// ---------- Bookings ----------
// Each returns an error message, or null when it worked.

function enrol(int $trainingId, int $studentId, string $status): ?string
{
    return transaction(function () use ($trainingId, $studentId, $status) {
        // FOR UPDATE makes requests wait their turn, so two people cannot take the last seat.
        $t = row('SELECT * FROM trainings WHERE id = ? FOR UPDATE', [$trainingId]);
        if (!$t || ($status === 'pending' && $t['status'] !== 'open')) return 'This training is not open for enrolment.';
        if (val('SELECT 1 FROM enrolments WHERE training_id = ? AND student_id = ?', [$trainingId, $studentId])) return 'Already enrolled in this training.';
        if ($t['capacity'] !== null && val('SELECT COUNT(*) FROM enrolments WHERE training_id = ?', [$trainingId]) >= $t['capacity']) return 'This training is full.';
        q('INSERT INTO enrolments (training_id, student_id, status) VALUES (?, ?, ?)', [$trainingId, $studentId, $status]);
        return null;
    });
}
function book_seat(int $sessionId, int $studentId): ?string
{
    return transaction(function () use ($sessionId, $studentId) {
        $s = row("SELECT * FROM class_sessions WHERE id = ? AND training_id IS NULL AND status = 'scheduled' AND starts_at > NOW() FOR UPDATE", [$sessionId]);
        if (!$s) return 'This session is no longer open for booking.';
        if (val('SELECT 1 FROM session_bookings WHERE session_id = ? AND student_id = ?', [$sessionId, $studentId])) return 'You already have a seat in this session.';
        if ($s['capacity'] !== null && val('SELECT COUNT(*) FROM session_bookings WHERE session_id = ?', [$sessionId]) >= $s['capacity']) return 'This session is full.';
        q('INSERT INTO session_bookings (session_id, student_id) VALUES (?, ?)', [$sessionId, $studentId]);
        return null;
    });
}
function book_slot(int $slotId, int $studentId, string $topic, string $notes): ?string
{
    $slot = row('SELECT * FROM slots WHERE id = ? AND starts_at > NOW()', [$slotId]);
    if (!$slot) return 'That time is no longer available. Please choose another.';
    try {
        q('INSERT INTO appointments (slot_id, student_id, starts_at, minutes, topic, notes) VALUES (?, ?, ?, ?, ?, ?)',
            [$slotId, $studentId, $slot['starts_at'], $slot['minutes'], $topic, $notes ?: null]);
        return null;
    } catch (PDOException $ex) {
        if (is_duplicate($ex)) return 'Someone has just taken that time. Please choose another.';
        throw $ex;
    }
}
