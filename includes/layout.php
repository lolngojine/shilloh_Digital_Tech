<?php
// Page header, footer and small pieces of HTML shared by all pages.
declare(strict_types=1);

// Small line drawings, 20 by 20. They sit beside text, so screen readers skip them.
const ICONS = [
    'home' => 'M3 9l7-6 7 6v8h-5v-5H8v5H3z',
    'calendar' => 'M3 5h14v12H3zM3 9h14M7 3v3M13 3v3',
    'clock' => 'M10 3a7 7 0 1 0 0 14a7 7 0 1 0 0-14M10 6v4l3 2',
    'book' => 'M4 3h12v14H6a2 2 0 0 1-2-2zM4 15a2 2 0 0 1 2-2h10',
    'screen' => 'M2 4h16v10H2zM7 17h6M10 14v3',
    'student' => 'M1.5 8L10 4l8.5 4L10 12zM5 10v4c2.5 2 7.5 2 10 0v-4',
    'people' => 'M7 4a3 3 0 1 0 0 6a3 3 0 1 0 0-6M2 17v-4h10v4M13 4a3 3 0 0 1 0 6M15 13h3v4',
    'person' => 'M10 3a3.5 3.5 0 1 0 0 7a3.5 3.5 0 1 0 0-7M4 17v-4h12v4',
    'mail' => 'M2 4h16v12H2zM2 5l8 6 8-6',
    'chart' => 'M3 3v14h14M7 14v-4M11 14V6M15 14V9',
    'search' => 'M9 3a6 6 0 1 0 0 12a6 6 0 1 0 0-12M13.5 13.5L17 17',
    'place' => 'M10 18c4-4.5 6-7.5 6-10a6 6 0 0 0-12 0c0 2.5 2 5.5 6 10M10 6v4M8 8h4',
    'price' => 'M3 3h7l7 7-7 7-7-7zM6.5 6.5h.01',
    'arrow' => 'M3 10h13M11 5l5 5-5 5',
    'video' => 'M2 5h11v10H2zM13 9l5-3v8l-5-3',
    'settings' => 'M3 5h14M3 10h14M3 15h14M7 3v4M13 8v4M9 13v4',
];
function icon(string $name): string
{
    return '<svg class="icon" viewBox="0 0 20 20" aria-hidden="true"><path d="' . ICONS[$name] . '"/></svg>';
}
// "Good morning, Jane", by the time in Nairobi. Used at the top of every portal's home page.
function greeting(array $u): string
{
    $hour = (int)date('G');
    $part = match (true) { $hour >= 5 && $hour < 12 => 'Good morning', $hour >= 12 && $hour < 17 => 'Good afternoon', default => 'Good evening' };
    $first = $u['first_name'] ?: explode(' ', $u['name'])[0];
    return $part . ', ' . $first;
}
function initials(string $name): string
{
    $words = preg_split('/\s+/', trim($name));
    return mb_strtoupper(mb_substr($words[0], 0, 1) . (count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
}
// The person's photo, or the first letters of their name when they have none. Decorative: the name is always beside it.
function avatar(array $person, string $class = ''): string
{
    $cls = trim("initials $class");
    if (empty($person['photo'])) return '<span class="' . $cls . '" aria-hidden="true">' . e(initials($person['name'])) . '</span>';
    // The file name changes with each upload, so it doubles as the cache key.
    return '<img class="' . $cls . '" src="' . url('photo.php?id=' . $person['id'] . '&amp;v=' . e(pathinfo($person['photo'], PATHINFO_FILENAME))) . '" alt="" loading="lazy">';
}

function head_html(string $title, bool $dashboard = false): void
{ ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | Shilloh Digital Tech</title>
<meta name="description" content="Book cybersecurity, AI and Linux training and one-to-one mentorship with Jane Mugi, IBM SkillsBuild trainer, Red Hat Academy instructor and JKUAT student mentor.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono&amp;family=IBM+Plex+Sans:wght@300;400;600&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
<?php if ($dashboard): ?><link rel="stylesheet" href="<?= asset('assets/css/dashboard.css') ?>">
<?php endif ?>
</head>
<?php }

function flashes(): void
{
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) {
        echo '<p class="notice ' . e($type) . '" role="' . ($type === 'error' ? 'alert' : 'status') . '">' . e($msg) . '</p>';
    }
    unset($_SESSION['flash']);
    if (!empty($_SESSION['codes'])) { // one-time codes that could not be emailed
        $codes = implode("\n", $_SESSION['codes']);
        echo '<div class="notice link-box"><label>The email could not be sent. Pass this on privately to each person. It is shown only once, and codes work for 3 days.'
            . '<textarea readonly rows="' . min(8, 2 * count($_SESSION['codes'])) . '">' . e($codes) . '</textarea></label>'
            . '<button class="btn btn-small" type="button" data-copy="' . e($codes) . '">Copy</button></div>';
        unset($_SESSION['codes']);
    }
}

function public_header(string $title): void
{
    $u = current_user();
    $here = this_page();
    head_html($title); ?>
<body>
<a class="skip" href="#top">Skip to content</a>
<header class="site-header">
  <div class="wrap bar">
    <a class="brand" href="<?= url() ?>"><span class="mark" aria-hidden="true">S</span>Shilloh Digital Tech</a>
    <button class="menu-btn" aria-expanded="false" aria-controls="nav">Menu</button>
    <nav id="nav" class="nav">
      <a href="<?= url('trainings.php') ?>"<?= $here === 'trainings.php' ? ' aria-current="page"' : '' ?>>Trainings</a>
      <a href="<?= url() ?>#about">About Jane</a>
      <a href="<?= url() ?>#mentorship">Mentorship</a>
      <a href="<?= url() ?>#contact">Contact</a>
      <?php if ($u): ?>
        <a href="<?= url(home_for($u)) ?>"><?= is_learner($u) ? 'My learning' : 'Dashboard' ?></a>
      <?php else: ?>
        <a href="<?= url('login.php') ?>"<?= $here === 'login.php' ? ' aria-current="page"' : '' ?>>Sign in</a>
      <?php endif ?>
      <?php if (!$u || is_learner($u)): ?><a class="btn btn-small" href="<?= url('student/book.php') ?>">Book an appointment</a><?php endif ?>
    </nav>
  </div>
</header>
<main id="top" tabindex="-1">
<?php
    if (!empty($_SESSION['flash'])) {
        echo '<div class="wrap page-notices">';
        flashes();
        echo '</div>';
    }
}

function public_footer(): void
{ ?>
</main>
<footer class="site-footer">
  <div class="wrap foot-top">
    <div>
      <a class="brand" href="<?= url() ?>"><span class="mark" aria-hidden="true">S</span>Shilloh Digital Tech</a>
      <p>Practical training in cybersecurity, AI and Linux, with one-to-one mentorship.</p>
    </div>
    <nav class="foot-links" aria-label="Footer">
      <strong>Explore</strong>
      <a href="<?= url('trainings.php') ?>">Trainings</a>
      <a href="<?= url() ?>#about">About Jane</a>
      <a href="<?= url() ?>#mentorship">Mentorship</a>
    </nav>
    <div class="foot-links">
      <strong>Contact</strong>
      <a href="<?= url() ?>#contact">Send a message</a>
      <a href="mailto:info@shillohdigitaltech.com">Email</a>
      <a href="https://wa.me/254742527442">WhatsApp</a>
    </div>
  </div>
  <div class="wrap foot">
    <p>&copy; <?= date('Y') ?> Shilloh Digital Tech. All rights reserved.</p>
    <p>IBM SkillsBuild and Red Hat Academy are trademarks of their respective owners.</p>
    <p>Built by Dantebrave-0742527442.</p>
  </div>
</footer>
<script src="<?= asset('assets/js/main.js') ?>"></script>
</body>
</html>
<?php }

// Signed-in pages: side menu plus content. $active is the menu item to highlight.
function app_header(string $title, string $active): void
{
    $u = current_user();
    $counts = [];
    if (is_admin($u)) {
        $menu = [
            'admin/index.php' => 'Overview',
            'admin/appointments.php' => 'Appointments',
            'admin/slots.php' => 'Available times',
            'admin/trainings.php' => 'Trainings',
            'admin/sessions.php' => 'Class sessions',
            'admin/students.php' => 'Students',
            'admin/team.php' => 'Team and roles',
            'admin/messages.php' => 'Messages',
            'team/report.php' => 'Progress report',
            'admin/settings.php' => 'Settings',
        ];
        $counts['admin/appointments.php'] = val("SELECT COUNT(*) FROM appointments WHERE status = 'pending' AND starts_at > NOW()");
        $counts['admin/messages.php'] = val('SELECT COUNT(*) FROM messages WHERE is_read = 0');
    } elseif ($u['role'] === 'investor') {
        $menu = ['team/report.php' => 'Progress report'];
    } elseif (!is_learner($u)) {
        $menu = ['team/index.php' => 'My classes'];
    } else {
        $menu = ['student/index.php' => 'My learning', 'student/book.php' => 'Book an appointment', 'trainings.php' => 'Find a training'];
    }
    if ($u['role'] === 'class_rep') $menu['team/index.php'] = 'My classes';
    if ($u['role'] !== 'investor') $menu['classroom.php'] = 'Online classes';
    $menu['account.php'] = 'My account';
    $icons = [
        'admin/index.php' => 'home', 'admin/appointments.php' => 'calendar', 'admin/slots.php' => 'clock', 'admin/trainings.php' => 'book',
        'admin/sessions.php' => 'screen', 'admin/students.php' => 'student', 'admin/team.php' => 'people', 'admin/messages.php' => 'mail',
        'team/report.php' => 'chart', 'team/index.php' => 'screen', 'student/index.php' => 'home', 'student/book.php' => 'calendar',
        'trainings.php' => 'search', 'account.php' => 'person', 'classroom.php' => 'video', 'admin/settings.php' => 'settings',
    ];
    head_html($title, dashboard: true); ?>
<body class="app">
<script>
// Runs before the page is drawn, so a closed menu does not flash open. Phones start with it closed.
try {
  if (matchMedia('(max-width: 860px)').matches || localStorage.getItem('menu') === 'closed') document.body.classList.add('side-closed');
} catch {}
</script>
<a class="skip" href="#content">Skip to content</a>
<header class="app-bar">
  <button class="side-btn" type="button" aria-expanded="true" aria-controls="side"><span class="bars" aria-hidden="true"></span>Menu</button>
  <a class="brand" href="<?= url() ?>"><span class="mark" aria-hidden="true">S</span>Shilloh Digital Tech</a>
  <form method="post" action="<?= url('logout.php') ?>" class="app-user">
    <?= csrf_field() ?>
    <a href="<?= url('account.php') ?>" aria-label="My account, <?= e($u['name']) ?>"><?= avatar($u) ?><span><?= e($u['name']) ?></span></a>
    <button>Sign out</button>
  </form>
</header>
<aside class="side" id="side">
  <nav aria-label="Main">
    <?php foreach ($menu as $path => $label): ?>
      <a href="<?= url($path) ?>"<?= $path === $active ? ' aria-current="page"' : '' ?>><?= icon($icons[$path]) ?><?= e($label) ?><?php if (!empty($counts[$path])): ?> <span class="count"><?= $counts[$path] ?></span><?php endif ?></a>
    <?php endforeach ?>
  </nav>
</aside>
<main class="app-main" id="content" tabindex="-1">
<?php flashes();
}

function app_footer(): void
{ ?>
</main>
<script src="<?= asset('assets/js/main.js') ?>"></script>
</body>
</html>
<?php }

// ---------- Form pieces ----------

// Errors are field name => message (or just a message, when no single field is to blame).
// The pieces below show each message beside its own field.
function field_errors(?array $set = null): array
{
    static $errors = [];
    return $errors = $set ?? $errors;
}
// Call this before drawing the form: it also tells the fields about their errors.
function errors_box(array $errors): void
{
    field_errors($errors);
    if (!$errors) return;
    echo '<div class="notice error" role="alert" tabindex="-1" data-errors>';
    if (count($errors) > 1) echo '<p><strong>Please check ' . count($errors) . ' things:</strong></p>';
    foreach ($errors as $name => $err) {
        echo '<p>' . (is_string($name) ? '<a href="#f-' . e($name) . '">' . e($err) . '</a>' : e($err)) . '</p>';
    }
    echo '</div>';
}
function field_error(string $name): void
{
    $err = field_errors()[$name] ?? null;
    if ($err) echo '<small class="field-error" id="e-' . e($name) . '">' . e($err) . '</small>';
}
// Marks a field as wrong for screen readers and gives the error list something to link to.
function error_attrs(string $name): string
{
    return isset(field_errors()[$name]) ? ' id="f-' . $name . '" aria-invalid="true" aria-describedby="e-' . $name . '"' : '';
}
// $attrs is extra HTML written by us, never by visitors.
function field(string $name, string $label, mixed $value = '', string $type = 'text', string $attrs = '', string $hint = ''): void
{
    echo '<label>' . e($label) . '<input name="' . $name . '" type="' . $type . '" value="' . e($value) . '" ' . $attrs . error_attrs($name) . '>'
        . ($hint ? '<small>' . e($hint) . '</small>' : '');
    field_error($name);
    echo '</label>';
}
function area(string $name, string $label, mixed $value = '', int $rows = 4, string $attrs = ''): void
{
    echo '<label>' . e($label) . '<textarea name="' . $name . '" rows="' . $rows . '" ' . $attrs . error_attrs($name) . '>' . e($value) . '</textarea>';
    field_error($name);
    echo '</label>';
}
// $options: value => label
function choose(string $name, string $label, array $options, mixed $value = ''): void
{
    echo '<label>' . e($label) . '<select name="' . $name . '"' . error_attrs($name) . '>';
    foreach ($options as $v => $text) {
        echo '<option value="' . e($v) . '"' . ((string)$v === (string)$value ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    echo '</select>';
    field_error($name);
    echo '</label>';
}
// First, middle and surname side by side. $p holds the current values.
function name_fields(array $p, string $hint = 'Spelled exactly as it should appear on certificates.'): void
{
    echo '<fieldset class="name-row"><legend>Name</legend><div class="field-row">';
    $auto = ['first_name' => 'given-name', 'middle_name' => 'additional-name', 'last_name' => 'family-name'];
    foreach (NAME_PARTS as $k => $label) {
        field($k, $k === 'middle_name' ? "$label (optional)" : $label, $p[$k] ?? '', 'text',
            ($k === 'middle_name' ? '' : 'required ') . 'maxlength="' . NAME_MAX . '" autocomplete="' . $auto[$k] . '"');
    }
    echo '</div>' . ($hint ? '<small>' . e($hint) . '</small>' : '') . '</fieldset>';
}
// Several fields side by side, wrapping onto new lines on narrow screens.
function row_start(string $title = ''): void
{
    echo '<fieldset class="form-section">' . ($title ? '<legend>' . e($title) . '</legend>' : '') . '<div class="field-row">';
}
function row_end(): void { echo '</div></fieldset>'; }
function same(array $list): array { return array_combine($list, $list); }
function weekday_boxes(array $checked): void
{
    echo '<fieldset class="days" tabindex="-1"' . error_attrs('days') . '><legend>Days</legend>';
    foreach (WEEKDAYS as $n => $d) {
        echo '<label><input type="checkbox" name="days[]" value="' . $n . '"' . (in_array($n, $checked, true) ? ' checked' : '') . '>' . $d . '</label>';
    }
    field_error('days');
    echo '</fieldset>';
}
// A single-button form, for actions such as approve or delete.
function action_button(string $label, string $action, array $fields = [], string $confirm = '', string $class = 'btn-plain'): void
{
    echo '<form method="post" class="inline"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($fields as $k => $v) echo '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    echo '<button class="' . $class . '">' . e($label) . '</button></form>';
}
function tag(string $status): string { return '<span class="tag tag-' . e($status) . '">' . e(ucfirst($status)) . '</span>'; }
