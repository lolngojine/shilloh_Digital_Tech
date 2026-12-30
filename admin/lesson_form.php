<?php
// Add a lesson to a module (?module=), or edit one (?id=).
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/courses.php';
require_admin();

$id = query_id();
if ($id) {
    $l = row('SELECT * FROM lessons WHERE id = ?', [$id]) ?? not_found();
    $moduleId = $l['module_id'];
} else {
    $moduleId = (int)filter_var(query_str('module'), FILTER_VALIDATE_INT);
    $l = ['title' => '', 'kind' => 'reading', 'body' => '', 'url' => '', 'file' => null, 'file_name' => null, 'minutes' => '', 'module_id' => $moduleId];
}
$m = row('SELECT * FROM course_modules WHERE id = ?', [$moduleId]) ?? not_found();
$t = row('SELECT * FROM trainings WHERE id = ?', [$m['training_id']]);
$modules = array_column(rows('SELECT id, title FROM course_modules WHERE training_id = ? ORDER BY position, id', [$t['id']]), 'title', 'id');
$errors = [];

if (is_post()) {
    $old = $l;
    $l = [
        'module_id' => post_int('module_id') ?? 0, 'title' => post('title', 160), 'kind' => post('kind'), 'minutes' => post('minutes'),
        'url' => post('url', 500), 'body' => post('body', 200000), 'file' => $old['file'], 'file_name' => $old['file_name'],
    ];
    $kind = $l['kind'];
    $usesFile = in_array($kind, ['video', 'file'], true);
    $usesUrl = in_array($kind, ['video', 'link'], true);
    $chosen = ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $keepFile = $usesFile && $l['file'] && !post('remove_file');

    if (!isset($modules[$l['module_id']])) $errors['module_id'] = 'Choose a module.';
    if ($l['title'] === '') $errors['title'] = 'Give the lesson a title.';
    if (!isset(LESSON_KINDS[$kind])) $errors['kind'] = 'Choose the kind of lesson.';
    if ($l['minutes'] !== '' && !in_array(post_int('minutes'), range(1, 1000), true)) $errors['minutes'] = 'Enter the time in minutes, such as 15, or leave it empty.';
    if (!$usesUrl) $l['url'] = '';
    if ($l['url'] !== '' && !valid_url($l['url'])) $errors['url'] = 'Enter a full web address starting with https://';
    if ($kind === 'link' && $l['url'] === '') $errors['url'] = 'Paste the address of the activity, such as the IBM SkillsBuild or Huawei Talent course page.';
    if ($kind === 'video' && $l['url'] === '' && !$chosen && !$keepFile) $errors['url'] = 'Paste a YouTube, Vimeo or Google Drive link, or upload a video file.';
    if ($kind === 'video' && $chosen && !in_array(strtolower(pathinfo((string)$_FILES['file']['name'], PATHINFO_EXTENSION)), ['mp4', 'webm'], true)) $errors['file'] = 'Upload the video as an MP4 or WebM file.';
    if ($kind === 'file' && !$chosen && !$keepFile) $errors['file'] = 'Choose the document to upload.';
    if ($kind === 'reading' && $l['body'] === '') $errors['body'] = 'Write the text of the reading.';
    if ($kind === 'quiz' && is_string($quiz = parse_quiz($l['body']))) $errors['body'] = $quiz;

    if (!$errors && $usesFile && $chosen) {
        $up = take_lesson_file();
        if (is_string($up)) $errors['file'] = $up;
        elseif ($up) [$l['file'], $l['file_name']] = $up;
    }
    if (!$errors) {
        if ($l['file'] && (!$usesFile || ($l['file'] === $old['file'] && !$keepFile))) $l['file'] = $l['file_name'] = null; // taken off
        $values = [$l['module_id'], $l['title'], $kind, $l['body'] ?: null, $l['url'] ?: null, $l['file'], $l['file_name'], $l['minutes'] === '' ? null : (int)$l['minutes']];
        if ($id) {
            $moved = $l['module_id'] !== $old['module_id'];
            q('UPDATE lessons SET module_id = ?, title = ?, kind = ?, body = ?, url = ?, file = ?, file_name = ?, minutes = ?' . ($moved ? ', position = ?' : '') . ' WHERE id = ?',
                [...$values, ...($moved ? [next_position('lessons', 'module_id', $l['module_id'])] : []), $id]);
        } else {
            q('INSERT INTO lessons (module_id, title, kind, body, url, file, file_name, minutes, position) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [...$values, next_position('lessons', 'module_id', $l['module_id'])]);
        }
        if ($old['file'] && $old['file'] !== $l['file']) delete_lesson_file($old['file']);
        audit(($id ? 'updated' : 'added') . " the lesson {$l['title']} in {$t['title']}");
        flash('Lesson saved.');
        redirect("admin/content.php?id={$t['id']}#module-{$l['module_id']}");
    }
}

// The fields that suit the chosen kind. main.js changes them when another kind is chosen.
$show = fn(string $kinds): string => in_array($l['kind'], explode(' ', $kinds), true) ? '' : ' hidden';
app_header($id ? 'Edit lesson' : 'Add a lesson', 'admin/trainings.php'); ?>
<p><a class="link" href="<?= url("admin/content.php?id={$t['id']}#module-{$m['id']}") ?>">Course content: <?= e($t['title']) ?></a></p>
<h1><?= $id ? 'Edit lesson' : 'Add a lesson' ?></h1>
<?php errors_box($errors) ?>
<form method="post" enctype="multipart/form-data" class="form-card narrow" data-lesson-form>
  <?php
  echo csrf_field();
  choose('module_id', 'Module', $modules, $l['module_id']);
  field('title', 'Title', $l['title'], 'text', 'required maxlength="160" placeholder="Navigating the file system"');
  choose('kind', 'Kind of lesson', LESSON_KINDS, $l['kind']);
  field('minutes', 'About how long it takes, in minutes (optional)', $l['minutes'], 'number', 'min="1" max="1000"', 'Learners see the time left in the course.');
  ?>
  <div data-kinds="video link"<?= $show("video link") ?>>
    <?php field('url', 'Web address', $l['url'], 'url', 'maxlength="500" placeholder="https://"', 'For a video: a YouTube, Vimeo or Google Drive link, shown inside the page. For an external activity: the page of the course or lab, such as on IBM SkillsBuild or Huawei Talent.') ?>
  </div>
  <div data-kinds="video file"<?= $show("video file") ?>>
    <label>Upload a file<?= $l['file'] ? ' to replace the current one' : '' ?>
      <input type="file" name="file" accept=".<?= implode(',.', array_keys(LESSON_FILES)) ?>"<?= error_attrs('file') ?>>
      <small>Up to <?= LESSON_MAX_MB ?> MB: PDF, Word, PowerPoint, Excel, images, ZIP, or an MP4 video. PDFs, images and videos open in the page.</small>
      <?php field_error('file') ?>
    </label>
    <?php if ($l['file']): ?>
      <p>Current file: <a class="link" href="<?= url('lesson_file.php?id=' . $id) ?>" target="_blank"><?= e($l['file_name']) ?></a></p>
      <label class="check"><input type="checkbox" name="remove_file" value="1"> <span>Remove this file</span></label>
    <?php endif ?>
  </div>
  <label><span data-kinds="reading video file link"<?= $show("reading video file link") ?>>Text for the learner<span data-kinds="video file link"<?= $show("video file link") ?>> (optional): what to do or look out for</span></span><span data-kinds="quiz"<?= $show("quiz") ?>>Questions</span>
    <textarea name="body" rows="14"<?= error_attrs('body') ?>><?= e($l['body']) ?></textarea>
    <small data-kinds="reading video file link"<?= $show("reading video file link") ?>>Leave a blank line between paragraphs. You can use # for a heading, - for a list, **bold**, `a command` and ``` on the lines before and after a block of code.</small>
    <small data-kinds="quiz"<?= $show("quiz") ?>>Write the question on one line and each answer on its own line below it. Start the right answer with * and the others with -. Leave a blank line between questions. Learners need <?= QUIZ_PASS ?>% to pass, and may try again.</small>
    <?php field_error('body') ?>
  </label>
  <pre class="example" data-kinds="quiz"<?= $show("quiz") ?>>Which command lists the files in a folder?
* ls
- cd
- rm

Which folder holds most settings files on Linux?
- /home
* /etc
- /bin</pre>
  <div class="button-row"><button class="btn">Save lesson</button><a class="link" href="<?= url("admin/content.php?id={$t['id']}#module-{$m['id']}") ?>">Cancel</a></div>
</form>
<?php app_footer();
