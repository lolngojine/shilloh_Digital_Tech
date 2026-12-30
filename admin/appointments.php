<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require_admin();

$views = [
    'pending' => ['Waiting', "a.status = 'pending' AND a.starts_at > NOW() ORDER BY a.starts_at"],
    'upcoming' => ['Confirmed', "a.status = 'confirmed' AND a.starts_at > NOW() - INTERVAL 1 DAY ORDER BY a.starts_at"],
    'all' => ['All', '1 = 1 ORDER BY a.starts_at DESC'],
];
$view = isset($views[query_str('view')]) ? query_str('view') : 'pending';
$list = rows("SELECT a.*, u.name, u.phone FROM appointments a JOIN users u ON u.id = a.student_id WHERE {$views[$view][1]} LIMIT 200");

app_header('Appointments', 'admin/appointments.php'); ?>
<div class="page-head">
  <h1>Appointments</h1>
  <a class="btn" href="<?= url('admin/slots.php') ?>">Add available times</a>
</div>
<nav class="tabs" aria-label="Filter">
  <?php foreach ($views as $k => [$label]): ?><a href="?view=<?= $k ?>"<?= $k === $view ? ' aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach ?>
</nav>
<section class="panel">
  <?php if (!$list): ?><p class="empty">No appointments here.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>When</th><th>Student</th><th>Topic</th><th>Status</th><th></th></tr></thead>
    <tbody><?php foreach ($list as $a): ?>
      <tr>
        <td><?= e(when($a['starts_at'])) ?><small><?= $a['minutes'] ?> minutes</small></td>
        <td><a class="link" href="<?= url('admin/student.php?id=' . $a['student_id']) ?>"><?= e($a['name']) ?></a><small><?= e($a['phone']) ?></small></td>
        <td><?= e($a['topic']) ?></td>
        <td><?= tag($a['status']) ?></td>
        <td class="actions"><a class="btn-plain" href="<?= url('admin/appointment.php?id=' . $a['id']) ?>">Open</a></td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>
<?php app_footer();
