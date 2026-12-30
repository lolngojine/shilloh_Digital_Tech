<?php
// Instructors and trainers set an assignment for one of their trainings, or edit it when ?id= is given.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/teaching.php';
$u = require_class_role();

$id = query_id();
$old = $id ? (row('SELECT * FROM assignments WHERE id = ?', [$id]) ?? not_found()) : null;
if ($old && !can_teach($u, (int)$old['training_id'])) not_found();
$a = $old ?? ['training_id' => (int)query_str('training') ?: '', 'title' => '', 'instructions' => '', 'max_score' => 100];
$date = $old ? substr($old['due_at'], 0, 10) : date('Y-m-d', strtotime('+7 days'));
$time = $old ? substr($old['due_at'], 11, 5) : '23:59';
$trainings = array_filter(
    array_column(rows("SELECT id, title FROM trainings WHERE (status <> 'closed' OR id = ?) AND id IN (" . my_trainings_sql($u) . ') ORDER BY title', [(int)$a['training_id'], $u['id']]), 'title', 'id'),
    fn($tid) => can_teach($u, (int)$tid), ARRAY_FILTER_USE_KEY);
if (!$trainings) {
    flash('You can set assignments once you teach in a training.', 'error');
    redirect(home_for($u));
}
$errors = [];

if (is_post()) {
    if ($old && post('action') === 'delete') {
        q('DELETE FROM assignments WHERE id = ?', [$id]);
        audit("deleted the assignment {$old['title']}");
        flash('Assignment deleted, with everything students handed in for it.');
        redirect("team/training.php?id={$old['training_id']}#assignments");
    }
    $a = ['training_id' => post('training_id'), 'title' => post('title', 160), 'instructions' => post('instructions', 10000), 'max_score' => post('max_score')];
    $date = post('date');
    $time = post('time');
    $due = valid_date("$date $time", 'Y-m-d H:i');
    if (!isset($trainings[$a['training_id']])) $errors['training_id'] = 'Choose one of your trainings.';
    if ($a['title'] === '') $errors['title'] = 'Enter a title.';
    if ($a['instructions'] === '') $errors['instructions'] = 'Tell students what to do.';
    if (!$due) $errors['date'] = 'Choose the date and time it is due.';
    elseif (!$old && $due < new DateTimeImmutable()) $errors['date'] = 'The due date has already passed.';
    $max = post_int('max_score');
    if ($a['max_score'] !== '' && (!$max || $max > 1000)) $errors['max_score'] = 'Marks out of must be a whole number from 1 to 1000, or empty for feedback only.';
    if ($old && $max !== null && $a['max_score'] !== '' && (int)val('SELECT COALESCE(MAX(score), 0) FROM submissions WHERE assignment_id = ?', [$id]) > $max) {
        $errors['max_score'] = 'Some work already has a higher mark than that.';
    }

    if (!$errors) {
        $values = [(int)$a['training_id'], $a['title'], $a['instructions'], $due->format('Y-m-d H:i:s'), $a['max_score'] === '' ? null : $max];
        if ($old) {
            q('UPDATE assignments SET training_id = ?, title = ?, instructions = ?, due_at = ?, max_score = ? WHERE id = ?', [...$values, $id]);
            audit("updated the assignment {$a['title']}");
            flash('Assignment saved.');
        } else {
            q('INSERT INTO assignments (training_id, title, instructions, due_at, max_score, created_by) VALUES (?, ?, ?, ?, ?, ?)', [...$values, $u['id']]);
            $id = (int)db()->lastInsertId();
            audit("set the assignment {$a['title']}");
            flash('Assignment set. Students in the training see it on their page.');
        }
        redirect("team/assignment.php?id=$id");
    }
}

$title = $old ? 'Edit assignment' : 'Set an assignment';
app_header($title, 'team/index.php'); ?>
<h1><?= $title ?></h1>
<?php errors_box($errors) ?>
<form method="post" class="form-card narrow">
  <?php
  echo csrf_field();
  choose('training_id', 'Training', $trainings, $a['training_id']);
  field('title', 'Title', $a['title'], 'text', 'required maxlength="160" placeholder="Lab 2: users and permissions"');
  area('instructions', 'Instructions', $a['instructions'], 8, 'required maxlength="10000"');
  echo '<div class="field-row">';
  field('date', 'Due date', $date, 'date', 'required');
  field('time', 'Due time', $time, 'time', 'required');
  field('max_score', 'Marks out of (optional)', $a['max_score'], 'number', 'min="1" max="1000"', 'Leave empty to give feedback only.');
  echo '</div>';
  ?>
  <p class="hint">Students hand in a written answer, a link (for example GitHub or Google Drive), or both. Work handed in after the due time is marked as late.</p>
  <div class="button-row"><button class="btn">Save</button><a class="link" href="<?= url($old ? "team/assignment.php?id=$id" : ($a['training_id'] ? "team/training.php?id={$a['training_id']}" : 'team/index.php')) ?>">Cancel</a></div>
</form>
<?php if ($old): ?>
<section class="panel narrow">
  <h2>Delete this assignment</h2>
  <p>Everything students handed in for it, and their marks, is deleted too.</p>
  <?php action_button('Delete assignment', 'delete', [], 'Delete this assignment and all work handed in for it?', 'btn-plain danger') ?>
</section>
<?php endif;
app_footer();
