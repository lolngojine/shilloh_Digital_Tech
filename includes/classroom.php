<?php
// The online classroom: a live video room for every online class, every confirmed appointment
// with Jane, and one for the team. Rooms run on Jitsi Meet, which is free and needs no account.
// Room names are long and secret, and this site shows them only to the people who belong in the room.
declare(strict_types=1);
require_once __DIR__ . '/teaching.php';

const ROOM_EARLY = 15; // minutes before the start that learners may go in
const ROOM_LATE = 30; // minutes after the end that the room stays open to them
const TEAM_ROOM = 'team';

// From config.php. meet.jit.si works with no set-up, in a new tab. Embedding it in the page needs
// your own Jitsi server, because meet.jit.si cuts embedded calls off after 5 minutes.
function classroom_config(): array
{
    global $config;
    return ($config['classroom'] ?? []) + ['domain' => 'meet.jit.si', 'embed' => false];
}

// Made once and kept in uploads/, which the web server never serves.
function room_secret(): string
{
    $file = ROOT . '/uploads/room-secret.txt';
    if (!is_file($file)) {
        if (!is_dir(dirname($file))) mkdir(dirname($file), 0775, true);
        $fh = @fopen($file, 'x'); // fails if another request made it first, and then that one is used
        if ($fh) {
            fwrite($fh, bin2hex(random_bytes(32)));
            fclose($fh);
        }
    }
    $secret = trim((string)file_get_contents($file));
    if (strlen($secret) < 32) throw new RuntimeException("$file is empty or too short. Delete it and a new one is made.");
    return $secret;
}
function room_name(string $key): string { return 'ShillohClass-' . substr(hash_hmac('sha256', $key, room_secret()), 0, 24); }

function is_online(string $mode): bool { return str_starts_with($mode, 'Online'); }

// Where a class's Join button goes: its own meeting link if it was given one, otherwise the classroom when it meets online.
function session_join(array $s): ?string
{
    if ($s['status'] !== 'scheduled') return null;
    if ($s['meeting_url']) return $s['meeting_url'];
    return is_online($s['mode']) ? url('classroom.php?session=' . $s['id']) : null;
}
function appointment_join(array $a): ?string
{
    if ($a['status'] !== 'confirmed') return null;
    return $a['meeting_url'] ?: url('classroom.php?appointment=' . $a['id']);
}
// Links to other sites open in a new tab; the classroom opens in this one.
function join_link(?string $href, string $label = 'Join', string $class = 'btn-plain'): string
{
    if (!$href) return '';
    $outside = !str_starts_with($href, url());
    return '<a class="' . $class . '" href="' . e($href) . '"' . ($outside ? ' target="_blank" rel="noopener noreferrer"' : '') . '>' . e($label) . '</a>';
}

