<?php
// Public page for one training, with the enrol button.
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/cards.php';
require __DIR__ . '/includes/courses.php';

$id = query_id();
$t = row("SELECT t.*, (SELECT COUNT(*) FROM enrolments e WHERE e.training_id = t.id) AS taken FROM trainings t WHERE t.id = ?", [$id]);
$u = current_user();
if (!$t || ($t['status'] === 'draft' && !is_admin($u))) not_found();

if (is_post()) {
    $u = require_student();
    // Self-paced courses, as on IBM SkillsBuild, need no approval: learners start straight away.
    $self = $t['mode'] === SELF_PACED;
    $err = $t['status'] !== 'open' ? 'This training is not open for enrolment.' : enrol($id, $u['id'], $self ? 'approved' : 'pending');
    if ($err) {
        flash($err, 'error');
        redirect("training.php?id=$id");
    }
    flash($self ? 'You are enrolled. Start whenever you like: your progress is saved as you go.' : 'Your request is sent. You will see the class details here once it is approved.');
    redirect($self ? "student/course.php?id=$id" : 'student/index.php');
}
$outline = course_outline($id);
$lessonCount = count(all_lessons($outline));
$minutes = array_sum(array_map(fn($l) => (int)$l['minutes'], all_lessons($outline)));

$mine = $u ? row('SELECT status FROM enrolments WHERE training_id = ? AND student_id = ?', [$id, $u['id']]) : null;
$classes = rows("SELECT * FROM class_sessions WHERE training_id = ? AND status = 'scheduled' AND starts_at > NOW() ORDER BY starts_at LIMIT 60", [$id]);
$topics = array_filter(array_map('trim', explode("\n", (string)$t['description'])));
$facts = array_filter([
    'Dates' => date_range($t), 'Schedule' => $t['schedule_note'], 'Where' => $t['mode'], 'Fee' => fee($t['fee_kes']),
    'Seats' => seats_left($t), 'Offered through' => $t['pathway'],
]);
public_header($t['title']); ?>
<div class="banner">
  <div class="wrap">
    <a class="crumbs" href="<?= url('trainings.php') ?>">All trainings</a>
    <h1><?= e($t['title']) ?></h1>
    <p><?= e($t['summary']) ?></p>
  </div>
</div>
<section class="section">
  <div class="wrap detail">
    <div>
      <?php if ($t['status'] === 'draft'): ?><p class="notice">This is a draft. Only admins can see this page.</p><?php endif ?>
      <?php if ($topics): ?>
        <h2>What you will learn</h2>
        <ul class="checks"><?php foreach ($topics as $topic): ?><li><?= e($topic) ?></li><?php endforeach ?></ul>
      <?php endif ?>
      <?php if ($lessonCount): ?>
        <h2>Course outline</h2>
        <p class="meta"><?= plural(count($outline), 'module') ?> · <?= plural($lessonCount, 'lesson') ?><?= $minutes ? ' · about ' . minutes_text($minutes) : '' ?><?= $t['mode'] === SELF_PACED ? ' · learn at your own pace' : '' ?></p>
        <ol class="outline"><?php foreach ($outline as $m): if (!$m['lessons']) continue; ?>
          <li><strong><?= e($m['title']) ?></strong><small><?= e(implode(' · ', array_column($m['lessons'], 'title'))) ?></small></li>
        <?php endforeach ?></ol>
      <?php endif ?>
      <?php if (!$topics && !$classes && !$lessonCount): ?><p>The topics and class dates will be listed here soon. <a class="link" href="<?= url() ?>#contact">Ask a question</a> about this training.</p><?php endif ?>
      <?php if ($classes): ?>
        <h2>Class dates</h2>
        <ul class="plain-list"><?php foreach ($classes as $c): ?><li><strong><?= e(when($c['starts_at'])) ?></strong> <?= e($c['title']) ?></li><?php endforeach ?></ul>
      <?php endif ?>
    </div>
    <aside class="form-card">
      <dl class="facts"><?php foreach ($facts as $k => $v): ?><div><dt><?= $k ?></dt><dd><?= e($v) ?></dd></div><?php endforeach ?></dl>
      <?php if (is_admin($u)): ?><a class="btn" href="<?= url("admin/training.php?id=$id") ?>">Manage this training</a>
      <?php elseif ($u && !is_learner($u)): ?><a class="btn" href="<?= url(home_for($u)) ?>">Go to your dashboard</a>
      <?php elseif ($mine && $mine['status'] === 'approved' && $lessonCount): ?><p>You are enrolled.</p>
        <a class="btn" href="<?= url("student/course.php?id=$id") ?>">Go to the course</a>
      <?php elseif ($mine): ?><p><?= $mine['status'] === 'approved' ? 'You are enrolled.' : 'Your request is waiting for approval.' ?></p>
        <a class="btn" href="<?= url('student/index.php') ?>">Go to my learning</a>
      <?php elseif ($t['status'] !== 'open'): ?><p>Enrolment is closed.</p>
      <?php elseif (seats_left($t) === 'Full'): ?><p>This training is full. <a class="link" href="<?= url() ?>#contact">Ask about the next one</a>.</p>
      <?php elseif (!$u): ?><a class="btn" href="<?= url('login.php?next=' . urlencode("training.php?id=$id")) ?>">Sign in to enrol</a>
      <?php else: action_button($t['mode'] === SELF_PACED ? 'Enrol and start learning' : 'Enrol in this training', 'enrol', [], '', 'btn'); endif ?>
    </aside>
  </div>
</section>
<?php public_footer();
