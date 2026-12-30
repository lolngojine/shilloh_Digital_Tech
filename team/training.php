<?php
// One training, as seen by the people who teach, mentor or represent it.
// Instructors admit students. Instructors and trainers also schedule classes, post notices and set assignments.
// Class representatives do not see contact details.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/people.php';
require __DIR__ . '/../includes/teaching.php';
require __DIR__ . '/../includes/courses.php';
$u = require_class_role();

$id = query_id();
if (!in_class($u, $id)) not_found();
$t = row('SELECT * FROM trainings WHERE id = ?', [$id]) ?? not_found();
$instructor = $u['role'] === 'instructor' || is_admin($u);
$teach = can_teach($u, $id);
$contacts = $u['role'] !== 'class_rep';

if (is_post()) {
    $action = post('action');
    if (in_array($action, ['notice', 'delete_notice'], true)) {
        if (!$teach) not_found();
        if ($action === 'notice') {
            $err = post_notice($u, $t, post('title', 160), post('body', 5000), (bool)post('email'));
            flash($err ?? 'Notice posted. Students see it on their page.', $err ? 'error' : 'ok');
        } else {
            $n = row('SELECT * FROM announcements WHERE id = ? AND training_id = ?', [post_int('notice_id') ?? 0, $id]) ?? not_found();
            if ($n['author_id'] !== $u['id'] && !is_admin($u)) not_found();
            q('DELETE FROM announcements WHERE id = ?', [$n['id']]);
            flash('Notice deleted.');
        }
        redirect("team/training.php?id=$id#notices");
    }
    if (!$instructor) not_found();
    if (!handle_admit($t)) {
        $s = row('SELECT u.id, u.name FROM enrolments e JOIN users u ON u.id = e.student_id WHERE e.training_id = ? AND u.id = ?', [$id, post_int('student_id') ?? 0]) ?? not_found();
        if ($action === 'approve') {
            q("UPDATE enrolments SET status = 'approved' WHERE training_id = ? AND student_id = ?", [$id, $s['id']]);
            audit("approved {$s['name']} for {$t['title']}");
            flash("{$s['name']} is enrolled.");
        } elseif ($action === 'remove') {
            q('DELETE FROM enrolments WHERE training_id = ? AND student_id = ?', [$id, $s['id']]);
            audit("removed {$s['name']} from {$t['title']}");
            flash("{$s['name']} is removed from this training.");
        }
    }
    redirect("team/training.php?id=$id");
}

// Classes that have been held are the ones attendance is counted over.
$students = rows("SELECT u.id, u.name, u.first_name, u.middle_name, u.last_name, u.email, u.phone, u.reg_number, e.status AS enrolment,
    COUNT(a.session_id) AS marked, COALESCE(SUM(a.present), 0) AS present,
    (SELECT COUNT(*) FROM submissions sb JOIN assignments x ON x.id = sb.assignment_id WHERE x.training_id = e.training_id AND sb.student_id = u.id) AS handed_in
  FROM enrolments e JOIN users u ON u.id = e.student_id
  LEFT JOIN class_sessions c ON c.training_id = e.training_id AND c.status = 'scheduled'
  LEFT JOIN attendance a ON a.session_id = c.id AND a.student_id = u.id
  WHERE e.training_id = ?" . ($instructor ? '' : " AND e.status = 'approved'") . '
  GROUP BY u.id, u.name, u.first_name, u.middle_name, u.last_name, u.email, u.phone, u.reg_number, e.status ORDER BY e.status, u.name', [$id]);
[$lessonCount, $progress] = class_progress($id);
$course = fn(array $s): int => $progress[$s['id']]['percent'] ?? 0;
$rate = fn(array $s): ?int => $s['marked'] ? (int)round(100 * $s['present'] / $s['marked']) : null;

if (query_str('export') === 'csv' && $contacts) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9]+/i', '-', $t['title']) . '-class-list.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // so Excel reads names with accents correctly
    fputcsv($out, ['First name', 'Middle name', 'Surname', 'Email', 'Phone', 'Registration number', 'Enrolment', 'Classes attended', 'Classes marked', 'Attendance %', 'Assignments handed in', 'Course progress %']);
    foreach ($students as $s) {
        // A leading = + - or @ would make a spreadsheet run the cell as a formula.
        $row = array_map(fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'$v" : $v,
            [$s['first_name'], $s['middle_name'], $s['last_name'], $s['email'], $s['phone'], $s['reg_number'], $s['enrolment'], $s['present'], $s['marked'], $rate($s), $s['handed_in'], $lessonCount ? $course($s) : '']);
        fputcsv($out, $row);
    }
    exit;
}

$classes = rows('SELECT s.*, (SELECT COUNT(*) FROM attendance a WHERE a.session_id = s.id) AS registered FROM class_sessions s WHERE training_id = ? ORDER BY starts_at', [$id]);
$assignments = assignments_of($id);
$approved = count(array_filter($students, fn($s) => $s['enrolment'] === 'approved'));
$notices = notices([$id]);

app_header($t['title'], 'team/index.php'); ?>
<p><a class="link" href="<?= url(is_admin($u) ? "admin/training.php?id=$id" : 'team/index.php') ?>"><?= is_admin($u) ? 'Admin page for this training' : 'My classes' ?></a></p>
<div class="page-head">
  <div><h1><?= e($t['title']) ?></h1><p><?= tag($t['status']) ?> <?= e(date_range($t)) ?>, <?= plural($approved, 'student') ?></p></div>
  <div class="button-row">
    <?php if ($teach): ?><a class="btn" href="<?= url("team/session_form.php?training=$id") ?>">Schedule classes</a>
    <a class="btn btn-outline" href="<?= url("team/assignment_form.php?training=$id") ?>">Set an assignment</a><?php endif ?>
    <?php if ($lessonCount): ?><a class="btn btn-outline" href="<?= url("student/course.php?id=$id") ?>">See the course</a><?php endif ?>
    <?php if ($contacts && $students): ?><a class="btn btn-outline" href="<?= url("team/training.php?id=$id&export=csv") ?>">Download class list</a><?php endif ?>
  </div>
