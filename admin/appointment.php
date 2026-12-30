<?php
// One appointment: read the request, then confirm, decline or complete it.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/classroom.php';
require_admin();

$id = query_id();
$a = row('SELECT a.*, u.name, u.email, u.phone, u.institution, u.course FROM appointments a JOIN users u ON u.id = a.student_id WHERE a.id = ?', [$id]) ?? not_found();
$open = in_array($a['status'], ['pending', 'confirmed'], true);
$errors = [];

if (is_post()) {
    $action = post('action');
    $reply = post('reply', 500);
    $link = post('meeting_url', 300);
    if ($link !== '' && !valid_url($link)) $errors['meeting_url'] = 'The meeting link must start with http:// or https://.';
    if (!$open) $errors[] = 'This appointment is already closed.';
    if (!$errors) {
        $new = ['confirm' => 'confirmed', 'decline' => 'declined', 'complete' => 'completed'][$action] ?? not_found();
        $changed = transaction(function () use ($id, $new, $reply, $link, $a) {
            // The status check stops us overwriting a cancellation made a moment ago.
            $n = q("UPDATE appointments SET status = ?, reply = ?, meeting_url = ?, slot_id = IF(? = 'declined', NULL, slot_id)
                    WHERE id = ? AND status IN ('pending','confirmed')", [$new, $reply ?: null, $link ?: null, $new, $id])->rowCount();
            if ($new === 'declined' && post('keep_slot') === '' && $a['slot_id']) {
                q('DELETE FROM slots WHERE id = ? AND id NOT IN (SELECT slot_id FROM appointments WHERE slot_id IS NOT NULL)', [$a['slot_id']]);
            }
            return $n;
        });
        if ($changed) audit("marked {$a['name']}'s appointment on " . when($a['starts_at']) . " as $new");
        flash("Saved. The student sees this on their My learning page.");
        redirect("admin/appointment.php?id=$id");
    }
    $a['reply'] = $reply;
    $a['meeting_url'] = $link;
}

$wa = whatsapp($a['phone']);
$text = "Hello {$a['name']}, about your appointment on " . when($a['starts_at']) . ': ';
app_header('Appointment', 'admin/appointments.php'); ?>
<p><a class="link" href="<?= url('admin/appointments.php') ?>">All appointments</a></p>
<div class="page-head"><h1><?= e(when($a['starts_at'])) ?></h1><?= tag($a['status']) ?></div>
<?php errors_box($errors) ?>
<div class="two-col">
  <section class="panel">
    <h2><?= e($a['name']) ?></h2>
    <dl class="facts">
      <div><dt>Topic</dt><dd><?= e($a['topic']) ?></dd></div>
      <div><dt>Length</dt><dd><?= $a['minutes'] ?> minutes</dd></div>
      <div><dt>Email</dt><dd><a class="link" href="mailto:<?= e($a['email']) ?>"><?= e($a['email']) ?></a></dd></div>
      <div><dt>Phone</dt><dd><?= e($a['phone']) ?></dd></div>
      <div><dt>Studies</dt><dd><?= e(implode(', ', array_filter([$a['course'], $a['institution']])) ?: 'Not given') ?></dd></div>
      <div><dt>Notes</dt><dd class="keep-lines"><?= e($a['notes'] ?: 'None') ?></dd></div>
    </dl>
    <div class="button-row">
      <?php if (strtotime($a['starts_at']) + 60 * $a['minutes'] > time()) echo join_link(appointment_join($a), $a['meeting_url'] ? 'Open meeting' : 'Open classroom', 'btn btn-small') ?>
      <?php if ($wa): ?><a class="btn-plain" href="<?= e($wa . '?text=' . rawurlencode($text)) ?>" target="_blank" rel="noopener noreferrer">Message on WhatsApp</a><?php endif ?>
      <a class="btn-plain" href="<?= url('admin/student.php?id=' . $a['student_id']) ?>">Student record</a>
    </div>
  </section>
  <?php if ($open): ?>
  <form method="post" class="form-card">
    <h2>Reply</h2>
    <?php
    echo csrf_field();
    field('meeting_url', 'Meeting link (optional)', $a['meeting_url'], 'url', 'maxlength="300" placeholder="https://meet.google.com/..."', 'Leave empty to meet in the built-in online classroom.');
    area('reply', 'Message to the student (optional)', $a['reply'], 3, 'maxlength="500"');
    ?>
    <label class="check"><input type="checkbox" name="keep_slot" value="1"> If declining, keep this time open for other students</label>
    <div class="button-row">
      <button class="btn" name="action" value="confirm"><?= $a['status'] === 'confirmed' ? 'Save changes' : 'Confirm' ?></button>
      <?php if ($a['status'] === 'confirmed'): ?><button class="btn btn-outline" name="action" value="complete">Mark as completed</button><?php endif ?>
      <button class="btn btn-danger" name="action" value="decline">Decline</button>
    </div>
  </form>
  <?php else: ?>
  <section class="panel"><h2>Reply</h2><p><?= e($a['reply'] ?: 'No message was sent.') ?></p></section>
  <?php endif ?>
</div>
<?php app_footer();
