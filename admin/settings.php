<?php
// Settings: the activity log of changes made by admins, with search, filters, paging, export and clean-up.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
$u = require_admin();
$isOwner = $u['role'] === 'owner';

const PER_PAGE = 50;
const PERIODS = ['' => 'Any time', '1' => 'Today', '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days'];
const KEEP = ['30' => 'older than 30 days', '90' => 'older than 90 days', '180' => 'older than 6 months', '365' => 'older than a year', 'all' => 'all entries'];

// Clearing the log is for the owner only, and the clearing itself is logged.
if (is_post()) {
    if (post('action') !== 'clear' || !$isOwner) not_found();
    $keep = post('older');
    if (!isset(KEEP[$keep])) not_found();
    $n = $keep === 'all'
        ? q('DELETE FROM audit_log')->rowCount()
        : q('DELETE FROM audit_log WHERE created_at < NOW() - INTERVAL ? DAY', [(int)$keep])->rowCount();
    audit('cleared ' . plural($n, 'activity log entry') . ' (' . KEEP[$keep] . ')');
    flash($n ? plural($n, 'entry') . ' removed from the activity log.' : 'There was nothing to remove.');
    redirect('admin/settings.php');
}

// Filters come from the address, so a filtered view can be bookmarked or shared.
$search = query_str('q');
$person = query_str('who');
$period = isset(PERIODS[query_str('period')]) ? query_str('period') : '';
$where = ['1 = 1'];
$params = [];
if ($search !== '') {
    $where[] = 'action LIKE ?';
    $params[] = '%' . addcslashes($search, '%_\\') . '%';
}
if ($person !== '') {
    $where[] = 'user_name = ?';
    $params[] = $person;
}
if ($period === '1') $where[] = 'created_at >= CURDATE()';
elseif ($period !== '') $where[] = 'created_at >= NOW() - INTERVAL ' . (int)$period . ' DAY';
$sqlWhere = implode(' AND ', $where);
$filtered = $search !== '' || $person !== '' || $period !== '';

// Download what the filters show, as a spreadsheet file.
if (query_str('export') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="activity-log-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // so Excel reads the names correctly
    fputcsv($out, ['When', 'Who', 'What']);
    foreach (q("SELECT created_at, user_name, action FROM audit_log WHERE $sqlWhere ORDER BY id DESC", $params) as $r) {
        // A leading = + - @ would be read as a formula by spreadsheets.
        fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'$v" : $v, [$r['created_at'], $r['user_name'], $r['action']]));
    }
    exit;
}

$total = (int)val("SELECT COUNT(*) FROM audit_log WHERE $sqlWhere", $params);
$pages = max(1, (int)ceil($total / PER_PAGE));
$page = min($pages, max(1, (int)query_str('page')));
$log = rows("SELECT * FROM audit_log WHERE $sqlWhere ORDER BY id DESC LIMIT " . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE), $params);
$people = rows('SELECT user_name, COUNT(*) AS n FROM audit_log GROUP BY user_name ORDER BY user_name');
$summary = row('SELECT COUNT(*) AS total, SUM(created_at >= CURDATE()) AS today, SUM(created_at >= NOW() - INTERVAL 7 DAY) AS week, MIN(created_at) AS oldest FROM audit_log');

// Keeps the current filters when moving between pages or exporting.
function log_link(array $change): string
{
    $q = array_filter(['q' => query_str('q'), 'who' => query_str('who'), 'period' => query_str('period'), 'page' => query_str('page')] , 'strlen');
    $q = array_filter(array_merge($q, $change), fn($v) => $v !== null && $v !== '');
    return url('admin/settings.php' . ($q ? '?' . http_build_query($q) : ''));
}

app_header('Settings', 'admin/settings.php'); ?>
<div class="page-head">
  <div>
    <h1>Settings</h1>
    <p>Activity log: every change made by admins, newest first.</p>
  </div>
  <?php if ($total): ?><a class="btn btn-outline" href="<?= log_link(['export' => 'csv', 'page' => null]) ?>">Download<?= $filtered ? ' these' : '' ?> as CSV</a><?php endif ?>
