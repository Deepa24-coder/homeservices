<?php
require __DIR__ . '/inc_core.php';
$u = require_role(['customer', 'provider', 'admin']);
if (is_post()) {
    csrf_check();
    q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$u['id']]);
    redirect('notifications.php');
}
$rows = q('SELECT message, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 50', [$u['id']])->fetchAll();
page_header('Alerts', 'notif');
?>
<h1>Alerts</h1>
<?php if ($rows): ?>
<form method="post"><?= csrf_field() ?><button class="btn small ghost" type="submit">Mark all as read</button></form>
<ul class="plain notes">
  <?php foreach ($rows as $n): ?>
    <li class="card <?= $n['is_read'] ? '' : 'unread' ?>"><?php if ($n['link'] !== ''): ?><a href="<?= e($n['link']) ?>"><?= e($n['message']) ?></a><?php else: echo e($n['message']); endif; ?>
      <span class="muted small"><?= e($n['created_at']) ?></span></li>
  <?php endforeach; ?>
</ul>
<?php else: ?><p class="muted">No alerts yet.</p><?php endif;
page_footer();
