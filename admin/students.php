<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require_admin();
$search = query_str('q');
$like = '%' . addcslashes($search, '%_\\') . '%';
$list = rows("SELECT u.*, (SELECT COUNT(*) FROM enrolments e WHERE e.student_id = u.id AND e.status = 'approved') AS trainings
  FROM users u WHERE u.role IN ('student','class_rep') AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.reg_number LIKE ?) ORDER BY u.name LIMIT 300", [$like, $like, $like, $like]);
app_header('Students', 'admin/students.php'); ?>
<div class="page-head"><h1>Students</h1><a class="btn" href="<?= url('admin/student.php') ?>">Add a student</a></div>
<form class="add-row" role="search">
  <label>Search by name, email, phone or registration number<input type="search" name="q" value="<?= e($search) ?>"></label>
  <button class="btn btn-small">Search</button>
</form>
<section class="panel">
  <?php if (!$list): ?><p class="empty"><?= $search !== '' ? 'No student matches that search.' : 'No students yet. They can register on the website, or you can add them.' ?></p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Student</th><th>Phone</th><th>Studies</th><th>Trainings</th><th>Status</th></tr></thead>
    <tbody><?php foreach ($list as $s): ?>
      <tr>
        <td><div class="person"><?= avatar($s) ?><div><a class="link" href="<?= url('admin/student.php?id=' . $s['id']) ?>"><?= e($s['name']) ?></a><small><?= e($s['email']) ?></small><?php if ($s['role'] === 'class_rep'): ?><small>Class representative</small><?php endif ?></div></div></td>
        <td><?= e($s['phone']) ?></td>
        <td><?= e($s['course']) ?><small><?= e(implode(', ', array_filter([$s['institution'], $s['reg_number']]))) ?></small></td>
        <td><?= $s['trainings'] ?></td>
        <td><?= tag($s['password_hash'] || $s['status'] === 'suspended' ? $s['status'] : 'invited') ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>
<?php app_footer();