// A room this person may use, or null. kind: session, appointment or team.
// Returns key, title, about, starts_at, minutes, outside (another meeting link), host (may lead it).
function find_room(array $u, string $kind, int $id): ?array
{
    $staff = !is_learner($u) && $u['role'] !== 'investor';
    if ($kind === TEAM_ROOM) {
        return $staff ? ['key' => TEAM_ROOM, 'title' => 'Team room', 'about' => 'For Jane and the instructors, trainers and mentors to meet',
            'starts_at' => null, 'minutes' => 0, 'outside' => null, 'host' => true] : null;
    }
    if ($kind === 'session') {
        $s = row("SELECT s.*, t.title AS training FROM class_sessions s LEFT JOIN trainings t ON t.id = s.training_id WHERE s.id = ? AND s.status = 'scheduled'", [$id]);
        if (!$s || !is_online($s['mode'])) return null;
        $ok = match (true) {
            is_admin($u) => true,
            $s['training_id'] === null => (bool)val('SELECT 1 FROM session_bookings WHERE session_id = ? AND student_id = ?', [$id, $u['id']]),
            is_learner($u) => (bool)val("SELECT 1 FROM enrolments WHERE training_id = ? AND student_id = ? AND status = 'approved'", [$s['training_id'], $u['id']]),
            default => in_class($u, $s['training_id']),
        };
        if (!$ok) return null;
        $leaders = $s['training_id'] ? array_column(rows("SELECT u.name FROM training_staff ts JOIN users u ON u.id = ts.user_id
            WHERE ts.training_id = ? AND u.role IN ('instructor','trainer') AND u.status = 'active' ORDER BY u.name", [$s['training_id']]), 'name') : [];
        return ['key' => "s$id", 'title' => $s['title'], 'about' => ($s['training'] ?? 'Single session') . ($leaders ? ', with ' . implode(' and ', $leaders) : ', with Jane'),
            'starts_at' => $s['starts_at'], 'minutes' => (int)$s['minutes'], 'outside' => $s['meeting_url'], 'host' => $staff, 'session' => $s];
    }
    if ($kind === 'appointment') {
        $a = row("SELECT a.*, u.name AS student FROM appointments a JOIN users u ON u.id = a.student_id WHERE a.id = ? AND a.status = 'confirmed'", [$id]);
        if (!$a || (!is_admin($u) && $a['student_id'] !== $u['id'])) return null;
        return ['key' => "a$id", 'title' => $a['topic'], 'about' => is_admin($u) ? "One to one with {$a['student']}" : 'One to one with Jane',
            'starts_at' => $a['starts_at'], 'minutes' => (int)$a['minutes'], 'outside' => $a['meeting_url'], 'host' => is_admin($u)];
    }
    return null;
}

// Learners may go in from a little before the start until a while after the end. The team may go in at any time.
// Returns null when the room is open, or the time it opens or closed.
function room_shut(array $room): ?array
{
    if ($room['host'] || !$room['starts_at']) return null;
    $opens = strtotime($room['starts_at']) - 60 * ROOM_EARLY;
    $closes = strtotime($room['starts_at']) + 60 * ($room['minutes'] + ROOM_LATE);
    if (time() < $opens) return ['opens', $opens];
    if (time() > $closes) return ['closed', $closes];
    return null;
}
function is_live(array $item): bool
{
    $start = strtotime($item['starts_at']);
    return time() >= $start - 60 * ROOM_EARLY && time() <= $start + 60 * ($item['minutes'] + ROOM_LATE);
}

function log_visit(array $u, array $room): void
{
    if ($room['key'] === TEAM_ROOM) return;
    q('INSERT INTO classroom_visits (room, user_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE last_at = NOW(), visits = visits + 1', [$room['key'], $u['id']]);
}
function room_visitors(string $key): array
{
    return rows('SELECT u.id, u.name, u.role, v.first_at, v.visits FROM classroom_visits v JOIN users u ON u.id = v.user_id WHERE v.room = ? ORDER BY v.first_at', [$key]);
}

// The Jitsi address, with the person's name filled in so they need not type it.
function jitsi_url(array $room, array $u): string
{
    $c = classroom_config();
    return 'https://' . $c['domain'] . '/' . room_name($room['key'])
        . '#userInfo.displayName=' . rawurlencode(json_encode($u['name']))
        . '&config.subject=' . rawurlencode(json_encode($room['title']));
}

// The online classes and appointments this person can join, from those on now to 14 days ahead.
function upcoming_rooms(array $u): array
{
    $soon = 'starts_at < NOW() + INTERVAL 14 DAY AND starts_at + INTERVAL (minutes + ' . ROOM_LATE . ') MINUTE > NOW()';
    if (is_learner($u)) {
        $where = "(s.training_id IN (SELECT training_id FROM enrolments WHERE student_id = ? AND status = 'approved')
                   OR s.id IN (SELECT session_id FROM session_bookings WHERE student_id = ?))";
        $params = [$u['id'], $u['id']];
    } elseif (is_admin($u)) {
        $where = '1 = 1';
        $params = [];
    } else {
        $where = 's.training_id IN (' . my_trainings_sql($u) . ')';
        $params = [$u['id']];
    }
    $items = [];
    foreach (rows("SELECT s.*, t.title AS training FROM class_sessions s LEFT JOIN trainings t ON t.id = s.training_id
        WHERE s.status = 'scheduled' AND s.mode LIKE 'Online%' AND $soon AND $where ORDER BY s.starts_at LIMIT 40", $params) as $s) {
        $items[] = ['starts_at' => $s['starts_at'], 'minutes' => (int)$s['minutes'], 'title' => $s['title'], 'about' => $s['training'] ?? 'Single session', 'join' => session_join($s)];
    }
    if (is_learner($u) || is_admin($u)) {
        foreach (rows("SELECT a.*, u.name AS student FROM appointments a JOIN users u ON u.id = a.student_id
            WHERE a.status = 'confirmed' AND $soon" . (is_admin($u) ? '' : ' AND a.student_id = ?') . ' ORDER BY a.starts_at LIMIT 40', is_admin($u) ? [] : [$u['id']]) as $a) {
            $items[] = ['starts_at' => $a['starts_at'], 'minutes' => (int)$a['minutes'], 'title' => $a['topic'],
                'about' => is_admin($u) ? "Appointment with {$a['student']}" : 'Appointment with Jane', 'join' => appointment_join($a)];
        }
    }
    usort($items, fn($a, $b) => strcmp($a['starts_at'], $b['starts_at']));
    return $items;
}

// On a class's own page: who went into its online classroom, to check the register against.
function online_joiners(array $s): void
{
    if (!is_online($s['mode']) || $s['meeting_url']) return;
    $students = array_filter(room_visitors("s{$s['id']}"), fn($v) => in_array($v['role'], ['student', 'class_rep'], true));
    echo '<h3>Joined online</h3>';
    if (!$students) {
        echo '<p class="empty">No students have gone into the online classroom for this class.</p>';
        return;
    }
    echo '<ul class="plain-list">';
    foreach ($students as $v) echo '<li>' . e($v['name']) . '<small>From ' . date('H:i', strtotime($v['first_at'])) . '</small></li>';
    echo '</ul>';
}
