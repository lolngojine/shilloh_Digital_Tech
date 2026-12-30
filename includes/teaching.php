<?php
// Assignments, marking, class notices and the to-do list of the people who teach.
declare(strict_types=1);
require_once __DIR__ . '/mail.php';

const LOW_ATTENDANCE = 75; // per cent: below this a student is flagged on the class list

// SQL for the trainings a person works in. Admins: all. Use with [$u['id']] as the parameter.
function my_trainings_sql(array $u): string
{
    if (is_admin($u)) return 'SELECT id FROM trainings WHERE ? > 0';
    return $u['role'] === 'class_rep'
        ? "SELECT training_id FROM enrolments WHERE status = 'approved' AND student_id = ?"
        : 'SELECT training_id FROM training_staff WHERE user_id = ?';
}

// ---------- To do ----------

// Things waiting for this person, most urgent first: each is [text, link, kind].
function to_do(array $u): array
{
    $mine = my_trainings_sql($u);
    $teach = is_admin($u) || in_array($u['role'], ['instructor', 'trainer'], true);
    $tasks = [];
    if ($u['role'] !== 'mentor') { // classes that have ended in the last 30 days with no register taken
        foreach (rows("SELECT s.id, s.title, s.starts_at, t.title AS training FROM class_sessions s JOIN trainings t ON t.id = s.training_id
              WHERE s.training_id IN ($mine) AND s.status = 'scheduled'
                AND s.starts_at + INTERVAL s.minutes MINUTE < NOW() AND s.starts_at > NOW() - INTERVAL 30 DAY
                AND NOT EXISTS (SELECT 1 FROM attendance a WHERE a.session_id = s.id)
              ORDER BY s.starts_at LIMIT 10", [$u['id']]) as $s) {
            $tasks[] = ["Take attendance for {$s['title']} ({$s['training']}, " . when($s['starts_at']) . ')', "team/session.php?id={$s['id']}", 'attendance'];
        }
    }
    if ($u['role'] === 'instructor' || is_admin($u)) {
        foreach (rows("SELECT t.id, t.title, COUNT(*) AS n FROM enrolments e JOIN trainings t ON t.id = e.training_id
              WHERE e.status = 'pending' AND t.id IN ($mine) GROUP BY t.id, t.title", [$u['id']]) as $t) {
            $tasks[] = [plural((int)$t['n'], 'student') . " waiting to join {$t['title']}", "team/training.php?id={$t['id']}", 'enrol'];
        }
    }
    if ($teach) {
        foreach (rows("SELECT a.id, a.title, COUNT(*) AS n FROM submissions s JOIN assignments a ON a.id = s.assignment_id
              WHERE s.marked_at IS NULL AND a.training_id IN ($mine) GROUP BY a.id, a.title ORDER BY MIN(s.submitted_at)", [$u['id']]) as $a) {
            $tasks[] = ['Mark ' . plural((int)$a['n'], 'submission') . " for {$a['title']}", "team/assignment.php?id={$a['id']}", 'mark'];
        }
        foreach (rows("SELECT t.id, t.title FROM trainings t WHERE t.id IN ($mine) AND t.status = 'open'
              AND (t.ends_on IS NULL OR t.ends_on >= CURDATE())
              AND NOT EXISTS (SELECT 1 FROM class_sessions s WHERE s.training_id = t.id AND s.status = 'scheduled' AND s.starts_at > NOW())", [$u['id']]) as $t) {
            $tasks[] = ["{$t['title']} has no classes coming up. Schedule the next ones", "team/session_form.php?training={$t['id']}", 'schedule'];
        }
    }
    return $tasks;
}

// ---------- Notices ----------

function notices(array $trainingIds, int $limit = 20): array
{
    if (!$trainingIds) return [];
    $in = implode(',', array_fill(0, count($trainingIds), '?'));
    return rows("SELECT n.*, t.title AS training, u.name AS author FROM announcements n JOIN trainings t ON t.id = n.training_id
                 LEFT JOIN users u ON u.id = n.author_id WHERE n.training_id IN ($in) ORDER BY n.created_at DESC LIMIT $limit", $trainingIds);
}
// Saves a notice and, if asked, emails it to everyone enrolled. Returns an error message, or null.
function post_notice(array $u, array $training, string $title, string $body, bool $email): ?string
{
    if ($title === '' || $body === '') return 'Write a title and a message for the notice.';
    q('INSERT INTO announcements (training_id, author_id, title, body) VALUES (?, ?, ?, ?)', [$training['id'], $u['id'], $title, $body]);
    audit("posted the notice \"$title\" to {$training['title']}");
    if (!$email) return null;
    set_time_limit(600);
    $sent = 0;
    foreach (rows("SELECT u.name, u.email FROM enrolments e JOIN users u ON u.id = e.student_id WHERE e.training_id = ? AND e.status = 'approved' AND u.status = 'active'", [$training['id']]) as $st) {
        $sent += (int)send_mail($st['email'], $st['name'], "{$training['title']}: $title",
            "Hello {$st['name']},\n\n$body\n\n{$u['name']}, {$training['title']}\n\nSee all notices: " . full_url('student/index.php') . "\n\nShilloh Digital Tech\n");
    }
    flash($sent ? 'The notice was also emailed to ' . plural($sent, 'student') . '.' : 'The notice is posted, but email is not working, so nobody was emailed.', $sent ? 'ok' : 'error');
    return null;
}
function notice_list(array $notices, bool $showTraining, ?array $deleter = null): void
{
    if (!$notices) {
        echo '<p class="empty">No notices yet.</p>';
        return;
    }
    echo '<ul class="notices">';
    foreach ($notices as $n) {
        echo '<li><h3>' . e($n['title']) . '</h3><p class="notice-meta">' . e(when($n['created_at'])) . ($n['author'] ? ', ' . e($n['author']) : '')
            . ($showTraining ? ' &middot; ' . e($n['training']) : '') . '</p><p class="keep-lines">' . e($n['body']) . '</p>';
        if ($deleter && ($n['author_id'] === $deleter['id'] || is_admin($deleter))) {
            action_button('Delete notice', 'delete_notice', ['notice_id' => $n['id']], 'Delete this notice?', 'btn-plain danger');
        }
        echo '</li>';
    }
    echo '</ul>';
}

// ---------- Assignments ----------

// Each assignment of a training with how many have handed it in, and how many are marked.
function assignments_of(int $trainingId): array
{
    return rows('SELECT a.*, COUNT(s.student_id) AS handed_in, COUNT(s.marked_at) AS marked
                 FROM assignments a LEFT JOIN submissions s ON s.assignment_id = a.id
                 WHERE a.training_id = ? GROUP BY a.id ORDER BY a.due_at', [$trainingId]);
}
function is_late(array $submission, array $assignment): bool { return $submission['submitted_at'] > $assignment['due_at']; }
function score_text(array $sub, array $a): string
{
    if ($sub['marked_at'] === null) return 'Waiting to be marked';
    return $a['max_score'] !== null && $sub['score'] !== null ? "{$sub['score']} / {$a['max_score']}" : 'Marked';
}
// The state of one student's work, as a tag.
function work_tag(?array $sub, array $a): string
{
    if (!$sub) return strtotime($a['due_at']) < time() ? '<span class="tag tag-cancelled">Missing</span>' : '<span class="tag tag-draft">Not handed in</span>';
    if ($sub['marked_at'] !== null) return '<span class="tag tag-approved">' . e(score_text($sub, $a)) . '</span>';
    return '<span class="tag tag-pending">' . (is_late($sub, $a) ? 'Handed in late' : 'Handed in') . '</span>';
}
