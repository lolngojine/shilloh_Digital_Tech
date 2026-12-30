<?php
// A student reads an assignment and hands in their work. They can change it until it is marked.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/teaching.php';
$u = require_student();

$id = query_id();
$a = row("SELECT a.*, t.title AS training FROM assignments a JOIN trainings t ON t.id = a.training_id
          JOIN enrolments e ON e.training_id = a.training_id AND e.student_id = ? AND e.status = 'approved' WHERE a.id = ?", [$u['id'], $id]) ?? not_found();
$sub = row('SELECT * FROM submissions WHERE assignment_id = ? AND student_id = ?', [$id, $u['id']]);
$locked = $sub && $sub['marked_at'] !== null;
$errors = [];
$answer = $sub['answer'] ?? '';
$link = $sub['link'] ?? '';

if (is_post()) {
    $answer = post('answer', 20000);
    $link = post('link', 300);
    if ($locked) $errors[] = 'This work has been marked, so it can no longer be changed.';
    if ($answer === '' && $link === '') $errors['answer'] = 'Write your answer, add a link to your work, or both.';
    if ($link !== '' && !valid_url($link)) $errors['link'] = 'The link must start with http:// or https://.';
    if (!$errors) {
        // If it was marked a moment ago, the marked work is kept as it is.
        q('INSERT INTO submissions (assignment_id, student_id, answer, link, submitted_at) VALUES (?, ?, ?, ?, NOW())
           ON DUPLICATE KEY UPDATE answer = IF(marked_at IS NULL, VALUES(answer), answer), link = IF(marked_at IS NULL, VALUES(link), link),
             submitted_at = IF(marked_at IS NULL, VALUES(submitted_at), submitted_at)', [$id, $u['id'], $answer ?: null, $link ?: null]);
        $late = strtotime($a['due_at']) < time();
        flash(($sub ? 'Your work is updated.' : 'Your work is handed in.') . ($late ? ' It is after the due time, so it is marked as late.' : ''), $late ? 'error' : 'ok');
        redirect("student/assignment.php?id=$id");
    }
}

app_header($a['title'], 'student/index.php'); ?>
<p><a class="link" href="<?= url('student/index.php#assignments') ?>">My learning</a></p>
<div class="page-head">
  <div><h1><?= e($a['title']) ?></h1><p><?= e($a['training']) ?>. Due <?= e(when($a['due_at'])) ?></p></div>
  <?= work_tag($sub, $a) ?>
</div>
<section class="panel">
  <h2>What to do</h2>
  <p class="keep-lines"><?= e($a['instructions']) ?></p>
  <?php if ($a['max_score'] !== null): ?><p><small>Marked out of <?= $a['max_score'] ?>.</small></p><?php endif ?>
</section>

<?php if ($locked): ?>
<section class="panel">
  <h2>Your mark</h2>
  <p class="big-score"><?= e(score_text($sub, $a)) ?></p>
  <?php if ($sub['feedback']): ?><h3>Feedback</h3><p class="keep-lines"><?= e($sub['feedback']) ?></p><?php endif ?>
  <h3>What you handed in</h3>
  <?php if ($sub['answer']): ?><p class="keep-lines work-answer"><?= e($sub['answer']) ?></p><?php endif ?>
  <?php if ($sub['link']): ?><p><a class="link" href="<?= e($sub['link']) ?>" target="_blank" rel="noopener noreferrer"><?= e($sub['link']) ?></a></p><?php endif ?>
</section>
<?php else: ?>
<?php errors_box($errors) ?>
<form method="post" class="form-card narrow">
  <h2><?= $sub ? 'Change your work' : 'Hand in your work' ?></h2>
  <?php if ($sub): ?><p>You handed this in on <?= e(when($sub['submitted_at'])) ?>. You can change it until it is marked.</p><?php endif ?>
  <?php
  echo csrf_field();
  area('answer', 'Your answer', $answer, 10, 'maxlength="20000"');
  field('link', 'Link to your work (optional)', $link, 'url', 'maxlength="300" placeholder="https://github.com/..."', 'For example a GitHub repository or a Google Drive file shared so anyone with the link can view it.');
  ?>
  <button class="btn"><?= $sub ? 'Update my work' : 'Hand in' ?></button>
</form>
<?php endif;
app_footer();
