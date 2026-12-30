<?php
// A student's own page: appointments, trainings, classes and booked sessions.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/cards.php';
require __DIR__ . '/../includes/teaching.php';
require __DIR__ . '/../includes/courses.php';
require __DIR__ . '/../includes/classroom.php';
$u = require_student();

if (is_post()) {
    $id = post_int('id') ?? 0;
    // Each query checks student_id, so a student can only change their own bookings.
    $done = match (post('action')) {
        'cancel_appointment' => q("UPDATE appointments SET status = 'cancelled', slot_id = NULL WHERE id = ? AND student_id = ? AND status IN ('pending','confirmed') AND starts_at > NOW()", [$id, $u['id']])->rowCount(),
        'cancel_seat' => q('DELETE b FROM session_bookings b JOIN class_sessions s ON s.id = b.session_id WHERE b.session_id = ? AND b.student_id = ? AND s.starts_at > NOW()', [$id, $u['id']])->rowCount(),
        'withdraw' => q("DELETE FROM enrolments WHERE training_id = ? AND student_id = ? AND status = 'pending'", [$id, $u['id']])->rowCount(),
        default => 0,
    };
    flash($done ? 'Cancelled.' : 'That booking can no longer be changed here.', $done ? 'ok' : 'error');
    redirect('student/index.php');
}

