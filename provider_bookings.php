<?php
require __DIR__ . '/inc_core.php';
$u = require_role(['provider']);
expire_bookings();
$pp = provider_of((int)$u['id']);
if (!$pp) { http_response_code(500); exit('Provider profile missing.'); }
$pid = (int)$pp['id'];
if (is_post()) {
    csrf_check();
    $bid = (int)post('booking');
    $act = post('action');
    // action => [required current status, new status, message to customer]
    $map = [
        'accept'   => ['pending', 'accepted', 'accepted your request'],
        'reject'   => ['pending', 'rejected', 'declined your request'],
        'start'    => ['accepted', 'in_progress', 'started the work'],
        'complete' => ['in_progress', 'completed', 'marked the work as completed. You can now write a review'],
    ];
    if (isset($map[$act])) {
        if ($act === 'accept' && ($pp['verification_status'] !== 'verified' || (int)$pp['is_suspended'])) {
            flash('Only verified, non-suspended providers can accept bookings.', 'bad');
        } else {
            [$from, $to, $msg] = $map[$act];
            $n = q('UPDATE bookings SET status = ? WHERE id = ? AND provider_id = ? AND status = ?', [$to, $bid, $pid, $from])->rowCount();
            if ($n > 0) {
                $cid = (int)q('SELECT customer_id FROM bookings WHERE id = ?', [$bid])->fetchColumn();
                notify($cid, $u['name'] . ' ' . $msg . ' (booking #' . $bid . ').', 'my_bookings.php');
                flash('Booking #' . $bid . ' updated to ' . str_replace('_', ' ', $to) . '.', 'ok');
            } else {
                flash('That change is not allowed for the booking\'s current status.', 'bad');
            }
        }
    }
    redirect('provider_bookings.php');
}
$rows = q("SELECT b.*, s.name AS service, c.name AS customer_name, c.phone AS customer_phone
           FROM bookings b JOIN services s ON s.id = b.service_id JOIN users c ON c.id = b.customer_id
           WHERE b.provider_id = ? ORDER BY CASE b.status WHEN 'pending' THEN 1 WHEN 'accepted' THEN 2 WHEN 'in_progress' THEN 3 WHEN 'completed' THEN 4 WHEN 'rejected' THEN 5 WHEN 'cancelled' THEN 6 ELSE 7 END, b.id DESC", [$pid])->fetchAll();
page_header('Booking requests', 'requests');
?>
<h1>Booking requests</h1>
<p class="muted">Customer address and phone are revealed after you accept. Pending requests expire after <?= (int)BOOKING_EXPIRY_DAYS ?> days.</p>
<?php if (!$rows): ?><div class="card empty">No requests yet.</div><?php endif; ?>
<?php foreach ($rows as $b): $shown = in_array($b['status'], ['accepted', 'in_progress', 'completed'], true); ?>
<article class="card booking">
  <div class="bhead"><strong>#<?= (int)$b['id'] ?> - <?= e($b['service']) ?></strong> <?= status_badge($b['status']) ?></div>
  <p>Customer: <?= e($b['customer_name']) ?> &middot; Preferred date: <?= e($b['preferred_date']) ?></p>
  <p><?= nl2br(e($b['description'])) ?></p>
  <?php if ($shown): ?><p><strong>Address:</strong> <?= e($b['address']) ?><br><strong>Phone:</strong> <a href="tel:<?= e($b['customer_phone']) ?>"><?= e($b['customer_phone']) ?></a></p>
  <?php else: ?><p class="muted small">Address and phone are hidden until you accept.</p><?php endif; ?>
  <div class="actions">
  <?php
  $buttons = ['pending' => [['accept', 'Accept', ''], ['reject', 'Reject', 'ghost']], 'accepted' => [['start', 'Start work', '']], 'in_progress' => [['complete', 'Mark completed', '']]];
  foreach ($buttons[$b['status']] ?? [] as $btn): ?>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="booking" value="<?= (int)$b['id'] ?>"><input type="hidden" name="action" value="<?= e($btn[0]) ?>">
      <button class="btn small <?= e($btn[2]) ?>" type="submit"><?= e($btn[1]) ?></button></form>
  <?php endforeach; ?>
  </div>
</article>
<?php endforeach;
page_footer();
