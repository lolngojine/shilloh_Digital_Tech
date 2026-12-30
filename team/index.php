<?php
// Home of instructors, trainers, mentors and class representatives: what to do next,
// their trainings and the classes coming up.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/teaching.php';
$u = require_class_role();
if (is_admin($u)) redirect('admin/index.php'); // admins reach classes from the training pages

$mine = my_trainings_sql($u);
$teach = in_array($u['role'], ['instructor', 'trainer'], true);
$trainings = rows("SELECT t.*,
    (SELECT COUNT(*) FROM enrolments e WHERE e.training_id = t.id AND e.status = 'approved') AS approved,
    (SELECT COUNT(*) FROM enrolments e WHERE e.training_id = t.id AND e.status = 'pending') AS pending
  FROM trainings t WHERE t.id IN ($mine) ORDER BY FIELD(t.status, 'open', 'draft', 'closed'), t.starts_on DESC", [$u['id']]);
$classes = rows("SELECT s.*, t.title AS training FROM class_sessions s JOIN trainings t ON t.id = s.training_id
  WHERE s.training_id IN ($mine) AND s.status = 'scheduled' AND s.starts_at + INTERVAL s.minutes MINUTE > NOW() ORDER BY s.starts_at LIMIT 12", [$u['id']]);
$tasks = to_do($u);
$due = rows("SELECT a.*, t.title AS training FROM assignments a JOIN trainings t ON t.id = a.training_id
  WHERE a.training_id IN ($mine) AND a.due_at > NOW() ORDER BY a.due_at LIMIT 6", [$u['id']]);
$stats = [
    ['Classes today', val("SELECT COUNT(*) FROM class_sessions WHERE training_id IN ($mine) AND status = 'scheduled' AND DATE(starts_at) = CURDATE()", [$u['id']])],
    ['Students', val("SELECT COUNT(DISTINCT student_id) FROM enrolments WHERE status = 'approved' AND training_id IN ($mine)", [$u['id']])],
    ['Things to do', count($tasks)],
    ['Assignments due', count($due)],
];
$tabs = [
    'attendance' => 'Attendance', 'enrol' => 'Enrolment', 'mark' => 'Marking', 'schedule' => 'Timetable',
];
$today = array_filter($classes, fn($c) => substr($c['starts_at'], 0, 10) === date('Y-m-d'));

app_header('My classes', 'team/index.php'); ?>
<div class="page-head welcome">
  <div>
    <h1><?= e(greeting($u)) ?></h1>
    <p><?= e(ROLES[$u['role']][0]) ?>.
      <?= $today ? 'You have ' . plural(count($today), 'class') . ' today.' : ($tasks ? 'Here is what needs you today.' : 'You are all caught up.') ?></p>
  </div>
  <?php if ($teach && $trainings): ?>
  <div class="button-row">
    <a class="btn" href="<?= url('team/session_form.php') ?>">Schedule a class</a>
    <a class="btn btn-outline" href="<?= url('team/assignment_form.php') ?>">Set an assignment</a>
  </div>
  <?php endif ?>
</div>

<div class="stats"><?php foreach ($stats as [$label, $n]): ?><div><strong><?= (int)$n ?></strong><?= $label ?></div><?php endforeach ?></div>

<div class="two-col">
  <section class="panel">
    <h2>To do</h2>
    <?php if (!$tasks): ?><p class="empty">Nothing is waiting for you. Registers to take, students to approve and work to mark appear here.</p><?php endif ?>
    <ul class="plain-list tasks">
      <?php foreach ($tasks as [$text, $link, $kind]): ?>
        <li><span class="task-kind"><?= e($tabs[$kind]) ?></span><a class="link" href="<?= url($link) ?>"><?= e($text) ?></a></li>
      <?php endforeach ?>
    </ul>
  </section>
  <section class="panel">
    <h2>Coming up</h2>
    <?php if (!$classes): ?><p class="empty">No classes are scheduled.</p><?php endif ?>
    <ul class="plain-list"><?php foreach ($classes as $c): ?>
      <li><strong><?= e(when($c['starts_at'])) ?></strong><br><a class="link" href="<?= url('team/session.php?id=' . $c['id']) ?>"><?= e($c['title']) ?></a>
        <small><?= e($c['training']) ?><?= $c['location'] ? ', ' . e($c['location']) : '' ?></small>
        <?= join_link(session_join($c), $c['meeting_url'] ? 'Open meeting' : 'Open classroom', 'btn-plain btn-small') ?></li>
    <?php endforeach ?></ul>
  </section>
</div>

<?php if ($u['role'] !== 'class_rep'): ?>
<section class="panel">
  <h2>Assignments due soon</h2>
  <?php if (!$due): ?><p class="empty">No assignment is due. <?= $teach ? 'Set one from a training page.' : '' ?></p><?php endif ?>
  <ul class="plain-list"><?php foreach ($due as $a): ?>
    <li><a class="link" href="<?= url('team/assignment.php?id=' . $a['id']) ?>"><?= e($a['title']) ?></a> <small><?= e($a['training']) ?>, due <?= e(when($a['due_at'])) ?></small></li>
  <?php endforeach ?></ul>
</section>
<?php endif ?>

<section class="panel">
  <h2>Trainings</h2>
  <?php if (!$trainings): ?><p class="empty">You are not in any training yet. An admin will add you to one.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Training</th><th>Dates</th><th>Students</th><th>Status</th></tr></thead>
    <tbody><?php foreach ($trainings as $t): ?>
      <tr>
        <td><a class="link" href="<?= url('team/training.php?id=' . $t['id']) ?>"><?= e($t['title']) ?></a></td>
        <td><?= e(date_range($t)) ?></td>
        <td><?= $t['approved'] ?><?php if ($t['pending'] && $u['role'] === 'instructor'): ?><small><?= $t['pending'] ?> waiting</small><?php endif ?></td>
        <td><?= tag($t['status']) ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>
<?php app_footer();
