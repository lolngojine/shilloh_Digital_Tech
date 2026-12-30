<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require_admin();
$list = rows("SELECT t.*,
    (SELECT COUNT(*) FROM enrolments e WHERE e.training_id = t.id AND e.status = 'approved') AS approved,
    (SELECT COUNT(*) FROM enrolments e WHERE e.training_id = t.id AND e.status = 'pending') AS pending,
    (SELECT COUNT(*) FROM class_sessions s WHERE s.training_id = t.id) AS classes
  FROM trainings t ORDER BY FIELD(t.status, 'open', 'draft', 'closed'), t.starts_on DESC");
app_header('Trainings', 'admin/trainings.php'); ?>
<div class="page-head"><h1>Trainings</h1><a class="btn" href="<?= url('admin/training_form.php') ?>">Create a training</a></div>
<section class="panel">
  <?php if (!$list): ?><p class="empty">No trainings yet. Create one, add its class sessions, then open it for enrolment.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Training</th><th>Dates</th><th>Students</th><th>Classes</th><th>Status</th></tr></thead>
    <tbody><?php foreach ($list as $t): ?>
      <tr>
        <td><a class="link" href="<?= url('admin/training.php?id=' . $t['id']) ?>"><?= e($t['title']) ?></a><small><?= e($t['pathway']) ?></small></td>
        <td><?= e(date_range($t)) ?></td>
        <td><?= $t['approved'] ?><?= $t['capacity'] !== null ? ' of ' . $t['capacity'] : '' ?><?php if ($t['pending']): ?><small><?= $t['pending'] ?> waiting</small><?php endif ?></td>
        <td><?= $t['classes'] ?></td>
        <td><?= tag($t['status']) ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>
<?php app_footer();
