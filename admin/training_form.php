<?php
// Create a training, or edit one when ?id= is given.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require_admin();

$id = query_id();
$t = $id ? (row('SELECT * FROM trainings WHERE id = ?', [$id]) ?? not_found())
    : ['title' => '', 'pathway' => '', 'summary' => '', 'description' => '', 'mode' => '', 'schedule_note' => '', 'starts_on' => '', 'ends_on' => '', 'capacity' => '', 'fee_kes' => '', 'status' => 'draft'];
$statuses = ['draft' => 'Draft: only admins can see it', 'open' => 'Open: students can enrol', 'closed' => 'Closed: no new enrolments'];
$errors = [];

if (is_post()) {
    $t = [
        'title' => post('title', 160), 'pathway' => post('pathway'), 'summary' => post('summary', 300), 'description' => post('description', 5000),
        'mode' => post('mode'), 'schedule_note' => post('schedule_note', 120), 'starts_on' => post('starts_on'), 'ends_on' => post('ends_on'),
        'capacity' => post('capacity'), 'fee_kes' => post('fee_kes'), 'status' => post('status'),
    ];
    if ($t['title'] === '') $errors['title'] = 'Enter a title.';
    if ($t['summary'] === '') $errors['summary'] = 'Enter a short summary.';
    if (!in_array($t['pathway'], PATHWAYS, true) || !in_array($t['mode'], MODES, true) || !isset($statuses[$t['status']])) $errors[] = 'Choose an option from each list.';
    foreach (['starts_on', 'ends_on'] as $k) if ($t[$k] !== '' && !valid_date($t[$k])) $errors[$k] = 'Enter a valid date.';
    if ($t['ends_on'] !== '' && ($t['starts_on'] === '' || $t['ends_on'] < $t['starts_on'])) $errors['ends_on'] = 'The end date must come after the start date.';
    if ($t['capacity'] !== '' && !post_int('capacity')) $errors['capacity'] = 'Seats must be a whole number above 0, or empty for no limit.';
    if ($t['fee_kes'] !== '' && post_int('fee_kes') === null) $errors['fee_kes'] = 'The fee must be a whole number, or empty.';
    if (!$errors) {
        $values = array_map(fn($v) => $v === '' ? null : $v, array_values($t));
        if ($id) {
            q('UPDATE trainings SET ' . implode(' = ?, ', array_keys($t)) . ' = ? WHERE id = ?', [...$values, $id]);
        } else {
            q('INSERT INTO trainings (' . implode(', ', array_keys($t)) . ') VALUES (' . implode(', ', array_fill(0, count($t), '?')) . ')', $values);
        }
        $saved = $id ?: (int)db()->lastInsertId();
        audit(($id ? 'updated' : 'created') . " the training {$t['title']}");
        flash('Training saved.');
        redirect("admin/training.php?id=$saved");
    }
}

app_header($id ? 'Edit training' : 'Create a training', 'admin/trainings.php'); ?>
<h1><?= $id ? 'Edit training' : 'Create a training' ?></h1>
<?php errors_box($errors) ?>
<form method="post" class="form-card narrow">
  <?php
  echo csrf_field();
  field('title', 'Title', $t['title'], 'text', 'required maxlength="160" placeholder="Linux administration for beginners"');
  choose('pathway', 'Offered through', same(PATHWAYS), $t['pathway']);
  field('summary', 'Short summary', $t['summary'], 'text', 'required maxlength="300"');
  area('description', 'What students will learn, one topic per line', $t['description'], 6, 'maxlength="5000"');
  choose('mode', 'Where', same(MODES), $t['mode']);
  echo '<div class="field-row">';
  field('starts_on', 'Start date', $t['starts_on'], 'date');
  field('ends_on', 'End date', $t['ends_on'], 'date');
  echo '</div>';
  field('schedule_note', 'Schedule (optional)', $t['schedule_note'], 'text', 'maxlength="120" placeholder="4 days a week, evenings"');
  echo '<div class="field-row">';
  field('capacity', 'Seats', $t['capacity'], 'number', 'min="1"', 'Leave empty for no limit.');
  field('fee_kes', 'Fee in KES', $t['fee_kes'], 'number', 'min="0"', '0 shows as Free. Leave empty to hide it.');
  echo '</div>';
  choose('status', 'Status', $statuses, $t['status']);
  ?>
  <div class="button-row"><button class="btn">Save training</button><a class="link" href="<?= url($id ? "admin/training.php?id=$id" : 'admin/trainings.php') ?>">Cancel</a></div>
</form>
<?php app_footer();
