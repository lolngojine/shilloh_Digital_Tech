<?php
// The form that creates class sessions (one, or a repeating timetable), or edits one when ?id= is given.
// Admins use it for every session. Instructors and trainers ($staff) use it only for the trainings they teach.
declare(strict_types=1);

function session_form_page(array $u, bool $staff): void
{
    $id = query_id();
    $old = $id ? (row('SELECT * FROM class_sessions WHERE id = ?', [$id]) ?? not_found()) : null;
    if ($staff && $old && (!$old['training_id'] || !can_teach($u, (int)$old['training_id']))) not_found();
    $s = $old ?? ['training_id' => (int)query_str('training') ?: '', 'title' => '', 'code' => '', 'minutes' => 120, 'mode' => '', 'location' => '', 'meeting_url' => '', 'capacity' => '', 'notes' => ''];
    $date = $old ? substr($old['starts_at'], 0, 10) : '';
    $time = $old ? substr($old['starts_at'], 11, 5) : '';
    $days = [];
    $trainings = array_column(rows("SELECT id, title FROM trainings WHERE status <> 'closed' OR id = ? ORDER BY title", [$s['training_id'] ?: 0]), 'title', 'id');
    // Staff only see the trainings they teach. Single sessions anyone can book are for admins.
    if ($staff) $trainings = array_filter($trainings, fn($tid) => can_teach($u, (int)$tid), ARRAY_FILTER_USE_KEY);
    else $trainings = ['' => 'None: a single session anyone can book'] + $trainings;
    if ($staff && !$trainings) {
        flash('You can schedule classes once an admin adds you to a training.', 'error');
        redirect('team/index.php');
    }
    $back = $staff ? ($id ? "team/session.php?id=$id" : ($s['training_id'] ? "team/training.php?id={$s['training_id']}" : 'team/index.php'))
        : ($id ? "admin/session.php?id=$id" : 'admin/sessions.php');
    $errors = [];

    if (is_post()) {
        $s = ['training_id' => post('training_id'), 'title' => post('title', 160), 'code' => post('code', 36), 'minutes' => post('minutes'), 'mode' => post('mode'),
            'location' => post('location', 160), 'meeting_url' => post('meeting_url', 300), 'capacity' => $staff ? ($old['capacity'] ?? '') : post('capacity'), 'notes' => post('notes', 3000)];
        $date = post('date');
        $time = post('time');
        $days = posted_weekdays();
        $start = valid_date("$date $time", 'Y-m-d H:i');
        $until = valid_date(post('until'));
        if ($s['title'] === '') $errors['title'] = 'Enter a title.';
        if (!$start) $errors['date'] = 'Choose a date and a start time.';
        if ((post_int('minutes') ?? 0) < 10 || post_int('minutes') > 720) $errors['minutes'] = 'A session can be 10 to 720 minutes long.';
        if (!in_array($s['mode'], CLASS_MODES, true) || !isset($trainings[$s['training_id']])) $errors[] = 'Choose an option from each list.';
        if ($s['meeting_url'] !== '' && !valid_url($s['meeting_url'])) $errors['meeting_url'] = 'The meeting link must start with http:// or https://.';
        if ($s['capacity'] !== '' && !post_int('capacity')) $errors['capacity'] = 'Seats must be a whole number above 0, or empty for no limit.';

        $starts = $start ? [$start] : [];
        if (!$id && $start && ($days || post('until') !== '')) {
            if (!$days || !$until) $errors['days'] = 'To repeat, choose both the days and the last date.';
            else {
                $starts = [];
                for ($d = $start; $d < $until->modify('+1 day') && count($starts) <= 100; $d = $d->modify('+1 day')) {
                    if (in_array((int)$d->format('N'), $days, true)) $starts[] = $d;
                }
                if (!$starts) $errors['days'] = 'None of the chosen days fall between those dates.';
                if (count($starts) > 100) $errors['until'] = 'That is more than 100 sessions. Choose an earlier last date.';
            }
        }
        if ($old && $s['training_id'] !== (string)$old['training_id'] && val('SELECT 1 FROM session_bookings WHERE session_id = ?', [$id])) {
            $errors['training_id'] = 'Students have booked seats in this session, so it cannot be moved into a training.';
        }

        if (!$errors) {
            $clean = array_map(fn($v) => $v === '' ? null : $v, $s);
            if ($id) {
                q('UPDATE class_sessions SET ' . implode(' = ?, ', array_keys($clean)) . ' = ?, starts_at = ? WHERE id = ?',
                    [...array_values($clean), $start->format('Y-m-d H:i:s'), $id]);
                audit("updated the session {$s['title']}");
                flash('Session saved.');
                redirect(($staff ? 'team' : 'admin') . "/session.php?id=$id");
            }
            transaction(function () use ($starts, $clean) {
                foreach ($starts as $i => $at) {
                    $r = $clean;
                    if ($r['code'] !== null && count($starts) > 1) $r['code'] .= sprintf('-%02d', $i + 1);
                    q('INSERT INTO class_sessions (' . implode(', ', array_keys($r)) . ', starts_at) VALUES (' . str_repeat('?, ', count($r)) . '?)',
                        [...array_values($r), $at->format('Y-m-d H:i:s')]);
                }
            });
            $n = count($starts);
            audit('created ' . plural($n, 'session') . ": {$s['title']}");
            flash(plural($n, 'session') . ' created.');
            redirect($s['training_id'] ? ($staff ? 'team' : 'admin') . '/training.php?id=' . $s['training_id'] : 'admin/sessions.php');
        }
    }

    $title = $id ? 'Edit class session' : 'Create a class session';
    app_header($title, $staff ? 'team/index.php' : 'admin/sessions.php'); ?>
    <h1><?= $title ?></h1>
    <?php errors_box($errors) ?>
    <form method="post" class="form-card narrow">
      <?php
      echo csrf_field();
      choose('training_id', 'Part of a training', $trainings, $s['training_id']);
      field('title', 'Title', $s['title'], 'text', 'required maxlength="160" placeholder="Users and permissions lab"');
      echo '<div class="field-row">';
      field('date', 'Date', $date, 'date', 'required');
      field('time', 'Start time', $time, 'time', 'required');
      field('minutes', 'Minutes', $s['minutes'], 'number', 'required min="10" max="720"');
      echo '</div>';
      if (!$id) {
          echo '<details' . ($days || post('until') ? ' open' : '') . '><summary>Repeat every week</summary><p>Creates one session on each chosen day, from the date above to the last date.</p>';
          weekday_boxes($days);
          field('until', 'Last date', post('until'), 'date');
          echo '</details>';
      }
      choose('mode', 'Where', same(CLASS_MODES), $s['mode']);
      field('location', 'Room or place (optional)', $s['location'], 'text', 'maxlength="160"');
      field('meeting_url', 'Online meeting link (optional)', $s['meeting_url'], 'url', 'maxlength="300" placeholder="https://meet.google.com/..."', 'Leave empty to use the built-in online classroom. Only students in this class can see the link.');
      echo '<div class="field-row">';
      field('code', 'Session code (optional)', $s['code'], 'text', 'maxlength="36" placeholder="LSF-2027"');
      if (!$staff) field('capacity', 'Seats', $s['capacity'], 'number', 'min="1"', 'For single sessions. Empty means no limit.');
      echo '</div>';
      area('notes', 'Notes for students (optional)', $s['notes'], 3, 'maxlength="3000"');
      ?>
      <div class="button-row"><button class="btn">Save</button><a class="link" href="<?= url($back) ?>">Cancel</a></div>
    </form>
    <?php app_footer();
}
