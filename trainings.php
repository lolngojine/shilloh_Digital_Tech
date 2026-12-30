<?php
// Public list of open trainings and stand-alone sessions.
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/cards.php';

if (is_post()) { // book a seat in a stand-alone session
    $u = current_user() ?? redirect('login.php?next=trainings.php');
    if (!is_learner($u)) $err = 'Only student accounts can book a seat.';
    else $err = book_seat(post_int('session_id') ?? 0, $u['id']);
    flash($err ?? 'Your seat is booked. You can see the details below.', $err ? 'error' : 'ok');
    redirect($err ? 'trainings.php' : 'student/index.php');
}

$trainings = open_trainings();
$sessions = open_sessions();
public_header('Trainings and sessions'); ?>
<div class="banner">
  <div class="wrap">
    <h1>Trainings and sessions</h1>
    <p>A training is a full course with several classes. A session is a single class or workshop.</p>
  </div>
</div>
<section class="section alt">
  <div class="wrap">
    <h2>Open trainings</h2>
    <?php training_list($trainings) ?>
  </div>
</section>
<section class="section">
  <div class="wrap">
    <h2>Single sessions</h2>
    <?php session_list($sessions) ?>
  </div>
</section>
<?php public_footer();