$appointments = rows('SELECT * FROM appointments WHERE student_id = ? ORDER BY starts_at < NOW(), ABS(TIMESTAMPDIFF(MINUTE, NOW(), starts_at)) LIMIT 20', [$u['id']]);
$trainings = rows("SELECT t.*, e.status AS my_status,
    (SELECT COUNT(*) FROM class_sessions s WHERE s.training_id = t.id AND s.status = 'scheduled') AS classes,
    (SELECT COUNT(*) FROM class_sessions s WHERE s.training_id = t.id AND s.status = 'scheduled' AND s.starts_at + INTERVAL s.minutes MINUTE <= NOW()) AS held
  FROM enrolments e JOIN trainings t ON t.id = e.training_id WHERE e.student_id = ? ORDER BY e.created_at DESC", [$u['id']]);
$classes = rows("SELECT s.*, t.title AS training FROM class_sessions s LEFT JOIN trainings t ON t.id = s.training_id
    WHERE s.starts_at > NOW() - INTERVAL s.minutes MINUTE
      AND (s.id IN (SELECT session_id FROM session_bookings WHERE student_id = ?)
        OR s.training_id IN (SELECT training_id FROM enrolments WHERE student_id = ? AND status = 'approved'))
    ORDER BY s.starts_at LIMIT 30", [$u['id'], $u['id']]);

$approvedIds = array_map('intval', array_column(array_filter($trainings, fn($t) => $t['my_status'] === 'approved'), 'id'));
$notices = notices($approvedIds, 5);
// Self-paced progress in each training that has lessons, and where to pick up: the course worked on last.
$progress = course_progress($u['id'], $approvedIds);
$resume = null;
foreach ($progress as $tid => $p) {
    if ($p['percent'] < 100 && (!$resume || (string)$p['last_at'] > (string)$progress[$resume]['last_at'])) $resume = $tid;
}
if ($resume) {
    $resumeTraining = array_values(array_filter($trainings, fn($t) => $t['id'] === $resume))[0];
    $resumeLesson = outline_stats(course_outline($resume, $u['id']))['next'];
}
// Work set in my trainings: what is still to do first, then the rest, newest due date first.
$work = $approvedIds ? rows('SELECT a.*, t.title AS training, s.submitted_at, s.marked_at, s.score
    FROM assignments a JOIN trainings t ON t.id = a.training_id
    LEFT JOIN submissions s ON s.assignment_id = a.id AND s.student_id = ?
    WHERE a.training_id IN (' . implode(',', $approvedIds) . ')
    ORDER BY s.submitted_at IS NOT NULL, a.due_at < NOW(), a.due_at LIMIT 20', [$u['id']]) : [];
$todo = count(array_filter($work, fn($w) => $w['submitted_at'] === null && strtotime($w['due_at']) > time()));

// The first thing on the calendar: a class, or an appointment Jane has confirmed.
$next = null;
foreach ($classes as $c) {
    if ($c['status'] !== 'scheduled') continue;
    $next = ['at' => $c['starts_at'], 'title' => $c['title'], 'about' => $c['training'] ?? 'Single session', 'url' => session_join($c)];
    break;
}
foreach ($appointments as $a) {
    if ($a['status'] !== 'confirmed' || strtotime($a['starts_at']) <= time() || ($next && $next['at'] <= $a['starts_at'])) continue;
    $next = ['at' => $a['starts_at'], 'title' => $a['topic'], 'about' => 'Appointment with Jane', 'url' => appointment_join($a)];
}

app_header('My learning', 'student/index.php'); ?>
<div class="page-head welcome">
  <div>
    <h1><?= e(greeting($u)) ?></h1>
    <p><?= $todo ? 'You have ' . plural($todo, 'assignment') . ' to hand in.' : 'Your appointments, classes and trainings in one place.' ?></p>
  </div>
  <a class="btn" href="<?= url('student/book.php') ?>">Book an appointment</a>
</div>

<?php if ($next): $at = strtotime($next['at']); ?>
<section class="next-up">
  <p class="date-block"><?= date('D', $at) ?><strong><?= date('j', $at) ?></strong><?= date('M', $at) ?></p>
  <div>
    <h2>Next up: <?= e($next['title']) ?></h2>
    <p><?= e($next['about']) ?>, <?= date('H:i', $at) ?></p>
  </div>
  <?= join_link($next['url'], 'Join', 'btn') ?>
</section>
<?php endif ?>

<?php if ($resume && $resumeLesson): $p = $progress[$resume]; ?>
<section class="next-up resume">
  <?= progress_ring($p['percent'], 'ring-small') ?>
  <div>
    <h2><?= $p['done'] ? 'Continue learning' : 'Start learning' ?>: <?= e($resumeTraining['title']) ?></h2>
    <p>Next: <?= e($resumeLesson['title']) ?>, <?= e(lesson_meta($resumeLesson)) ?></p>
  </div>
  <a class="btn" href="<?= url('student/lesson.php?id=' . $resumeLesson['id']) ?>"><?= $p['done'] ? 'Continue' : 'Start' ?></a>
</section>
<?php endif ?>

<div class="page-head"><h2>My trainings</h2><a class="link" href="<?= url('trainings.php') ?>">Find a training</a></div>
<?php if (!$trainings): ?>
<section class="panel"><p class="empty">You have not joined a training yet. <a class="link" href="<?= url('trainings.php') ?>">See open trainings</a></p></section>
<?php else: ?>
<ul class="courses">
  <?php foreach ($trainings as $t): $p = $t['my_status'] === 'approved' ? ($progress[$t['id']] ?? null) : null; ?>
  <li>
    <p class="course-kind"><?= e($t['pathway']) ?></p>
    <h3><?php if ($t['status'] === 'draft' && !$p): echo e($t['title']); else: ?><a href="<?= url(($p ? 'student/course.php?id=' : 'training.php?id=') . $t['id']) ?>"><?= e($t['title']) ?></a><?php endif ?></h3>
    <?php course_facts(['calendar' => date_range($t), 'place' => $t['mode']]) ?>
    <?php if ($t['my_status'] === 'approved' && $t['classes']): ?>
    <label class="progress"><?= $t['held'] ?> of <?= $t['classes'] ?> <?= $t['classes'] === 1 ? 'class' : 'classes' ?> held<progress value="<?= $t['held'] ?>" max="<?= $t['classes'] ?>"></progress></label>
    <?php endif ?>
    <?php if ($p) echo progress_line($p['percent'], $p['percent'] . '% complete, ' . $p['done'] . ' of ' . plural($p['total'], 'lesson')) ?>
    <div class="course-foot"><?= $p && $p['percent'] === 100 ? '<span class="tag tag-completed">Completed</span>' : ($t['my_status'] === 'approved' ? '<span class="tag tag-approved">Enrolled</span>' : '<span class="tag tag-pending">Waiting for approval</span>') ?>
      <?php if ($t['my_status'] === 'pending') action_button('Withdraw', 'withdraw', ['id' => $t['id']], 'Withdraw your request?') ?>
    </div>
  </li>
  <?php endforeach ?>
</ul>
<?php endif ?>

<?php if ($approvedIds): ?>
<div class="two-col">
  <section class="panel" id="assignments">
    <h2>Assignments</h2>
    <?php if (!$work): ?><p class="empty">No work has been set yet.</p><?php endif ?>
    <ul class="plain-list"><?php foreach ($work as $w): $sub = $w['submitted_at'] ? $w : null; ?>
      <li><a class="link" href="<?= url('student/assignment.php?id=' . $w['id']) ?>"><?= e($w['title']) ?></a> <?= work_tag($sub, $w) ?>
        <small><?= e($w['training']) ?>, due <?= e(when($w['due_at'])) ?></small></li>
    <?php endforeach ?></ul>
  </section>
  <section class="panel">
    <h2>Notices</h2>
    <?php notice_list($notices, true) ?>
  </section>
</div>
<?php endif ?>

<section class="panel">
  <h2>Appointments</h2>
  <?php if (!$appointments): ?><p class="empty">You have no appointments yet. Book a time to talk with Jane one to one.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>When</th><th>Topic</th><th>Status</th><th></th></tr></thead>
    <tbody><?php foreach ($appointments as $a): $future = strtotime($a['starts_at']) > time(); ?>
      <tr>
        <td><?= e(when($a['starts_at'])) ?><small><?= $a['minutes'] ?> minutes</small></td>
        <td><?= e($a['topic']) ?><?php if ($a['reply']): ?><small>Reply: <?= e($a['reply']) ?></small><?php endif ?></td>
        <td><?= tag($a['status']) ?></td>
        <td class="actions">
          <?php if ($future) echo join_link(appointment_join($a)) ?>
          <?php if ($future && in_array($a['status'], ['pending', 'confirmed'], true)) action_button('Cancel', 'cancel_appointment', ['id' => $a['id']], 'Cancel this appointment?') ?>
        </td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>

<section class="panel">
  <h2>Upcoming classes</h2>
  <?php if (!$classes): ?><p class="empty">Classes appear here once you have joined a training or booked a seat in a session.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>When</th><th>Class</th><th>Where</th><th></th></tr></thead>
    <tbody><?php foreach ($classes as $c): ?>
      <tr>
        <td><?= e(when($c['starts_at'])) ?><small><?= $c['minutes'] ?> minutes</small></td>
        <td><?= e($c['title']) ?><small><?= e($c['training'] ?? 'Single session') ?></small><?php if ($c['notes']): ?><small class="keep-lines"><?= e($c['notes']) ?></small><?php endif ?></td>
        <td><?= e($c['mode']) ?><small><?= e($c['location']) ?></small></td>
        <td class="actions">
          <?php if ($c['status'] === 'cancelled') echo tag('cancelled');
          else {
              echo join_link(session_join($c));
              if (!$c['training_id'] && strtotime($c['starts_at']) > time()) action_button('Cancel seat', 'cancel_seat', ['id' => $c['id']], 'Give up your seat in this session?');
          } ?>
        </td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>
<?php app_footer();
