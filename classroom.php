<?php
// The online classroom. With no room chosen: the online classes and appointments coming up.
// ?session=, ?appointment= or ?room=team: that live video room. Add &go=1 to go straight in.
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/classroom.php';
$u = require_login();
if ($u['role'] === 'investor') redirect(home_for($u));

$kind = match (true) { isset($_GET['session']) => 'session', isset($_GET['appointment']) => 'appointment', query_str('room') === TEAM_ROOM => TEAM_ROOM, default => null };
$c = classroom_config();
$staff = !is_learner($u);

if ($kind) {
    $rid = (int)filter_var(query_str($kind), FILTER_VALIDATE_INT);
    $room = find_room($u, $kind, $rid) ?? not_found();
    $self = 'classroom.php?' . ($kind === TEAM_ROOM ? 'room=team' : "$kind=$rid");
    $shut = room_shut($room);
    if ($room['outside'] && !$shut && query_str('go')) redirect_out($room['outside']);
    if (!$room['outside'] && !$shut && query_str('go')) {
        log_visit($u, $room);
        redirect_out(jitsi_url($room, $u));
    }
    if ($c['embed'] && !$room['outside'] && !$shut) log_visit($u, $room);
    $visitors = $staff && $kind !== TEAM_ROOM ? room_visitors($room['key']) : [];

    app_header($room['title'], 'classroom.php'); ?>
<p><a class="link" href="<?= url('classroom.php') ?>">Online classes</a></p>
<div class="page-head">
  <div>
    <h1><?= e($room['title']) ?></h1>
    <p><?= e($room['about']) ?><?= $room['starts_at'] ? ', ' . e(when($room['starts_at'])) . ', ' . $room['minutes'] . ' minutes' : '' ?></p>
  </div>
  <?php if (!$shut && !$room['outside']): ?><span class="tag tag-open">Open</span><?php endif ?>
</div>

<?php if ($shut && $shut[0] === 'opens'): ?>
<section class="panel room-wait" data-reload-at="<?= $shut[1] ?>">
  <h2>The classroom opens at <?= date('H:i', $shut[1]) ?><?= date('Y-m-d', $shut[1]) !== date('Y-m-d') ? ' on ' . e(day(date('Y-m-d', $shut[1]))) : '' ?></h2>
  <p><?= ROOM_EARLY ?> minutes before the class starts. This page opens the room by itself when it is time, so you can leave it open.</p>
</section>
<?php elseif ($shut): ?>
<section class="panel"><h2>This class has finished</h2><p>The classroom closed at <?= date('H:i', $shut[1]) ?>. <a class="link" href="<?= url('classroom.php') ?>">See the next online classes</a></p></section>
<?php elseif ($room['outside']): ?>
<section class="panel room-join">
  <h2>This class meets on another service</h2>
  <p>Your <?= $staff ? 'team' : 'teacher' ?> set a meeting link for it. It opens in a new tab.</p>
  <a class="btn" href="<?= e($room['outside']) ?>" target="_blank" rel="noopener noreferrer">Join the meeting</a>
</section>
<?php elseif ($c['embed']): ?>
<div class="room-frame" id="room" data-domain="<?= e($c['domain']) ?>" data-room="<?= e(room_name($room['key'])) ?>" data-name="<?= e($u['name']) ?>" data-subject="<?= e($room['title']) ?>">
  <p>Loading the classroom. If nothing appears, <a class="link" href="<?= url("$self&go=1") ?>" target="_blank">open it in a new tab</a>.</p>
</div>
<script src="https://<?= e($c['domain']) ?>/external_api.js"></script>
<?php else: ?>
<section class="panel room-join">
  <h2>Ready to join?</h2>
  <p>The classroom opens in a new tab, with your name filled in. Allow your camera and microphone when the browser asks.
    You can share your screen, chat, raise your hand and use the whiteboard there.</p>
  <a class="btn" href="<?= url("$self&go=1") ?>" target="_blank">Join the online class</a>
  <?php if ($staff && $c['domain'] === 'meet.jit.si'): ?>
  <p class="meta">To start the room, the person leading it signs in on Jitsi once, with a Google, GitHub or Facebook account, and becomes its moderator. Until then, learners wait in the lobby.</p>
  <?php endif ?>
</section>
<?php endif ?>

<div class="two-col">
  <section class="panel">
    <h2>Before you join</h2>
    <ul class="checks">
      <li>Use Chrome, Edge or Firefox on a computer, or the free Jitsi Meet app on a phone.</li>
      <li>Wear headphones, so there is no echo.</li>
      <li>Keep your microphone off unless you are speaking.</li>
      <li>On a slow connection, turn your camera off.</li>
    </ul>
  </section>
  <?php if ($staff && $kind !== TEAM_ROOM): ?>
  <section class="panel">
    <h2>Who has joined</h2>
    <?php if (!$visitors): ?><p class="empty">Nobody has gone in yet. People show here once they join, to help with the register.</p><?php endif ?>
    <ul class="plain-list"><?php foreach ($visitors as $v): ?>
      <li><?= e($v['name']) ?><small><?= e(ROLES[$v['role']][0]) ?>, first joined <?= date('H:i', strtotime($v['first_at'])) ?></small></li>
    <?php endforeach ?></ul>
  </section>
  <?php endif ?>
</div>
<?php
    app_footer();
    exit;
}

$items = upcoming_rooms($u);
app_header('Online classes', 'classroom.php'); ?>
<div class="page-head">
  <div>
    <h1>Online classes</h1>
    <p>Live classes and one-to-one appointments, with video, screen sharing and chat. Classes open <?= ROOM_EARLY ?> minutes before they start.</p>
  </div>
  <?php if (is_learner($u)): ?><a class="btn" href="<?= url('student/book.php') ?>">Book time with Jane</a><?php endif ?>
</div>

<?php if ($staff): ?>
<section class="next-up">
  <div>
    <h2>Team room</h2>
    <p>A meeting room for Jane and the instructors, trainers and mentors, open at any time.</p>
  </div>
  <a class="btn" href="<?= url('classroom.php?room=team') ?>">Go to the team room</a>
</section>
<?php endif ?>

<section class="panel">
  <h2>Coming up</h2>
  <?php if (!$items): ?><p class="empty"><?= $staff
      ? 'No online classes in the next 14 days. A class gets a classroom when you schedule it with Where set to Online.'
      : 'No online classes in the next 14 days. They appear here once you have joined a training with online classes, or Jane confirms an appointment.' ?></p>
  <?php else: ?>
  <ul class="plain-list rooms"><?php foreach ($items as $i): $live = is_live($i); ?>
    <li>
      <div><strong><?= e($i['title']) ?></strong> <?php if ($live): ?><span class="tag tag-open">Live now</span><?php endif ?>
        <small><?= e($i['about']) ?>, <?= e(when($i['starts_at'])) ?>, <?= $i['minutes'] ?> minutes</small></div>
      <?= join_link($i['join'], $live ? 'Join now' : 'Open', $live ? 'btn btn-small' : 'btn-plain') ?>
    </li>
  <?php endforeach ?></ul>
  <?php endif ?>
</section>
<?php app_footer();

// To the Jitsi room or another meeting service.
function redirect_out(string $address): never
{
    header('Location: ' . $address);
    exit;
}
