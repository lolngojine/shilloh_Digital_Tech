<?php
// One lesson of a self-paced course, with the course outline beside it.
// Learners mark it complete, or pass its quiz, and move on to the next.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/courses.php';
$u = require_login();

$id = query_id();
$l = row('SELECT l.*, m.training_id, m.title AS module FROM lessons l JOIN course_modules m ON m.id = l.module_id WHERE l.id = ?', [$id]) ?? not_found();
$tid = $l['training_id'];
if (!can_study($u, $tid)) {
    if (!is_learner($u)) not_found();
    flash('Enrol in this training to open its lessons.', 'error');
    redirect("training.php?id=$tid");
}
$t = row('SELECT * FROM trainings WHERE id = ?', [$tid]);
$learner = is_learner($u);
$quiz = $l['kind'] === 'quiz' ? parse_quiz((string)$l['body']) : null;

$outline = course_outline($tid, $learner ? $u['id'] : 0);
$lessons = all_lessons($outline);
$at = (int)array_search($id, array_column($lessons, 'id'), true);
$prev = $lessons[$at - 1] ?? null;
$next = $lessons[$at + 1] ?? null;
$after = $next ? 'student/lesson.php?id=' . $next['id'] : "student/course.php?id=$tid";

if (is_post()) {
    if (!$learner) not_found();
    switch (post('action')) {
        case 'complete':
            mark_complete($id, $u['id'], true);
            if (outline_stats(course_outline($tid, $u['id']))['finished_at']) {
                flash("You have completed {$t['title']}. Well done!");
                audit("completed the course {$t['title']}");
                redirect("student/course.php?id=$tid");
            }
            redirect($after);
        case 'undo':
            mark_complete($id, $u['id'], false);
            redirect("student/lesson.php?id=$id");
        case 'quiz':
            if (!is_array($quiz)) not_found();
            $answers = [];
            $right = 0;
            foreach ($quiz as $n => $q) {
                $a = $_POST['a'][$n] ?? null;
                $answers[$n] = is_string($a) && ctype_digit($a) ? (int)$a : null;
                $right += (int)($answers[$n] === $q['answer']);
            }
            $score = (int)round(100 * $right / count($quiz));
            record_quiz($id, $u['id'], $score);
            $_SESSION['quiz'][$id] = ['answers' => $answers, 'score' => $score, 'right' => $right];
            redirect("student/lesson.php?id=$id#result");
    }
    not_found();
}

if ($learner) mark_opened($id, $u['id']);
$mine = $lessons[$at];
$done = $mine['completed_at'] !== null;
$result = $_SESSION['quiz'][$id] ?? null; // shown once, after the quiz is sent
unset($_SESSION['quiz'][$id]);
$stats = outline_stats($outline);
$ext = $l['file'] ? pathinfo($l['file'], PATHINFO_EXTENSION) : '';
$embed = $l['kind'] === 'video' ? video_embed($l['url']) : null;
$moduleNo = 0;
foreach ($outline as $i => $m) if ($m['id'] === $l['module_id']) $moduleNo = $i + 1;

