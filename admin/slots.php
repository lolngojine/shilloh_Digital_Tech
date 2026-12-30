<?php
// Times that students can book for one-to-one appointments.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require_admin();
$errors = [];
$days = [1, 2, 3, 4, 5];

if (is_post()) {
    if (post('action') === 'delete') {
        $n = q('DELETE FROM slots WHERE id = ? AND id NOT IN (SELECT slot_id FROM appointments WHERE slot_id IS NOT NULL)', [post_int('id') ?? 0])->rowCount();
        flash($n ? 'Time removed.' : 'That time is booked. Decline the appointment instead.', $n ? 'ok' : 'error');
        redirect('admin/slots.php');
    }
    $days = posted_weekdays();
    $from = valid_date(post('from'));
    $to = valid_date(post('to'));
    $start = valid_date(post('start'), 'H:i');
    $end = valid_date(post('end'), 'H:i');
    $minutes = post_int('minutes') ?? 0;
    if (!$from || !$to || $to < $from) $errors['from'] = 'Choose a first day and a last day, in order.';
    elseif ($from->diff($to)->days > 92) $errors['to'] = 'Add at most three months at a time.';
    if (!$start || !$end || $end <= $start) $errors['end'] = 'The end time must be after the start time.';
    if ($minutes < 10 || $minutes > 240) $errors['minutes'] = 'Appointments can be 10 to 240 minutes long.';
    if (!$days) $errors['days'] = 'Choose at least one day of the week.';

    if (!$errors) {
        [$added, $skipped] = transaction(function () use ($from, $to, $start, $end, $minutes, $days) {
            $added = $skipped = 0;
            for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) {
                if (!in_array((int)$d->format('N'), $days, true)) continue;
                $at = $d->setTime((int)$start->format('G'), (int)$start->format('i'));
                $last = $d->setTime((int)$end->format('G'), (int)$end->format('i'));
                for (; $at->modify("+$minutes minutes") <= $last; $at = $at->modify("+$minutes minutes")) {
                    if ($at <= new DateTimeImmutable()) continue;
                    $a = $at->format('Y-m-d H:i:s');
                    $b = $at->modify("+$minutes minutes")->format('Y-m-d H:i:s');
                    // Skip times that overlap another free time, or a class Jane is teaching.
                    $busy = val("SELECT 1 FROM slots WHERE starts_at < ? AND starts_at + INTERVAL minutes MINUTE > ?
                                 UNION SELECT 1 FROM class_sessions WHERE status = 'scheduled' AND starts_at < ? AND starts_at + INTERVAL minutes MINUTE > ? LIMIT 1", [$b, $a, $b, $a]);
                    if ($busy) { $skipped++; continue; }
                    q('INSERT INTO slots (starts_at, minutes) VALUES (?, ?)', [$a, $minutes]);
                    $added++;
                }
            }
            return [$added, $skipped];
        });
        if ($added) audit('added ' . plural($added, 'available time'));
        flash(plural($added, 'time') . ' added.' . ($skipped ? ' ' . plural($skipped, 'time') . ' skipped because you already have something then.' : ''), $added ? 'ok' : 'error');
        redirect('admin/slots.php');
    }
}

$slots = rows('SELECT s.*, a.id AS appointment_id, u.name FROM slots s LEFT JOIN appointments a ON a.slot_id = s.id LEFT JOIN users u ON u.id = a.student_id WHERE s.starts_at > NOW() ORDER BY s.starts_at LIMIT 400');
app_header('Available times', 'admin/slots.php'); ?>
<h1>Available times</h1>
<?php errors_box($errors) ?>
<div class="two-col">
  <form method="post" class="form-card">
    <h2>Add times</h2>
    <?= csrf_field() ?>
    <div class="field-row">
      <?php
      field('from', 'First day', post('from') ?: date('Y-m-d'), 'date', 'required');
      field('to', 'Last day', post('to') ?: date('Y-m-d', strtotime('+2 weeks')), 'date', 'required');
      ?>
    </div>
    <?php weekday_boxes($days) ?>
    <div class="field-row">
      <?php
      field('start', 'From', post('start') ?: '14:00', 'time', 'required');
      field('end', 'Until', post('end') ?: '16:00', 'time', 'required');
      field('minutes', 'Minutes each', post('minutes') ?: '30', 'number', 'required min="10" max="240"');
      ?>
    </div>
    <button class="btn">Add times</button>
  </form>
  <section class="panel">
    <h2>Coming up</h2>
    <?php if (!$slots): ?><p class="empty">No times yet. Students can only book the times you add here.</p><?php else: ?>
    <div class="table-wrap tall"><table>
      <thead><tr><th>Time</th><th>Booked by</th><th></th></tr></thead>
      <tbody><?php foreach ($slots as $s): ?>
        <tr>
          <td><?= e(when($s['starts_at'])) ?><small><?= $s['minutes'] ?> minutes</small></td>
          <td><?php if ($s['appointment_id']): ?><a class="link" href="<?= url('admin/appointment.php?id=' . $s['appointment_id']) ?>"><?= e($s['name']) ?></a><?php else: ?>Free<?php endif ?></td>
          <td class="actions"><?php if (!$s['appointment_id']) action_button('Remove', 'delete', ['id' => $s['id']]) ?></td>
        </tr>
      <?php endforeach ?></tbody>
    </table></div>
    <?php endif ?>
  </section>
</div>
<?php app_footer();
