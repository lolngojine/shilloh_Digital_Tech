<?php
// Self-paced learning, in the style of IBM SkillsBuild and Huawei Talent: a training's content is
// split into modules of lessons. Admins build it on admin/content.php. Students work through it
// at their own pace, and their progress is the share of lessons they have completed.
declare(strict_types=1);

const LESSON_DIR = ROOT . '/uploads/lessons';
const LESSON_MAX_MB = 40; // keep at or below upload_max_filesize and post_max_size in php.ini
const QUIZ_PASS = 80; // per cent needed to pass a quiz, as on IBM SkillsBuild
const LESSON_KINDS = [
    'reading' => 'Reading',
    'video' => 'Video',
    'file' => 'Document',
    'link' => 'External activity',
    'quiz' => 'Quiz',
];
// Extension => [type, shown in the browser]. Everything else is downloaded, never shown,
// so an uploaded web page cannot run on this site.
const LESSON_FILES = [
    'pdf' => ['application/pdf', true],
    'png' => ['image/png', true],
    'jpg' => ['image/jpeg', true],
    'jpeg' => ['image/jpeg', true],
    'mp4' => ['video/mp4', true],
    'webm' => ['video/webm', true],
    'mp3' => ['audio/mpeg', true],
    'doc' => ['application/msword', false],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', false],
    'ppt' => ['application/vnd.ms-powerpoint', false],
    'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', false],
    'xls' => ['application/vnd.ms-excel', false],
    'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', false],
    'csv' => ['text/csv', false],
    'txt' => ['text/plain', false],
    'zip' => ['application/zip', false],
];
const LESSON_FILE_PATTERN = '/^[0-9a-f]{24}\.([a-z0-9]{2,4})$/D';

// ---------- Who can see it ----------

// Students once their enrolment is approved; admins and the training's own team always.
function can_study(?array $u, int $trainingId): bool
{
    if (!$u) return false;
    if (is_learner($u)) return (bool)val("SELECT 1 FROM enrolments WHERE training_id = ? AND student_id = ? AND status = 'approved'", [$trainingId, $u['id']]);
    return in_class($u, $trainingId);
}

// ---------- Reading the content ----------

