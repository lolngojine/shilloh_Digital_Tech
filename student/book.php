<?php
// Book a one-to-one appointment from the times an admin has opened.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
$u = require_student();
const MAX_WAITING = 3; // stops one person filling the calendar

$errors = [];
if (is_post()) {
    if (!in_array(post('topic'), TOPICS, true)) $errors['topic'] = 'Choose what you would like to talk about.';
    if (!post_int('slot_id')) $errors['slot_id'] = 'Choose a time.';
    if (val("SELECT COUNT(*) FROM appointments WHERE student_id = ? AND status IN ('pending','confirmed') AND starts_at > NOW()", [$u['id']]) >= MAX_WAITING) {
        $errors[] = 'You already have ' . MAX_WAITING . ' upcoming appointments. Cancel one to book another.';
    }
    if (!$errors && ($err = book_slot(post_int('slot_id'), $u['id'], post('topic'), post('notes', 2000)))) $errors[] = $err;
    if (!$errors) {
        flash('Your appointment is requested. Check this page for the confirmation.');
        redirect('student/index.php');
    }
}

$slots = rows('SELECT s.* FROM slots s LEFT JOIN appointments a ON a.slot_id = s.id WHERE s.starts_at > NOW() AND a.id IS NULL ORDER BY s.starts_at LIMIT 200');
$days = [];
foreach ($slots as $s) $days[date('l j F', strtotime($s['starts_at']))][] = $s;

app_header('Book an appointment', 'student/book.php'); ?>
<h1>Book an appointment</h1>
<?php errors_box($errors) ?>
<?php if (!$slots): ?>
  <div class="panel"><p class="empty">There are no free times right now. <a class="link" href="<?= url() ?>#contact">Send a message</a> and we will find one for you.</p></div>
<?php else: ?>
<form method="post" class="form-card">
  <?= csrf_field() ?>
  <p>Choose a time. All times are in Nairobi time (EAT).</p>
  <?php field_error('slot_id') ?>
  <div class="slot-days" id="f-slot_id" tabindex="-1">
  <?php foreach ($days as $label => $list): ?>
    <fieldset class="slots">
      <legend><?= e($label) ?></legend>
      <?php foreach ($list as $s): ?>
        <label><input type="radio" name="slot_id" value="<?= $s['id'] ?>" required<?= post_int('slot_id') === $s['id'] ? ' checked' : '' ?>><span><?= date('H:i', strtotime($s['starts_at'])) ?> <small><?= $s['minutes'] ?> min</small></span></label>
      <?php endforeach ?>
    </fieldset>
  <?php endforeach ?>
  </div>
  <?php
  choose('topic', 'What would you like to talk about?', same(TOPICS), post('topic'));
  area('notes', 'Anything Jane should know before you meet? (optional)', post('notes', 2000), 4, 'maxlength="2000"');
  ?>
  <button class="btn">Request appointment</button>
</form>
<?php endif;
app_footer();