</div>

<section class="panel">
  <h2>Classes</h2>
  <?php if (!$classes): ?><p class="empty">No classes yet.<?= $teach ? ' Use Schedule classes to add one, or a whole weekly timetable.' : '' ?></p><?php else: ?>
  <div class="table-wrap tall"><table>
    <thead><tr><th>When</th><th>Class</th><th>Register</th><th>Status</th><?php if ($teach): ?><th></th><?php endif ?></tr></thead>
    <tbody><?php foreach ($classes as $c): $ended = strtotime($c['starts_at']) + 60 * $c['minutes'] < time(); ?>
      <tr>
        <td><?= e(when($c['starts_at'])) ?><small><?= $c['minutes'] ?> minutes</small></td>
        <td><a class="link" href="<?= url('team/session.php?id=' . $c['id']) ?>"><?= e($c['title']) ?></a></td>
        <td><?= $c['registered'] ? 'Taken' : ($ended && $c['status'] === 'scheduled' ? '<span class="tag tag-pending">Not taken</span>' : '') ?></td>
        <td><?= tag($c['status']) ?></td>
        <?php if ($teach): ?><td class="actions"><a class="btn-plain" href="<?= url('team/session_form.php?id=' . $c['id']) ?>">Edit</a></td><?php endif ?>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>

<section class="panel" id="assignments">
  <h2>Assignments</h2>
  <?php if (!$assignments): ?><p class="empty">No assignments yet.<?= $teach ? ' Use Set an assignment to give the class some work.' : '' ?></p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Assignment</th><th>Due</th><th>Handed in</th><th>To mark</th></tr></thead>
    <tbody><?php foreach ($assignments as $a): $left = $a['handed_in'] - $a['marked']; ?>
      <tr>
        <td><a class="link" href="<?= url('team/assignment.php?id=' . $a['id']) ?>"><?= e($a['title']) ?></a><?php if ($a['max_score'] !== null): ?><small>Out of <?= $a['max_score'] ?></small><?php endif ?></td>
        <td><?= e(when($a['due_at'])) ?><?php if (strtotime($a['due_at']) < time()): ?><small>Closed</small><?php endif ?></td>
        <td><?= $a['handed_in'] ?> of <?= $approved ?></td>
        <td><?= $left ? '<span class="tag tag-pending">' . $left . '</span>' : 'None' ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>

<section class="panel" id="notices">
  <h2>Notices to the class</h2>
  <?php if ($teach): ?>
  <details<?= $notices ? '' : ' open' ?>>
    <summary>Post a notice</summary>
    <form method="post" class="form-card plain-form">
      <?= csrf_field() ?><input type="hidden" name="action" value="notice">
      <?php
      field('title', 'Title', '', 'text', 'required maxlength="160" placeholder="Bring your laptop on Thursday"');
      area('body', 'Message', '', 4, 'required maxlength="5000"');
      ?>
      <label class="check"><input type="checkbox" name="email" value="1"> <span>Also email it to the <?= plural($approved, 'enrolled student') ?></span></label>
      <button class="btn btn-small">Post notice</button>
    </form>
  </details>
  <?php endif ?>
  <?php notice_list($notices, false, $teach ? $u : null) ?>
</section>

<section class="panel">
  <h2>Students</h2>
  <?php if (!$students): ?><p class="empty">No students yet.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Student</th><?php if ($contacts): ?><th>Phone</th><th>Attendance</th><th>Work handed in</th><?php endif ?><?php if ($lessonCount): ?><th>Course progress</th><?php endif ?><?php if ($instructor): ?><th>Enrolment</th><th></th><?php endif ?></tr></thead>
    <tbody><?php foreach ($students as $s): $r = $rate($s); ?>
      <tr>
        <td><?= e($s['name']) ?><?php if ($contacts): ?><small><?= e($s['email']) ?></small><?php endif ?></td>
        <?php if ($contacts): ?>
        <td><?= e($s['phone']) ?></td>
        <td><?= $r === null ? 'Not marked' : "$r% <small>{$s['present']} of {$s['marked']} classes</small>" ?><?php if ($r !== null && $r < LOW_ATTENDANCE): ?> <span class="tag tag-cancelled">Low</span><?php endif ?></td>
        <td><?= $s['handed_in'] ?> of <?= count($assignments) ?></td>
        <?php endif ?>
        <?php if ($lessonCount): ?><td><?= progress_line($course($s), $course($s) . '%, ' . ($progress[$s['id']]['done'] ?? 0) . ' of ' . $lessonCount) ?></td><?php endif ?>
        <?php if ($instructor): ?>
        <td><?= tag($s['enrolment']) ?></td>
        <td class="actions">
          <?php if ($s['enrolment'] === 'pending') action_button('Approve', 'approve', ['student_id' => $s['id']]) ?>
          <?php action_button('Remove', 'remove', ['student_id' => $s['id']], "Remove {$s['name']} from this training?", 'btn-plain danger') ?>
        </td>
        <?php endif ?>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
  <?php if ($instructor) admit_forms() ?>
</section>
<?php app_footer();
