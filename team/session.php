<?php
// One class: its details and the attendance register. Mentors can read the register but not change it.
// Instructors and trainers can also edit, cancel or restore the class.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/people.php';
require __DIR__ . '/../includes/classroom.php';
$u = require_class_role();

$id = query_id();
$s = row('SELECT s.*, t.title AS training FROM class_sessions s JOIN trainings t ON t.id = s.training_id WHERE s.id = ?', [$id]);
if (!$s || !in_class($u, $s['training_id'])) not_found();
$marks = $u['role'] !== 'mentor';
$teach = can_teach($u, (int)$s['training_id']);
$students = class_list($s);

if (is_post()) {
    if (post('action') === 'status' && $teach) {
        $new = $s['status'] === 'scheduled' ? 'cancelled' : 'scheduled';
        q('UPDATE class_sessions SET status = ? WHERE id = ?', [$new, $id]);
        audit("set the class {$s['title']} ({$s['training']}) to $new");
        flash($new === 'cancelled' ? 'This class is cancelled. Students see that on their page.' : 'This class is back on the timetable.');
    } elseif (post('action') === 'attendance' && $marks) {
        save_attendance($s, $students);
    } else {
        not_found();
    }
    redirect("team/session.php?id=$id");
}

app_header($s['title'], 'team/index.php'); ?>
<p><a class="link" href="<?= url('team/training.php?id=' . $s['training_id']) ?>"><?= e($s['training']) ?></a></p>
<div class="page-head">
  <div><h1><?= e($s['title']) ?></h1><p><?= tag($s['status']) ?> <?= e(when($s['starts_at'])) ?>, <?= $s['minutes'] ?> minutes</p></div>
  <?php if ($teach): ?>
  <div class="button-row">
    <?= join_link(session_join($s), $s['meeting_url'] ? 'Open meeting' : 'Open classroom', 'btn') ?>
    <a class="btn btn-outline" href="<?= url("team/session_form.php?id=$id") ?>">Edit class</a>
    <?php $s['status'] === 'scheduled'
        ? action_button('Cancel class', 'status', [], 'Cancel this class? Students will see it as cancelled.', 'btn btn-outline danger')
        : action_button('Put back on the timetable', 'status', [], '', 'btn btn-outline') ?>
  </div>
  <?php endif ?>
</div>
<div class="two-col">
  <section class="panel">
    <h2>Class list</h2>
    <?php if ($marks): attendance_form($students, $u['role'] !== 'class_rep'); else: ?>
      <?php if (!$students): ?><p class="empty">No students yet.</p><?php endif ?>
      <ul class="plain-list"><?php foreach ($students as $st): ?><li><?= e($st['name']) ?> <small><?= $st['present'] === null ? 'Not marked' : ($st['present'] ? 'Present' : 'Absent') ?></small></li><?php endforeach ?></ul>
    <?php endif ?>
  </section>
  <section class="panel">
    <h2>Details</h2>
    <dl class="facts">
      <?php foreach (array_filter(['Code' => $s['code'], 'Where' => $s['mode'], 'Place' => $s['location'], 'Meeting link' => $s['meeting_url'], 'Notes' => $s['notes']]) as $k => $v): ?>
        <div><dt><?= $k ?></dt><dd class="keep-lines"><?= e($v) ?></dd></div>
      <?php endforeach ?>
    </dl>
    <?php online_joiners($s) ?>
  </section>
</div>
<?php app_footer();