// The modules of a training in order, each with its lessons. With a student, each lesson also
// carries their completed_at, score and attempts.
function course_outline(int $trainingId, int $studentId = 0): array
{
    $modules = [];
    foreach (rows('SELECT * FROM course_modules WHERE training_id = ? ORDER BY position, id', [$trainingId]) as $m) {
        $modules[$m['id']] = $m + ['lessons' => []];
    }
    $lessons = rows('SELECT l.id, l.module_id, l.title, l.kind, l.minutes, l.file, l.url, p.completed_at, p.score, p.attempts
        FROM lessons l JOIN course_modules m ON m.id = l.module_id
        LEFT JOIN lesson_progress p ON p.lesson_id = l.id AND p.student_id = ?
        WHERE m.training_id = ? ORDER BY m.position, m.id, l.position, l.id', [$studentId, $trainingId]);
    foreach ($lessons as $l) $modules[$l['module_id']]['lessons'][] = $l;
    return array_values($modules);
}
function all_lessons(array $outline): array { return array_merge([], ...array_column($outline, 'lessons')); }
function percent(int $done, int $total): int { return $total ? (int)floor(100 * $done / $total) : 0; } // 100 only when all are done
function minutes_text(int $min): string
{
    if ($min < 60) return "$min min";
    return intdiv($min, 60) . ' h' . ($min % 60 ? ' ' . $min % 60 . ' min' : '');
}
// What the outline adds up to, for one student.
function outline_stats(array $outline): array
{
    $lessons = all_lessons($outline);
    $done = array_filter($lessons, fn($l) => $l['completed_at'] !== null);
    $minutes = array_sum(array_map(fn($l) => (int)$l['minutes'], $lessons));
    $left = array_sum(array_map(fn($l) => (int)$l['minutes'], array_filter($lessons, fn($l) => $l['completed_at'] === null)));
    $next = null; // the first lesson not yet done, else the first lesson
    foreach ($lessons as $l) if ($l['completed_at'] === null) { $next = $l; break; }
    return [
        'total' => count($lessons), 'done' => count($done), 'percent' => percent(count($done), count($lessons)),
        'minutes' => $minutes, 'left' => $left, 'next' => $next ?? ($lessons[0] ?? null),
        'finished_at' => $lessons && count($done) === count($lessons) ? max(array_column($done, 'completed_at')) : null,
    ];
}

// training id => [total, done, percent, last_at] for one student, for the trainings that have lessons.
function course_progress(int $studentId, array $trainingIds): array
{
    if (!$trainingIds) return [];
    $in = implode(',', array_map('intval', $trainingIds));
    $out = [];
    foreach (rows("SELECT m.training_id, COUNT(*) AS total, COUNT(p.completed_at) AS done, MAX(p.updated_at) AS last_at
        FROM course_modules m JOIN lessons l ON l.module_id = m.id
        LEFT JOIN lesson_progress p ON p.lesson_id = l.id AND p.student_id = ?
        WHERE m.training_id IN ($in) GROUP BY m.training_id", [$studentId]) as $r) {
        $out[$r['training_id']] = ['total' => (int)$r['total'], 'done' => (int)$r['done'], 'percent' => percent((int)$r['done'], (int)$r['total']), 'last_at' => $r['last_at']];
    }
    return $out;
}
// student id => [done, percent, last_at] in one training, and the number of lessons in it.
function class_progress(int $trainingId): array
{
    $total = (int)val('SELECT COUNT(*) FROM lessons l JOIN course_modules m ON m.id = l.module_id WHERE m.training_id = ?', [$trainingId]);
    $out = [];
    foreach (rows('SELECT p.student_id, COUNT(p.completed_at) AS done, MAX(p.updated_at) AS last_at
        FROM lesson_progress p JOIN lessons l ON l.id = p.lesson_id JOIN course_modules m ON m.id = l.module_id
        WHERE m.training_id = ? GROUP BY p.student_id', [$trainingId]) as $r) {
        $out[$r['student_id']] = ['done' => (int)$r['done'], 'percent' => percent((int)$r['done'], $total), 'last_at' => $r['last_at']];
    }
    return [$total, $out];
}

// ---------- Recording progress ----------

function mark_opened(int $lessonId, int $studentId): void
{
    q('INSERT INTO lesson_progress (lesson_id, student_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE updated_at = NOW()', [$lessonId, $studentId]);
}
function mark_complete(int $lessonId, int $studentId, bool $done): void
{
    q('INSERT INTO lesson_progress (lesson_id, student_id, completed_at) VALUES (?, ?, IF(?, NOW(), NULL))
       ON DUPLICATE KEY UPDATE completed_at = IF(?, COALESCE(completed_at, NOW()), NULL)', [$lessonId, $studentId, (int)$done, (int)$done]);
}
// Keeps the best score. A pass completes the lesson, and a later fail does not undo it.
function record_quiz(int $lessonId, int $studentId, int $score): void
{
    $passed = (int)($score >= QUIZ_PASS);
    q('INSERT INTO lesson_progress (lesson_id, student_id, score, attempts, completed_at) VALUES (?, ?, ?, 1, IF(?, NOW(), NULL))
       ON DUPLICATE KEY UPDATE score = GREATEST(COALESCE(score, 0), ?), attempts = attempts + 1,
         completed_at = COALESCE(completed_at, IF(?, NOW(), NULL))', [$lessonId, $studentId, $score, $passed, $score, $passed]);
}

// ---------- Building the content ----------

// Moves a module or lesson one place up ($step -1) or down (+1) among its neighbours.
// $table and $scope come from our own code, never from a form.
function move_item(string $table, string $scope, int $scopeId, int $id, int $step): void
{
    $ids = array_map('intval', array_column(rows("SELECT id FROM $table WHERE $scope = ? ORDER BY position, id", [$scopeId]), 'id'));
    $i = array_search($id, $ids, true);
    if ($i === false || !isset($ids[$i + $step])) return;
    [$ids[$i], $ids[$i + $step]] = [$ids[$i + $step], $ids[$i]];
    transaction(function () use ($table, $ids) {
        foreach ($ids as $pos => $x) q("UPDATE $table SET position = ? WHERE id = ?", [$pos, $x]);
    });
}
function next_position(string $table, string $scope, int $scopeId): int
{
    return (int)val("SELECT COALESCE(MAX(position) + 1, 0) FROM $table WHERE $scope = ?", [$scopeId]);
}

// Reads the uploaded "file". Returns [stored name, original name], an error message,
// or null when no file was chosen.
function take_lesson_file(): array|string|null
{
    $f = $_FILES['file'] ?? null;
    if (!$f || !is_string($f['tmp_name']) || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > LESSON_MAX_MB * 1_000_000) {
        return 'Use a file smaller than ' . LESSON_MAX_MB . ' MB. For a longer video, upload it to YouTube and paste the link instead.';
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return 'The file could not be uploaded. Please try again.';
    $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
    if (!isset(LESSON_FILES[$ext])) return 'Use one of these kinds of file: ' . implode(', ', array_keys(LESSON_FILES)) . '.';
    if (!is_dir(LESSON_DIR) && !mkdir(LESSON_DIR, 0775, true)) throw new RuntimeException('Cannot create ' . LESSON_DIR);
    $stored = bin2hex(random_bytes(12)) . ".$ext";
    if (!move_uploaded_file($f['tmp_name'], LESSON_DIR . "/$stored")) return 'The file could not be saved. Please try again.';
    $name = mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]+/u', '_', mb_scrub(basename((string)$f['name']), 'UTF-8')), -190);
    return [$stored, $name ?: "lesson.$ext"];
}
function delete_lesson_file(?string $file): void
{
    if ($file && preg_match(LESSON_FILE_PATTERN, $file)) @unlink(LESSON_DIR . "/$file");
}
// Call before deleting a module or a training: the database forgets the lessons, but not their files.
function delete_lesson_files(string $where, int $id): void
{
    foreach (rows("SELECT l.file FROM lessons l JOIN course_modules m ON m.id = l.module_id WHERE $where = ? AND l.file IS NOT NULL", [$id]) as $l) {
        delete_lesson_file($l['file']);
    }
}
function lesson_file_url(array $lesson): string { return url('lesson_file.php?id=' . $lesson['id']); }
function is_video_file(?string $file): bool { return $file && in_array(pathinfo($file, PATHINFO_EXTENSION), ['mp4', 'webm'], true); }

// ---------- Showing lessons ----------

// The address to show a YouTube, Vimeo or Google Drive video inside the page, or null.
function video_embed(?string $url): ?string
{
    $url = (string)$url;
    if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})~', $url, $m)) {
        return 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?rel=0';
    }
    if (preg_match('~^https?://(?:www\.)?vimeo\.com/(?:video/)?(\d+)~', $url, $m)) return 'https://player.vimeo.com/video/' . $m[1];
    if (preg_match('~^https://drive\.google\.com/file/d/([\w-]+)~', $url, $m)) return 'https://drive.google.com/file/d/' . $m[1] . '/preview';
    return null;
}

// Lesson text: a small, safe part of Markdown. Everything is escaped first, so no HTML gets through.
// # Heading, - list item, 1. numbered item, **bold**, `code`, ``` code block ```, [text](https://link)
function rich_text(string $text): string
{
    $html = '';
    $para = [];
    $list = null;
    $items = [];
    $code = null;
    $flush = function () use (&$html, &$para, &$list, &$items): void {
        if ($para) $html .= '<p>' . implode('<br>', array_map('inline_text', $para)) . '</p>';
        if ($list) $html .= "<$list>" . implode('', array_map(fn($i) => '<li>' . inline_text($i) . '</li>', $items)) . "</$list>";
        $para = $items = [];
        $list = null;
    };
    foreach (preg_split('/\R/u', $text) as $line) {
        if ($code !== null) {
            if (preg_match('/^\s*```/', $line)) {
                $html .= '<pre><code>' . e(implode("\n", $code)) . '</code></pre>';
                $code = null;
            } else $code[] = $line;
            continue;
        }
        if (preg_match('/^\s*```/', $line)) { $flush(); $code = []; continue; }
        if (trim($line) === '') { $flush(); continue; }
        if (preg_match('/^(#{1,3})\s+(.+)$/', $line, $m)) {
            $flush();
            $h = strlen($m[1]) + 1; // the lesson title is the page's h1
            $html .= "<h$h>" . inline_text($m[2]) . "</h$h>";
            continue;
        }
        $kind = preg_match('/^\s*[-*]\s+(.+)$/', $line, $m) ? 'ul' : (preg_match('/^\s*\d+[.)]\s+(.+)$/', $line, $m) ? 'ol' : null);
        if ($kind) {
            if ($para || $list !== $kind) $flush();
            $list = $kind;
            $items[] = $m[1];
            continue;
        }
        if ($list) $flush();
        $para[] = $line;
    }
    if ($code !== null) $html .= '<pre><code>' . e(implode("\n", $code)) . '</code></pre>';
    $flush();
    return $html;
}
function inline_text(string $s): string
{
    $s = e($s);
    $codes = []; // set aside, so nothing inside code changes
    $s = preg_replace_callback('/`([^`]+)`/', function ($m) use (&$codes) {
        $codes[] = '<code>' . $m[1] . '</code>';
        return "\x01" . (count($codes) - 1) . "\x01";
    }, $s);
    $s = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
    $s = preg_replace('~\[([^\]]+)\]\((https?://[^\s)]+)\)~', '<a class="link" href="$2" target="_blank" rel="noopener noreferrer">$1</a>', $s);
    return preg_replace_callback('/\x01(\d+)\x01/', fn($m) => $codes[(int)$m[1]], $s);
}

// ---------- Quizzes ----------
// Written as plain text: the question on one line, then one answer per line, the right one
// starting with * and the others with -. A blank line between questions.

// Returns the questions, each [question, options, answer], or an error message.
function parse_quiz(string $text): array|string
{
    $questions = [];
    $blocks = preg_split('/\R[ \t]*\R/u', trim($text));
    foreach ($blocks as $n => $block) {
        $label = 'Question ' . ($n + 1);
        $q = ['question' => '', 'options' => [], 'answer' => null];
        foreach (preg_split('/\R/u', trim($block)) as $line) {
            $line = trim($line);
            if (preg_match('/^([*-])\s*(.+)$/u', $line, $m)) {
                if ($m[1] === '*') {
                    if ($q['answer'] !== null) return "$label has more than one answer marked with *. Mark only the right one.";
                    $q['answer'] = count($q['options']);
                }
                $q['options'][] = $m[2];
            } elseif ($q['options']) {
                return "$label: start each answer with * (the right one) or - (a wrong one).";
            } else {
                $q['question'] = trim($q['question'] . ' ' . $line);
            }
        }
        if ($q['question'] === '') return "$label has no question. Write it on the line above its answers.";
        if (count($q['options']) < 2) return "$label needs at least two answers.";
        if ($q['answer'] === null) return "$label has no right answer. Start the right one with *.";
        $questions[] = $q;
    }
    return $questions ?: 'Write at least one question.';
}

// ---------- Pieces of pages ----------

// A ring that fills as the course is done, as on IBM SkillsBuild.
function progress_ring(int $percent, string $class = ''): string
{
    return '<div class="ring ' . $class . '" style="--p:' . $percent . '" role="img" aria-label="' . $percent . ' per cent complete"><span>' . $percent . '%</span></div>';
}
function progress_line(int $percent, string $text): string
{
    return '<label class="progress">' . e($text) . '<progress value="' . $percent . '" max="100">' . $percent . '%</progress></label>';
}
function lesson_mark(array $l): string
{
    return $l['completed_at'] !== null
        ? '<span class="lesson-mark done" title="Completed">&#10003;<span class="visually-hidden">Completed</span></span>'
        : '<span class="lesson-mark" aria-hidden="true"></span>';
}
function lesson_meta(array $l): string
{
    $bits = [LESSON_KINDS[$l['kind']]];
    if ($l['minutes']) $bits[] = minutes_text((int)$l['minutes']);
    if ($l['kind'] === 'quiz' && isset($l['score']) && $l['score'] !== null) $bits[] = 'best score ' . $l['score'] . '%';
    return implode(' · ', $bits);
}
// The side menu item to light up on the course pages, which everyone can open.
function course_menu(array $u): string
{
    return match (true) { is_learner($u) => 'student/index.php', is_admin($u) => 'admin/trainings.php', default => 'team/index.php' };
}
