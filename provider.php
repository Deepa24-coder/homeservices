<?php
require __DIR__ . '/inc_core.php';
$id = (int)($_GET['id'] ?? 0);
$p = q("SELECT pp.*, u.name, u.phone, u.is_active, l.locality, l.city, l.pincode
        FROM provider_profiles pp JOIN users u ON u.id = pp.user_id JOIN locations l ON l.id = pp.location_id WHERE pp.id = ?", [$id])->fetch();
$viewer = me();
$public = $p && $p['verification_status'] === 'verified' && !(int)$p['is_suspended'] && (int)$p['is_active'] === 1;
$privileged = $p && $viewer && ($viewer['role'] === 'admin' || (int)$viewer['id'] === (int)$p['user_id']);
if (!$p || (!$public && !$privileged)) {
    http_response_code(404);
    page_header('Not found');
    echo '<h1>Provider not found</h1><p>This profile does not exist or is not publicly available.</p><p><a class="btn" href="search.php">Back to search</a></p>';
    page_footer();
    exit;
}
$svcs = q('SELECT s.name, ps.price_min, ps.price_max, ps.price_note FROM provider_services ps JOIN services s ON s.id = ps.service_id WHERE ps.provider_id = ? AND s.is_active = 1 ORDER BY s.name', [$id])->fetchAll();
$avail = q('SELECT day_of_week, start_time, end_time FROM availability WHERE provider_id = ? ORDER BY day_of_week', [$id])->fetchAll();
$reviews = q("SELECT r.rating, r.comment, r.created_at, SPLIT_PART(c.name, ' ', 1) AS who FROM reviews r JOIN users c ON c.id = r.customer_id WHERE r.provider_id = ? AND r.is_hidden = 0 ORDER BY r.created_at DESC LIMIT 20", [$id])->fetchAll();
$agg = q('SELECT ROUND(AVG(rating),1) AS a, COUNT(*) AS n FROM reviews WHERE provider_id = ? AND is_hidden = 0', [$id])->fetch();
page_header($p['name']);
?>
<?php if (!$public): ?><div class="flash warn">This profile is not public (status: <?= e($p['verification_status']) ?><?= (int)$p['is_suspended'] ? ', suspended' : '' ?>). Only you and admins can see it.</div><?php endif; ?>
<section class="profilehead card">
  <div class="avatar big" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($p['name'], 0, 1, 'UTF-8'), 'UTF-8')) ?></div>
  <div>
    <h1><?= e($p['name']) ?></h1>
    <p><?= verify_badge($p['verification_status'], (int)$p['is_demo']) ?></p>
    <p><?= e($p['locality'] . ', ' . $p['city'] . ' - ' . $p['pincode']) ?> &middot; <?= (int)$p['experience_years'] ?> years experience</p>
    <p><?php if ((int)$agg['n'] > 0): ?><span class="stars"><?= e(stars($agg['a'])) ?></span> <?= e($agg['a']) ?> from <?= (int)$agg['n'] ?> verified booking<?= (int)$agg['n'] === 1 ? '' : 's' ?><?php else: ?><span class="muted">No reviews yet</span><?php endif; ?></p>
  </div>
</section>

<div class="two">
  <div>
    <h2>About</h2>
    <p><?= $p['bio'] ? nl2br(e($p['bio'])) : '<span class="muted">No description added.</span>' ?></p>

    <h2>Services and indicative prices</h2>
    <?php if ($svcs): ?>
    <div class="tablewrap"><table><thead><tr><th>Service</th><th>Indicative price</th><th>Pricing terms</th></tr></thead><tbody>
      <?php foreach ($svcs as $s): ?><tr><td><?= e($s['name']) ?></td><td><?= e(price_range($s['price_min'], $s['price_max'])) ?></td><td><?= e($s['price_note'] ?: 'Not specified. Ask before work starts.') ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><p class="muted">No services listed.</p><?php endif; ?>

    <h2>Availability</h2>
    <?php if ($avail): ?>
      <ul class="plain"><?php foreach ($avail as $a): ?><li><?= e(DAYS[(int)$a['day_of_week']] ?? '') ?>: <?= e(substr($a['start_time'], 0, 5)) ?> to <?= e(substr($a['end_time'], 0, 5)) ?></li><?php endforeach; ?></ul>
    <?php else: ?><p class="muted">Availability not set. Confirm timing when booking.</p><?php endif; ?>

    <h2>Reviews</h2>
    <?php foreach ($reviews as $r): ?>
      <div class="card review"><span class="stars"><?= e(stars($r['rating'])) ?></span> <strong><?= e($r['who']) ?></strong> <span class="muted"><?= e(substr($r['created_at'], 0, 10)) ?></span>
        <p><?= e($r['comment'] !== '' ? $r['comment'] : 'No written comment.') ?></p></div>
    <?php endforeach; ?>
    <?php if (!$reviews): ?><p class="muted">No reviews yet. Only customers with a completed booking can review.</p><?php endif; ?>
  </div>

  <aside class="card side" id="contact">
    <h2>Book or contact</h2>
    <?php if ($public && $viewer && $viewer['role'] === 'customer'): ?>
      <a class="btn block" href="book.php?provider=<?= (int)$p['id'] ?>">Request a booking</a>
      <p>Phone: <a href="tel:<?= e($p['phone']) ?>"><?= e($p['phone']) ?></a></p>
      <p class="muted small">A request is not a confirmed booking until the provider accepts it. Confirm the final price before work begins.</p>
    <?php elseif ($viewer && $viewer['role'] === 'admin'): ?>
      <p>Phone: <?= e($p['phone']) ?></p>
    <?php elseif (!$viewer): ?>
      <p>Log in as a customer to request a booking and see contact details. This protects providers from spam.</p>
      <a class="btn block" href="login.php">Log in</a> <a class="btn ghost block" href="register.php">Create account</a>
    <?php else: ?><p class="muted">Booking is available to customer accounts.</p><?php endif; ?>
  </aside>
</div>
<?php page_footer();
