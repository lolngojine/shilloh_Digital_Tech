<?php
// A training's self-paced course: how far the learner has got, and every module and lesson.
// Admins and the training's team can open it too, to see it as learners do.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/courses.php';
$u = require_login();

$id = query_id();
$t = row('SELECT * FROM trainings WHERE id = ?', [$id]) ?? not_found();
if (!can_study($u, $id)) {
    if (!is_learner($u)) not_found();
    flash('Enrol in this training to open its course. Once you are approved, it appears on My learning.', 'error');
    redirect("training.php?id=$id");
}
$learner = is_learner($u);
$outline = course_outline($id, $learner ? $u['id'] : 0);
$s = outline_stats($outline);
$start = match (true) { $s['done'] === 0 => 'Start the course', $s['finished_at'] !== null => 'Review the course', default => 'Continue' };

app_header($t['title'], course_menu($u)); ?>
<p><a class="link" href="<?= url($learner ? 'student/index.php' : (is_admin($u) ? "admin/content.php?id=$id" : "team/training.php?id=$id")) ?>"><?= $learner ? 'My learning' : (is_admin($u) ? 'Course content' : e($t['title'])) ?></a></p>
<?php if (!$learner): ?><p class="notice">You are seeing this course as a learner would. Your own progress is not recorded.</p><?php endif ?>

<section class="course-hero">
  <div>
    <p class="course-kind"><?= e($t['pathway']) ?><?= $t['mode'] === SELF_PACED ? ' · Self-paced' : '' ?></p>
    <h1><?= e($t['title']) ?></h1>
    <p><?= e($t['summary']) ?></p>
    <p class="meta"><?= plural(count($outline), 'module') ?> · <?= plural($s['total'], 'lesson') ?><?= $s['minutes'] ? ' · about ' . minutes_text($s['minutes']) : '' ?></p>
    <?php if ($s['next']): ?><a class="btn" href="<?= url('student/lesson.php?id=' . $s['next']['id']) ?>"><?= $start ?><?= $s['done'] && !$s['finished_at'] ? ': ' . e($s['next']['title']) : '' ?></a><?php endif ?>
  </div>
  <?php if ($s['total']): ?>
  <div class="hero-progress">
    <?= progress_ring($s['percent']) ?>
    <p><?= $s['done'] ?> of <?= plural($s['total'], 'lesson') ?> complete<?php if ($s['left'] && !$s['finished_at']): ?><small>About <?= minutes_text($s['left']) ?> left</small><?php endif ?></p>
  </div>
  <?php endif ?>
</section>

<?php if ($s['finished_at']): ?>
<p class="notice ok" role="status"><strong>Course complete.</strong> You finished every lesson on <?= e(day($s['finished_at'])) ?>. Well done!</p>
<?php endif ?>

<?php if (!$s['total']): ?>
<section class="panel"><p class="empty">The lessons for this course are still being prepared. Check back soon.</p></section>
<?php endif ?>

<?php foreach ($outline as $mi => $m): if (!$m['lessons']) continue;
    $done = count(array_filter($m['lessons'], fn($l) => $l['completed_at'] !== null)); ?>
<section class="panel module">
  <div class="page-head">
    <div>
      <p class="course-kind">Module <?= $mi + 1 ?></p>
      <h2><?= e($m['title']) ?></h2>
      <?php if ($m['summary']): ?><p><?= e($m['summary']) ?></p><?php endif ?>
    </div>
    <?php if ($learner): ?><span class="<?= $done === count($m['lessons']) ? 'tag tag-completed' : 'tag' ?>"><?= $done ?> of <?= count($m['lessons']) ?> done</span><?php endif ?>
  </div>
  <ol class="lesson-list">
    <?php foreach ($m['lessons'] as $l): ?>
    <li<?= $l['completed_at'] !== null ? ' class="is-done"' : '' ?>>
      <?= lesson_mark($l) ?>
      <div><a class="link" href="<?= url('student/lesson.php?id=' . $l['id']) ?>"><?= e($l['title']) ?></a><small><?= e(lesson_meta($l)) ?></small></div>
    </li>
    <?php endforeach ?>
  </ol>
</section>
<?php endforeach;
app_footer();
