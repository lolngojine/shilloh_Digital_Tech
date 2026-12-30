<?php
// Progress figures for investors. Totals only: no student names or contact details.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
$u = require_login();
if ($u['role'] !== 'investor' && !is_admin($u)) redirect(home_for($u));

$rate = fn(array $r): string => $r['marked'] ? round(100 * $r['present'] / $r['marked']) . '%' : 'Not marked';
$stats = [
    'Students' => val("SELECT COUNT(*) FROM users WHERE role IN ('student','class_rep')"),
    'Open trainings' => val("SELECT COUNT(*) FROM trainings WHERE status = 'open'"),
    'Classes held' => val("SELECT COUNT(*) FROM class_sessions WHERE status = 'scheduled' AND starts_at < NOW()"),
    'Attendance' => $rate(row('SELECT COUNT(*) AS marked, COALESCE(SUM(present), 0) AS present FROM attendance')),
];
$trainings = rows("SELECT t.*,
    (SELECT COUNT(*) FROM enrolments e WHERE e.training_id = t.id AND e.status = 'approved') AS approved,
    (SELECT COUNT(*) FROM class_sessions s WHERE s.training_id = t.id AND s.status = 'scheduled') AS classes,
    (SELECT COUNT(*) FROM attendance a JOIN class_sessions s ON s.id = a.session_id WHERE s.training_id = t.id) AS marked,
    (SELECT COALESCE(SUM(a.present), 0) FROM attendance a JOIN class_sessions s ON s.id = a.session_id WHERE s.training_id = t.id) AS present
  FROM trainings t WHERE t.status <> 'draft' ORDER BY t.starts_on DESC");

app_header('Progress report', 'team/report.php'); ?>
<div class="page-head welcome"><div><h1><?= e(greeting($u)) ?></h1><p>Progress report: how the trainings are doing.</p></div></div>
<div class="stats"><?php foreach ($stats as $label => $n): ?><div><strong><?= e($n) ?></strong><?= $label ?></div><?php endforeach ?></div>
<section class="panel">
  <h2>Trainings</h2>
  <?php if (!$trainings): ?><p class="empty">No training has opened yet.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Training</th><th>Dates</th><th>Students</th><th>Classes</th><th>Attendance</th><th>Status</th></tr></thead>
    <tbody><?php foreach ($trainings as $t): ?>
      <tr>
        <td><?= e($t['title']) ?><small><?= e($t['pathway']) ?></small></td>
        <td><?= e(date_range($t)) ?></td>
        <td><?= $t['approved'] ?><?= $t['capacity'] !== null ? ' of ' . $t['capacity'] : '' ?></td>
        <td><?= $t['classes'] ?></td>
        <td><?= $rate($t) ?></td>
        <td><?= tag($t['status']) ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>
<?php app_footer();
