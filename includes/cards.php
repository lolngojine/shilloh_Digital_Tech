<?php
// Lists of open trainings and sessions, used on the home and trainings pages.
declare(strict_types=1);

function open_trainings(int $limit = 50): array
{
    return rows("SELECT t.*, (SELECT COUNT(*) FROM enrolments e WHERE e.training_id = t.id) AS taken FROM trainings t
                 WHERE t.status = 'open' AND (t.ends_on IS NULL OR t.ends_on >= CURDATE())
                 ORDER BY t.starts_on IS NULL, t.starts_on LIMIT $limit");
}
function open_sessions(int $limit = 50): array
{
    return rows("SELECT s.*, (SELECT COUNT(*) FROM session_bookings b WHERE b.session_id = s.id) AS taken FROM class_sessions s
                 WHERE s.training_id IS NULL AND s.status = 'scheduled' AND s.starts_at > NOW() ORDER BY s.starts_at LIMIT $limit");
}
function seats_left(array $item): string
{
    if ($item['capacity'] === null) return '';
    $left = max(0, $item['capacity'] - $item['taken']);
    return $left ? plural($left, 'seat') . ' left' : 'Full';
}

// The icon lines on a card. Empty values are left out.
function course_facts(array $facts): void
{
    echo '<ul class="course-facts">';
    foreach (array_filter($facts) as $icon => $text) echo '<li>' . icon($icon) . '<span>' . e($text) . '</span></li>';
    echo '</ul>';
}

function training_list(array $trainings): void
{
    if (!$trainings) {
        echo '<p>No training is open right now. <a class="link" href="' . url() . '#contact">Ask about the next one</a>.</p>';
        return;
    }
    echo '<ul class="courses">';
    foreach ($trainings as $t): ?>
      <li>
        <p class="course-kind"><?= e($t['pathway']) ?></p>
        <h3><a href="<?= url('training.php?id=' . $t['id']) ?>"><?= e($t['title']) ?></a></h3>
        <p class="course-text"><?= e($t['summary']) ?></p>
        <?php course_facts(['calendar' => date_range($t), 'place' => $t['mode'], 'price' => fee($t['fee_kes']), 'student' => seats_left($t)]) ?>
        <div class="course-foot" aria-hidden="true">See details<?= icon('arrow') ?></div>
      </li>
    <?php endforeach;
    echo '</ul>';
}

function session_list(array $sessions): void
{
    if (!$sessions) {
        echo '<p>No single sessions are scheduled right now.</p>';
        return;
    }
    $u = current_user();
    $mine = $u ? array_column(rows('SELECT session_id FROM session_bookings WHERE student_id = ?', [$u['id']]), 'session_id') : [];
    echo '<ul class="courses">';
    foreach ($sessions as $s): ?>
      <li>
        <p class="course-kind">Single session</p>
        <h3><?= e($s['title']) ?></h3>
        <?php course_facts(['calendar' => when($s['starts_at']), 'clock' => $s['minutes'] . ' minutes', 'place' => $s['mode'], 'student' => seats_left($s)]) ?>
        <div class="course-foot">
        <?php if (in_array($s['id'], $mine, true)): ?><span>You have a seat</span>
        <?php elseif (seats_left($s) === 'Full'): ?><span>Full</span>
        <?php elseif (!$u): ?><a class="link" href="<?= url('login.php?next=trainings.php') ?>">Sign in to book</a>
        <?php elseif (is_learner($u)): ?>
          <form method="post" class="inline" action="<?= url('trainings.php') ?>">
            <?= csrf_field() ?><input type="hidden" name="session_id" value="<?= $s['id'] ?>">
            <button class="btn btn-small">Book a seat</button>
          </form>
        <?php elseif (is_admin($u)): ?><a class="link" href="<?= url('admin/session.php?id=' . $s['id']) ?>">Manage</a>
        <?php endif ?>
        </div>
      </li>
    <?php endforeach;
    echo '</ul>';
}
