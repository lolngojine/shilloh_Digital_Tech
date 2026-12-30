<?php
// One assignment: the instructions and every student's work. Instructors and trainers mark it;
// mentors can read it. Class representatives do not see other students' work.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/teaching.php';
$u = require_class_role();

$id = query_id();
$a = row('SELECT a.*, t.title AS training FROM assignments a JOIN trainings t ON t.id = a.training_id WHERE a.id = ?', [$id]);
if (!$a || !in_class($u, $a['training_id']) || $u['role'] === 'class_rep') not_found();
$teach = can_teach($u, (int)$a['training_id']);

if (is_post()) {
    if (!$teach || post('action') !== 'mark') not_found();
    $sub = row('SELECT s.*, u.name, u.email FROM submissions s JOIN users u ON u.id = s.student_id WHERE s.assignment_id = ? AND s.student_id = ?', [$id, post_int('student_id') ?? 0]) ?? not_found();
    $score = post_int('score');
    $feedback = post('feedback', 5000);
    if ($a['max_score'] !== null && ($score === null || $score > $a['max_score'])) {
        flash("Give {$sub['name']} a mark from 0 to {$a['max_score']}.", 'error');
    } elseif ($a['max_score'] === null && $feedback === '') {
        flash("Write some feedback for {$sub['name']}.", 'error');
    } else {
        $first = $sub['marked_at'] === null;
        q('UPDATE submissions SET score = ?, feedback = ?, marked_by = ?, marked_at = NOW() WHERE assignment_id = ? AND student_id = ?',
            [$a['max_score'] === null ? null : $score, $feedback ?: null, $u['id'], $id, $sub['student_id']]);
        if ($first) send_mail($sub['email'], $sub['name'], "Your work for {$a['title']} is marked",
            "Hello {$sub['name']},\n\nYour work for {$a['title']} ({$a['training']}) has been marked"
            . ($a['max_score'] !== null ? ": $score out of {$a['max_score']}" : '') . ".\n\n"
            . ($feedback !== '' ? "Feedback from {$u['name']}:\n$feedback\n\n" : '')
            . 'See it here: ' . full_url("student/assignment.php?id=$id") . "\n\nShilloh Digital Tech\n");
        audit("marked {$sub['name']}'s work for {$a['title']}");
        flash("Saved the mark for {$sub['name']}.");
    }
    redirect("team/assignment.php?id=$id#s{$sub['student_id']}");
}

$work = rows("SELECT u.id, u.name, u.email, s.answer, s.link, s.submitted_at, s.score, s.feedback, s.marked_at, m.name AS marker
  FROM enrolments e JOIN users u ON u.id = e.student_id
  LEFT JOIN submissions s ON s.assignment_id = ? AND s.student_id = u.id
  LEFT JOIN users m ON m.id = s.marked_by
  WHERE e.training_id = ? AND e.status = 'approved'
  ORDER BY s.submitted_at IS NULL, s.marked_at IS NOT NULL, u.name", [$id, $a['training_id']]);
$handed = array_filter($work, fn($w) => $w['submitted_at'] !== null);
$marked = array_filter($handed, fn($w) => $w['marked_at'] !== null);
$scores = array_filter(array_column($marked, 'score'), fn($v) => $v !== null);

app_header($a['title'], 'team/index.php'); ?>
<p><a class="link" href="<?= url("team/training.php?id={$a['training_id']}#assignments") ?>"><?= e($a['training']) ?></a></p>
<div class="page-head">
  <div><h1><?= e($a['title']) ?></h1><p>Due <?= e(when($a['due_at'])) ?><?= $a['max_score'] !== null ? ", marked out of {$a['max_score']}" : ', feedback only' ?></p></div>
  <?php if ($teach): ?><a class="btn btn-outline" href="<?= url("team/assignment_form.php?id=$id") ?>">Edit assignment</a><?php endif ?>
</div>

<div class="stats">
  <div><strong><?= count($handed) ?> of <?= count($work) ?></strong>Handed in</div>
  <div><strong><?= count($handed) - count($marked) ?></strong>Waiting to be marked</div>
  <div><strong><?= count(array_filter($handed, fn($w) => $w['submitted_at'] > $a['due_at'])) ?></strong>Late</div>
  <div><strong><?= $scores ? round(array_sum($scores) / count($scores), 1) : '-' ?></strong>Average mark</div>
</div>

<section class="panel">
  <h2>Instructions</h2>
  <p class="keep-lines"><?= e($a['instructions']) ?></p>
</section>

<section class="panel">
  <h2>Students' work</h2>
  <?php if (!$work): ?><p class="empty">No students are enrolled yet.</p><?php endif ?>
  <ul class="plain-list work-list">
  <?php foreach ($work as $w): $sub = $w['submitted_at'] ? $w : null; ?>
    <li id="s<?= $w['id'] ?>">
      <div class="work-head"><strong><?= e($w['name']) ?></strong> <?= work_tag($sub, $a) ?>
        <?php if ($sub): ?><small>Handed in <?= e(when($w['submitted_at'])) ?><?= $w['marked_at'] ? ', marked by ' . e($w['marker'] ?? 'a former member of staff') : '' ?></small><?php endif ?></div>
      <?php if ($sub): ?>
        <?php if ($w['answer']): ?><p class="keep-lines work-answer"><?= e($w['answer']) ?></p><?php endif ?>
        <?php if ($w['link']): ?><p><a class="link" href="<?= e($w['link']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e($w['link']) ?></a></p><?php endif ?>
        <?php if ($teach): ?>
        <form method="post" class="add-row mark-form">
          <?= csrf_field() ?><input type="hidden" name="action" value="mark"><input type="hidden" name="student_id" value="<?= $w['id'] ?>">
          <?php if ($a['max_score'] !== null) field('score', "Mark out of {$a['max_score']}", $w['score'] ?? '', 'number', 'required min="0" max="' . $a['max_score'] . '"') ?>
          <label class="wide-field">Feedback<?= $a['max_score'] === null ? '' : ' (optional)' ?><textarea name="feedback" rows="2" maxlength="5000"<?= $a['max_score'] === null ? ' required' : '' ?>><?= e($w['feedback']) ?></textarea></label>
          <button class="btn btn-small"><?= $w['marked_at'] ? 'Update mark' : 'Save mark' ?></button>
        </form>
        <?php elseif ($w['feedback']): ?><p class="keep-lines"><small>Feedback: <?= e($w['feedback']) ?></small></p><?php endif ?>
      <?php endif ?>
    </li>
  <?php endforeach ?>
  </ul>
</section>
<?php app_footer();