app_header($l['title'], course_menu($u)); ?>
<div class="lesson-layout">
  <aside class="lesson-side" aria-label="Course outline">
    <a class="link side-course" href="<?= url("student/course.php?id=$tid") ?>"><?= e($t['title']) ?></a>
    <?php if ($learner) echo progress_line($stats['percent'], $stats['percent'] . '% complete') ?>
    <?php foreach ($outline as $i => $m): if (!$m['lessons']) continue; ?>
      <h2>Module <?= $i + 1 ?>: <?= e($m['title']) ?></h2>
      <ol class="lesson-list small">
        <?php foreach ($m['lessons'] as $x): ?>
        <li<?= $x['completed_at'] !== null ? ' class="is-done"' : '' ?>><?= lesson_mark($x) ?><a href="<?= url('student/lesson.php?id=' . $x['id']) ?>"<?= $x['id'] === $id ? ' aria-current="page"' : '' ?>><?= e($x['title']) ?></a></li>
        <?php endforeach ?>
      </ol>
    <?php endforeach ?>
  </aside>

  <article class="lesson-main">
    <p class="course-kind">Module <?= $moduleNo ?>: <?= e($l['module']) ?></p>
    <h1><?= e($l['title']) ?></h1>
    <p class="meta"><?= e(lesson_meta($mine)) ?><?= $done ? ' · <span class="tag tag-completed">Completed</span>' : '' ?></p>
    <?php if (is_admin($u)): ?><p><a class="link" href="<?= url("admin/lesson_form.php?id=$id") ?>">Edit this lesson</a></p><?php endif ?>

    <?php if ($l['kind'] === 'video'): ?>
      <?php if ($embed): ?>
        <div class="video-frame"><iframe src="<?= e($embed) ?>" title="<?= e($l['title']) ?>" allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
      <?php elseif (is_video_file($l['file'])): ?>
        <video class="video-file" controls preload="metadata" src="<?= lesson_file_url($l) ?>"></video>
      <?php elseif ($l['url']): ?>
        <p><a class="btn" href="<?= e($l['url']) ?>" target="_blank" rel="noopener noreferrer">Watch the video</a></p>
      <?php endif ?>
    <?php endif ?>

    <?php if ($l['kind'] === 'file' && $l['file']): ?>
      <?php if ($ext === 'pdf'): ?><iframe class="doc-frame" src="<?= lesson_file_url($l) ?>" title="<?= e($l['file_name']) ?>"></iframe>
      <?php elseif (in_array($ext, ['png', 'jpg', 'jpeg'], true)): ?><img class="lesson-image" src="<?= lesson_file_url($l) ?>" alt="<?= e($l['title']) ?>">
      <?php elseif ($ext === 'mp3'): ?><audio controls src="<?= lesson_file_url($l) ?>"></audio>
      <?php elseif (is_video_file($l['file'])): ?><video class="video-file" controls preload="metadata" src="<?= lesson_file_url($l) ?>"></video>
      <?php endif ?>
      <p><a class="btn btn-outline" href="<?= lesson_file_url($l) ?>" target="_blank" download="<?= e($l['file_name']) ?>">Download <?= e($l['file_name']) ?></a></p>
    <?php endif ?>

    <?php if ($l['kind'] !== 'quiz' && $l['body']): ?><div class="lesson-text"><?= rich_text($l['body']) ?></div><?php endif ?>

    <?php if ($l['kind'] === 'link'): ?>
      <div class="launch">
        <p>This activity opens on another site in a new tab. When you have finished it, come back here and mark it complete.</p>
        <a class="btn" href="<?= e($l['url']) ?>" target="_blank" rel="noopener noreferrer">Launch the activity</a>
      </div>
    <?php endif ?>

    <?php if ($l['kind'] === 'quiz'): ?>
      <?php if (!is_array($quiz)): ?><p class="notice error">This quiz is being fixed. Please come back to it later.</p>
      <?php else: ?>
        <?php if ($result): $passed = $result['score'] >= QUIZ_PASS; ?>
        <div class="notice <?= $passed ? 'ok' : 'error' ?>" id="result" role="status" tabindex="-1">
          <p><strong>You scored <?= $result['score'] ?>%</strong>: <?= $result['right'] ?> of <?= count($quiz) ?> right.
            <?= $passed ? 'You passed.' : 'You need ' . QUIZ_PASS . '% to pass. Look again at the questions marked below, then try again.' ?></p>
        </div>
        <?php elseif ($mine['attempts']): ?>
        <p class="notice <?= $done ? 'ok' : '' ?>">Your best score is <?= (int)$mine['score'] ?>% after <?= $mine['attempts'] === 1 ? '1 try' : $mine['attempts'] . ' tries' ?>.<?= $done ? ' You have passed this quiz, and may take it again for practice.' : ' You need ' . QUIZ_PASS . '% to pass.' ?></p>
        <?php else: ?>
        <p><?= plural(count($quiz), 'question') ?>. You need <?= QUIZ_PASS ?>% to pass, and you may try as often as you like.</p>
        <?php endif ?>
        <form method="post" class="quiz">
          <?= csrf_field() ?><input type="hidden" name="action" value="quiz">
          <?php foreach ($quiz as $n => $q): $picked = $result['answers'][$n] ?? null; $right = $result && $picked === $q['answer']; ?>
          <fieldset class="<?= $result ? ($right ? 'is-right' : 'is-wrong') : '' ?>">
            <legend><?= $n + 1 ?>. <?= e($q['question']) ?></legend>
            <?php foreach ($q['options'] as $i => $o): ?>
            <label class="check"><input type="radio" name="a[<?= $n ?>]" value="<?= $i ?>" required<?= $picked === $i ? ' checked' : '' ?><?= $learner ? '' : ' disabled' ?>> <span><?= e($o) ?></span></label>
            <?php endforeach ?>
            <?php if ($result): ?><p class="quiz-mark"><?= $right ? 'Correct' : ($picked === null ? 'Not answered' : 'Not quite') ?></p><?php endif ?>
          </fieldset>
          <?php endforeach ?>
          <?php if ($learner): ?><button class="btn"><?= $mine['attempts'] ? 'Send my answers again' : 'Send my answers' ?></button><?php endif ?>
        </form>
      <?php endif ?>
    <?php endif ?>

    <div class="lesson-foot">
      <?php if ($prev): ?><a class="btn btn-outline" href="<?= url('student/lesson.php?id=' . $prev['id']) ?>">Previous</a><?php else: ?><span></span><?php endif ?>
      <?php if ($learner && $l['kind'] !== 'quiz'): ?>
        <?php if ($done): action_button('Mark as not complete', 'undo', [], '', 'btn-plain');
        else: action_button($next ? 'Mark as complete and go on' : 'Mark as complete', 'complete', [], '', 'btn'); endif ?>
      <?php endif ?>
      <?php if ($next): ?><a class="<?= $done || !$learner ? 'btn' : 'btn btn-outline' ?>" href="<?= url($after) ?>">Next</a>
      <?php else: ?><a class="btn btn-outline" href="<?= url("student/course.php?id=$tid") ?>">Back to the course</a><?php endif ?>
    </div>
  </article>
</div>
<?php app_footer();
