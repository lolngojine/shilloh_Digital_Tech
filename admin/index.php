<?php
// Admin overview: what needs attention and what is coming up.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
$u = require_admin();

$stats = [
    ['Students', val("SELECT COUNT(*) FROM users WHERE role IN ('student','class_rep')"), 'admin/students.php'],
    ['Open trainings', val("SELECT COUNT(*) FROM trainings WHERE status = 'open'"), 'admin/trainings.php'],
    ['Classes in the next 7 days', val("SELECT COUNT(*) FROM class_sessions WHERE status = 'scheduled' AND starts_at BETWEEN NOW() AND NOW() + INTERVAL 7 DAY"), 'admin/sessions.php'],
    ['Free appointment times', val('SELECT COUNT(*) FROM slots s LEFT JOIN appointments a ON a.slot_id = s.id WHERE s.starts_at > NOW() AND a.id IS NULL'), 'admin/slots.php'],
];
$pending = rows("SELECT a.*, u.name FROM appointments a JOIN users u ON u.id = a.student_id WHERE a.status = 'pending' AND a.starts_at > NOW() ORDER BY a.starts_at LIMIT 6");
$requests = rows("SELECT e.*, u.name, t.title FROM enrolments e JOIN users u ON u.id = e.student_id JOIN trainings t ON t.id = e.training_id WHERE e.status = 'pending' ORDER BY e.created_at LIMIT 6");
$agenda = rows("SELECT * FROM (
      SELECT id, 'class' AS kind, title, starts_at, minutes FROM class_sessions WHERE status = 'scheduled'
      UNION ALL
      SELECT a.id, 'appointment', CONCAT(u.name, ': ', a.topic), a.starts_at, a.minutes FROM appointments a JOIN users u ON u.id = a.student_id WHERE a.status = 'confirmed'
    ) x WHERE starts_at > NOW() - INTERVAL minutes MINUTE AND starts_at < NOW() + INTERVAL 14 DAY ORDER BY starts_at LIMIT 12");
$recent = (int)val('SELECT COUNT(*) FROM audit_log WHERE created_at >= NOW() - INTERVAL 7 DAY');

app_header('Overview', 'admin/index.php'); ?>
<div class="page-head welcome">
  <div>
    <h1><?= e(greeting($u)) ?></h1>
    <p>Here is what is happening with your students and classes.</p>
  </div>
  <div class="button-row">
    <a class="btn" href="<?= url('admin/session_form.php') ?>">Create a class session</a>
    <a class="btn btn-outline" href="<?= url('admin/training_form.php') ?>">Create a training</a>
  </div>
</div>

<div class="stats">
  <?php foreach ($stats as [$label, $n, $link]): ?><a href="<?= url($link) ?>"><strong><?= $n ?></strong><?= $label ?></a><?php endforeach ?>
</div>

<div class="two-col">
  <section class="panel">
    <h2>Waiting for your reply</h2>
    <?php if (!$pending && !$requests): ?><p class="empty">Nothing is waiting. New appointment and enrolment requests appear here.</p><?php endif ?>
    <ul class="plain-list">
      <?php foreach ($pending as $a): ?>
        <li><a class="link" href="<?= url('admin/appointment.php?id=' . $a['id']) ?>"><?= e($a['name']) ?></a> would like an appointment on <?= e(when($a['starts_at'])) ?></li>
      <?php endforeach ?>
      <?php foreach ($requests as $r): ?>
        <li><a class="link" href="<?= url('admin/training.php?id=' . $r['training_id']) ?>"><?= e($r['name']) ?></a> would like to join <?= e($r['title']) ?></li>
      <?php endforeach ?>
    </ul>
  </section>
  <section class="panel">
    <h2>Next 14 days</h2>
    <?php if (!$agenda): ?><p class="empty">No classes or confirmed appointments yet.</p><?php endif ?>
    <ul class="plain-list">
      <?php foreach ($agenda as $a): ?>
        <li><strong><?= e(when($a['starts_at'])) ?></strong><br><a class="link" href="<?= url(($a['kind'] === 'class' ? 'admin/session.php?id=' : 'admin/appointment.php?id=') . $a['id']) ?>"><?= e($a['title']) ?></a></li>
      <?php endforeach ?>
    </ul>
  </section>
</div>

<section class="panel">
  <h2>Admin activity</h2>
  <p><?= $recent ? plural($recent, 'change') . ' made by admins in the last 7 days.' : 'No changes made by admins in the last 7 days.' ?>
    <a class="link" href="<?= url('admin/settings.php') ?>">See the activity log in Settings</a></p>
</section>
<?php app_footer();
