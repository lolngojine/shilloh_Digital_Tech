<?php
// Builds a training's self-paced content: modules, and the lessons in each.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/courses.php';
require_admin();

$id = query_id();
$t = row('SELECT * FROM trainings WHERE id = ?', [$id]) ?? not_found();
$errors = [];

if (is_post()) {
    $action = post('action');
    $m = row('SELECT * FROM course_modules WHERE id = ? AND training_id = ?', [post_int('module_id') ?? 0, $id]);
    $l = row('SELECT l.* FROM lessons l JOIN course_modules m ON m.id = l.module_id WHERE l.id = ? AND m.training_id = ?', [post_int('lesson_id') ?? 0, $id]);
    $step = post('dir') === 'up' ? -1 : 1;
    switch ($action) {
        case 'add_module':
        case 'edit_module':
            $title = post('title', 160);
            $summary = post('summary', 300);
            if ($title === '') {
                $errors['title'] = 'Give the module a title.';
                break;
            }
            if ($action === 'add_module') {
                q('INSERT INTO course_modules (training_id, title, summary, position) VALUES (?, ?, ?, ?)', [$id, $title, $summary ?: null, next_position('course_modules', 'training_id', $id)]);
                $new = db()->lastInsertId(); // before audit() adds a row of its own
                audit("added the module $title to {$t['title']}");
                flash('Module added. Now add its lessons.');
                redirect("admin/content.php?id=$id#module-$new");
            }
            if (!$m) not_found();
            q('UPDATE course_modules SET title = ?, summary = ? WHERE id = ?', [$title, $summary ?: null, $m['id']]);
            flash('Module saved.');
            redirect("admin/content.php?id=$id#module-{$m['id']}");
        case 'move_module':
            if ($m) move_item('course_modules', 'training_id', $id, $m['id'], $step);
            redirect("admin/content.php?id=$id#module-" . ($m['id'] ?? ''));
        case 'delete_module':
            if (!$m) not_found();
            delete_lesson_files('m.id', $m['id']);
            q('DELETE FROM course_modules WHERE id = ?', [$m['id']]);
            audit("deleted the module {$m['title']} from {$t['title']}");
            flash('Module deleted, with its lessons.');
            redirect("admin/content.php?id=$id");
        case 'move_lesson':
            if ($l) move_item('lessons', 'module_id', $l['module_id'], $l['id'], $step);
            redirect("admin/content.php?id=$id#module-" . ($l['module_id'] ?? ''));
        case 'delete_lesson':
            if (!$l) not_found();
            q('DELETE FROM lessons WHERE id = ?', [$l['id']]);
            delete_lesson_file($l['file']);
            audit("deleted the lesson {$l['title']} from {$t['title']}");
            flash('Lesson deleted.');
            redirect("admin/content.php?id=$id#module-{$l['module_id']}");
        default:
            not_found();
    }
}

$outline = course_outline($id);
$lessons = all_lessons($outline);
$minutes = array_sum(array_map(fn($l) => (int)$l['minutes'], $lessons));
[$total, $progress] = class_progress($id);
$enrolled = array_column(rows("SELECT student_id FROM enrolments WHERE training_id = ? AND status = 'approved'", [$id]), 'student_id');
$progress = array_intersect_key($progress, array_flip($enrolled)); // not people who have since left
$learners = count($enrolled);
$finished = count(array_filter($progress, fn($p) => $total && $p['done'] >= $total));
$average = $learners && $total ? (int)round(array_sum(array_column($progress, 'percent')) / $learners) : 0;

// Up, Down, Edit and Delete for one row. Up and Down are left out at the ends.
function order_buttons(string $action, array $fields, int $i, int $count): void
{
    if ($i > 0) action_button('Move up', $action, $fields + ['dir' => 'up']);
    if ($i < $count - 1) action_button('Move down', $action, $fields + ['dir' => 'down']);
}

