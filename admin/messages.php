<?php
// Messages sent from the contact form.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require_admin();

if (is_post()) {
    $id = post_int('id') ?? 0;
    if (post('action') === 'delete') q('DELETE FROM messages WHERE id = ?', [$id]);
    else q('UPDATE messages SET is_read = 1 - is_read WHERE id = ?', [$id]);
    redirect('admin/messages.php');
}
$list = rows('SELECT * FROM messages ORDER BY is_read, id DESC LIMIT 200');
app_header('Messages', 'admin/messages.php'); ?>
<h1>Messages</h1>
<?php if (!$list): ?><div class="panel"><p class="empty">Messages from the website contact form appear here.</p></div><?php endif ?>
<?php foreach ($list as $m): $wa = whatsapp($m['phone']); ?>
  <article class="panel message<?= $m['is_read'] ? '' : ' unread' ?>">
    <h2><?= e($m['name']) ?> <small><?= e($m['type']) ?>, <?= e(when($m['created_at'])) ?></small></h2>
    <p class="keep-lines"><?= e($m['message']) ?></p>
    <div class="button-row">
      <a class="btn-plain" href="mailto:<?= e($m['email']) ?>">Email <?= e($m['email']) ?></a>
      <?php if ($wa): ?><a class="btn-plain" href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer">WhatsApp <?= e($m['phone']) ?></a><?php endif ?>
      <?php action_button($m['is_read'] ? 'Mark as unread' : 'Mark as read', 'toggle', ['id' => $m['id']]) ?>
      <?php action_button('Delete', 'delete', ['id' => $m['id']], 'Delete this message?', 'btn-plain danger') ?>
    </div>
  </article>
<?php endforeach;
app_footer();
