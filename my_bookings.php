<?php
require __DIR__ . '/inc_core.php';
$u = require_role(['customer']);
expire_bookings();
if (is_post()) {
    csrf_check();
    $bid = (int)post('booking');
    if (post('action') === 'cancel') {
        $n = q("UPDATE bookings SET status = 'cancelled' WHERE id = ? AND customer_id = ? AND status IN ('pending','accepted')", [$bid, $u['id']])->rowCount();
        if ($n > 0) {
            $pu = q('SELECT pp.user_id FROM bookings b JOIN provider_profiles pp ON pp.id = b.provider_id WHERE b.id = ?', [$bid])->fetchColumn();
            if ($pu) { notify((int)$pu, 'Booking #' . $bid . ' was cancelled by the customer.', 'provider_bookings.php'); }
            flash('Booking cancelled.', 'ok');
        } else { flash('That booking cannot be cancelled.', 'bad'); }
    }
    redirect('my_bookings.php');
}
$rows = q("SELECT b.*, s.name AS service, u.name AS provider_name, pp.id AS pid,
           (SELECT COUNT(*) FROM reviews r WHERE r.booking_id = b.id) AS reviewed,
           (SELECT COUNT(*) FROM complaints c WHERE c.booking_id = b.id) AS complained
           FROM bookings b JOIN services s ON s.id = b.service_id JOIN provider_profiles pp ON pp.id = b.provider_id JOIN users u ON u.id = pp.user_id
           WHERE b.customer_id = ? ORDER BY b.id DESC", [$u['id']])->fetchAll();
page_header('My bookings', 'bookings');
?>
<h1>My bookings</h1>
<p class="muted">A request is only confirmed once its status is Accepted.</p>
<?php if (!$rows): ?><div class="card empty">No bookings yet. <a href="search.php">Find a professional</a>.</div><?php else: ?>
<div class="tablewrap"><table>
  <thead><tr><th>#</th><th>Provider</th><th>Service</th><th>Date</th><th>Status</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $b): ?>
    <tr>
      <td><?= (int)$b['id'] ?></td>
      <td><a href="provider.php?id=<?= (int)$b['pid'] ?>"><?= e($b['provider_name']) ?></a></td>
      <td><?= e($b['service']) ?></td>
      <td><?= e($b['preferred_date']) ?></td>
      <td><?= status_badge($b['status']) ?></td>
      <td class="acts">
        <?php if (in_array($b['status'], ['pending', 'accepted'], true)): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="booking" value="<?= (int)$b['id'] ?>"><button class="btn small ghost" data-confirm="Cancel this booking?" type="submit">Cancel</button></form>
        <?php endif; ?>
        <?php if ($b['status'] === 'completed' && !(int)$b['reviewed']): ?><a class="btn small" href="review.php?booking=<?= (int)$b['id'] ?>">Write review</a><?php endif; ?>
        <?php if ((int)$b['reviewed']): ?><span class="muted small">Reviewed</span><?php endif; ?>
        <?php if (in_array($b['status'], ['accepted', 'in_progress', 'completed'], true) && !(int)$b['complained']): ?><a class="btn small ghost" href="complaint.php?booking=<?= (int)$b['id'] ?>">Report issue</a><?php endif; ?>
        <?php if ((int)$b['complained']): ?><span class="muted small">Complaint filed</span><?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif;
page_footer();