</div>

<div class="stats">
  <a href="<?= log_link(['period' => null, 'page' => null]) ?>"><strong><?= (int)$summary['total'] ?></strong>Entries in total</a>
  <a href="<?= log_link(['period' => '1', 'page' => null]) ?>"><strong><?= (int)$summary['today'] ?></strong>Today</a>
  <a href="<?= log_link(['period' => '7', 'page' => null]) ?>"><strong><?= (int)$summary['week'] ?></strong>In the last 7 days</a>
  <a href="<?= log_link(['who' => null, 'page' => null]) ?>"><strong><?= count($people) ?></strong><?= count($people) === 1 ? 'Person' : 'People' ?> in the log</a>
</div>

<form class="add-row" role="search">
  <label>Search the log<input type="search" name="q" value="<?= e($search) ?>" placeholder="For example: deleted, a training or a student's name"></label>
  <label>Who
    <select name="who">
      <option value="">Everyone</option>
      <?php foreach ($people as $p): ?><option value="<?= e($p['user_name']) ?>"<?= $p['user_name'] === $person ? ' selected' : '' ?>><?= e($p['user_name']) ?> (<?= $p['n'] ?>)</option><?php endforeach ?>
    </select>
  </label>
  <label>When
    <select name="period">
      <?php foreach (PERIODS as $k => $label): ?><option value="<?= $k ?>"<?= (string)$k === $period ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?>
    </select>
  </label>
  <button class="btn btn-small">Show</button>
  <?php if ($filtered): ?><a class="btn-plain" href="<?= url('admin/settings.php') ?>">Clear filters</a><?php endif ?>
</form>

<section class="panel">
  <?php if (!$log): ?>
    <p class="empty"><?= $filtered ? 'No activity matches these filters.' : 'Changes made by admins are listed here.' ?></p>
  <?php else: ?>
    <p><?= $filtered ? 'Showing ' . plural($total, 'matching entry') : plural($total, 'entry') ?><?= $pages > 1 ? ", page $page of $pages" : '' ?>.</p>
    <div class="table-wrap"><table>
      <thead><tr><th>When</th><th>Who</th><th>What</th></tr></thead>
      <tbody><?php foreach ($log as $l): ?>
        <tr>
          <td><?= e(when($l['created_at'])) ?></td>
          <td><a class="link" href="<?= log_link(['who' => $l['user_name'], 'page' => null]) ?>"><?= e($l['user_name']) ?></a></td>
          <td><?= e($l['action']) ?></td>
        </tr>
      <?php endforeach ?></tbody>
    </table></div>
    <?php if ($pages > 1): ?>
      <nav class="button-row" aria-label="Pages">
        <?php if ($page > 1): ?><a class="btn-plain" href="<?= log_link(['page' => $page - 1]) ?>">Newer</a><?php endif ?>
        <span>Page <?= $page ?> of <?= $pages ?></span>
        <?php if ($page < $pages): ?><a class="btn-plain" href="<?= log_link(['page' => $page + 1]) ?>">Older</a><?php endif ?>
      </nav>
    <?php endif ?>
  <?php endif ?>
</section>

<section class="panel">
  <h2>Clean up the log</h2>
  <?php if ($summary['oldest']): ?><p>The oldest entry is from <?= e(day($summary['oldest'])) ?>.</p><?php endif ?>
  <?php if ($isOwner): ?>
    <form method="post" class="add-row" data-confirm="Remove these activity log entries? This cannot be undone.">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="clear">
      <label>Remove entries
        <select name="older"><?php foreach (KEEP as $k => $label): ?><option value="<?= $k ?>"<?= $k === '180' ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select>
      </label>
      <button class="btn btn-small btn-danger">Remove</button>
    </form>
    <p><small>Download a copy first if you may need it later. The clean-up itself is recorded in the log.</small></p>
  <?php else: ?>
    <p>Only the owner can remove entries from the activity log.</p>
  <?php endif ?>
</section>
<?php app_footer();