app_header('Course content: ' . $t['title'], 'admin/trainings.php'); ?>
<p><a class="link" href="<?= url("admin/training.php?id=$id") ?>"><?= e($t['title']) ?></a></p>
<div class="page-head">
  <div>
    <h1>Course content</h1>
    <p><?= plural(count($outline), 'module') ?>, <?= plural(count($lessons), 'lesson') ?><?= $minutes ? ', about ' . minutes_text($minutes) : '' ?>.
      Learners work through it at their own pace, and see how much they have done as a percentage.</p>
  </div>
  <?php if ($lessons): ?><a class="btn btn-outline" href="<?= url("student/course.php?id=$id") ?>">Preview as a learner</a><?php endif ?>
</div>

<?php if ($lessons && $learners): ?>
<ul class="stats">
  <li><strong><?= $learners ?></strong> enrolled</li>
  <li><strong><?= $average ?>%</strong> average progress</li>
  <li><strong><?= $finished ?></strong> completed the course</li>
</ul>
<?php endif ?>

<?php errors_box($errors) ?>

<?php foreach ($outline as $mi => $m): $mid = $m['id']; $count = count($m['lessons']); ?>
<section class="panel module" id="module-<?= $mid ?>">
  <div class="page-head">
    <div>
      <p class="course-kind">Module <?= $mi + 1 ?></p>
      <h2><?= e($m['title']) ?></h2>
      <?php if ($m['summary']): ?><p><?= e($m['summary']) ?></p><?php endif ?>
    </div>
    <div class="button-row">
      <a class="btn btn-small" href="<?= url("admin/lesson_form.php?module=$mid") ?>">Add a lesson</a>
      <?php order_buttons('move_module', ['module_id' => $mid], $mi, count($outline)) ?>
      <?php action_button('Delete module', 'delete_module', ['module_id' => $mid], "Delete the module {$m['title']} with its " . plural($count, 'lesson') . ' and everyone\'s progress in them? This cannot be undone.', 'btn-plain danger') ?>
    </div>
  </div>
  <details>
    <summary>Rename this module</summary>
    <form method="post" class="form-card plain-form">
      <?= csrf_field() ?><input type="hidden" name="action" value="edit_module"><input type="hidden" name="module_id" value="<?= $mid ?>">
      <?php
      field('title', 'Title', $m['title'], 'text', 'required maxlength="160"');
      field('summary', 'Short summary (optional)', $m['summary'], 'text', 'maxlength="300"');
      ?>
      <button class="btn btn-small">Save module</button>
    </form>
  </details>
  <?php if (!$count): ?><p class="empty">No lessons yet. Use Add a lesson to put in a reading, a video, a document, a link to an IBM SkillsBuild or Huawei Talent activity, or a quiz.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>#</th><th>Lesson</th><th>Kind</th><th>Time</th><th></th></tr></thead>
    <tbody><?php foreach ($m['lessons'] as $li => $l): ?>
      <tr>
        <td><?= $mi + 1 ?>.<?= $li + 1 ?></td>
        <td><a class="link" href="<?= url('student/lesson.php?id=' . $l['id']) ?>"><?= e($l['title']) ?></a></td>
        <td><?= e(LESSON_KINDS[$l['kind']]) ?></td>
        <td><?= $l['minutes'] ? e(minutes_text((int)$l['minutes'])) : '' ?></td>
        <td class="actions">
          <a class="btn-plain" href="<?= url('admin/lesson_form.php?id=' . $l['id']) ?>">Edit</a>
          <?php order_buttons('move_lesson', ['lesson_id' => $l['id']], $li, $count) ?>
          <?php action_button('Delete', 'delete_lesson', ['lesson_id' => $l['id']], "Delete the lesson {$l['title']}?", 'btn-plain danger') ?>
        </td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>
<?php endforeach ?>

<section class="panel">
  <h2><?= $outline ? 'Add another module' : 'Add the first module' ?></h2>
  <?php if (!$outline): ?><p>A module is one part of the course, such as "Linux basics" or "Networking". You then add lessons to it.</p><?php endif ?>
  <form method="post" class="form-card plain-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="add_module">
    <?php
    field('title', 'Module title', $errors ? post('title') : '', 'text', 'required maxlength="160" placeholder="Getting started with the command line"');
    field('summary', 'Short summary (optional)', $errors ? post('summary') : '', 'text', 'maxlength="300"');
    ?>
    <button class="btn btn-small">Add module</button>
  </form>
</section>
<?php app_footer();
