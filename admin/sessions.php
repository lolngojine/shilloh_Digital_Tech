<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require_admin();
$past = query_str('view') === 'past';
$list = rows("SELECT s.*, t.title AS training,
    IF(s.training_id IS NULL, (SELECT COUNT(*) FROM session_bookings b WHERE b.session_id = s.id),
       (SELECT COUNT(*) FROM enrolments e WHERE e.training_id = s.training_id AND e.status = 'approved')) AS students
  FROM class_sessions s LEFT JOIN trainings t ON t.id = s.training_id
  WHERE s.starts_at + INTERVAL s.minutes MINUTE " . ($past ? '<= NOW() ORDER BY s.starts_at DESC' : '> NOW() ORDER BY s.starts_at') . ' LIMIT 200');
app_header('Class sessions', 'admin/sessions.php'); ?>
<div class="page-head"><h1>Class sessions</h1><a class="btn" href="<?= url('admin/session_form.php') ?>">Create a class session</a></div>
<nav class="tabs" aria-label="Filter">
  <a href="?view=upcoming"<?= $past ? '' : ' aria-current="page"' ?>>Upcoming</a>
  <a href="?view=past"<?= $past ? ' aria-current="page"' : '' ?>>Past</a>
</nav>
<section class="panel">
  <?php if (!$list): ?><p class="empty">No sessions here.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>When</th><th>Session</th><th>Where</th><th>Students</th><th>Status</th></tr></thead>
    <tbody><?php foreach ($list as $s): ?>
      <tr>
        <td><?= e(when($s['starts_at'])) ?><small><?= $s['minutes'] ?> minutes</small></td>
        <td><a class="link" href="<?= url('admin/session.php?id=' . $s['id']) ?>"><?= e($s['title']) ?></a><small><?= e($s['training'] ?? 'Single session') ?></small></td>
        <td><?= e($s['mode']) ?><small><?= e($s['location']) ?></small></td>
        <td><?= $s['students'] ?><?= !$s['training_id'] && $s['capacity'] !== null ? ' of ' . $s['capacity'] : '' ?></td>
        <td><?= tag($s['status']) ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>
<?php app_footer();
