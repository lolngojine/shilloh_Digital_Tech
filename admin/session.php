<?php
// One class session: details and the attendance register.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/people.php';
require __DIR__ . '/../includes/classroom.php';
require_admin();

$id = query_id();
$s = row('SELECT s.*, t.title AS training FROM class_sessions s LEFT JOIN trainings t ON t.id = s.training_id WHERE s.id = ?', [$id]) ?? not_found();
$students = class_list($s);

if (is_post()) {
    switch (post('action')) {
        case 'attendance':
            save_attendance($s, $students);
            break;
        case 'status':
            $new = $s['status'] === 'scheduled' ? 'cancelled' : 'scheduled';
            q('UPDATE class_sessions SET status = ? WHERE id = ?', [$new, $id]);
            audit("set the session {$s['title']} to $new");
            flash("This session is now $new.");
            break;
        case 'delete':
            q('DELETE FROM class_sessions WHERE id = ?', [$id]);
            audit("deleted the session {$s['title']}");
            flash('Session deleted.');
            redirect('admin/sessions.php');
    }
    redirect("admin/session.php?id=$id");
}

app_header($s['title'], 'admin/sessions.php'); ?>
<p><a class="link" href="<?= url($s['training_id'] ? 'admin/training.php?id=' . $s['training_id'] : 'admin/sessions.php') ?>"><?= e($s['training'] ?? 'All sessions') ?></a></p>
<div class="page-head">
  <div><h1><?= e($s['title']) ?></h1><p><?= tag($s['status']) ?> <?= e(when($s['starts_at'])) ?>, <?= $s['minutes'] ?> minutes</p></div>
  <div class="button-row">
    <?= join_link(session_join($s), $s['meeting_url'] ? 'Open meeting' : 'Open classroom', 'btn btn-outline') ?>
    <a class="btn" href="<?= url("admin/session_form.php?id=$id") ?>">Edit session</a>
  </div>
</div>
<div class="two-col">
  <section class="panel">
    <h2>Class list</h2>
    <?php attendance_form($students) ?>
  </section>
  <section class="panel">
    <h2>Details</h2>
    <dl class="facts">
      <?php foreach (array_filter(['Code' => $s['code'], 'Where' => $s['mode'], 'Place' => $s['location'], 'Meeting link' => $s['meeting_url'], 'Seats' => $s['training_id'] ? null : ($s['capacity'] ?? 'No limit'), 'Notes' => $s['notes']]) as $k => $v): ?>
        <div><dt><?= $k ?></dt><dd class="keep-lines"><?= e($v) ?></dd></div>
      <?php endforeach ?>
    </dl>
    <?php online_joiners($s) ?>
    <div class="button-row">
      <?php action_button($s['status'] === 'scheduled' ? 'Cancel session' : 'Restore session', 'status', [], $s['status'] === 'scheduled' ? 'Cancel this session? Students will see it as cancelled.' : '') ?>
      <?php action_button('Delete', 'delete', [], 'Delete this session and its attendance? This cannot be undone.', 'btn-plain danger') ?>
    </div>
  </section>
</div>
<?php app_footer();
