<?php
require __DIR__ . '/inc_core.php';
$u = require_role(['customer']);
$pid = (int)($_GET['provider'] ?? 0);
$p = q("SELECT pp.id, pp.user_id, u.name, l.locality, l.city FROM provider_profiles pp JOIN users u ON u.id = pp.user_id JOIN locations l ON l.id = pp.location_id
        WHERE pp.id = ? AND " . PUBLIC_PROVIDER, [$pid])->fetch();
if (!$p) { http_response_code(404); exit('Provider not found or not available for booking.'); }
$svcs = q('SELECT s.id, s.name, ps.price_min, ps.price_max, ps.price_note FROM provider_services ps JOIN services s ON s.id = ps.service_id WHERE ps.provider_id = ? AND s.is_active = 1 ORDER BY s.name', [$pid])->fetchAll();
$err = [];
$f = ['service' => '', 'date' => '', 'address' => '', 'description' => ''];
$today = date('Y-m-d');
$max = date('Y-m-d', strtotime('+90 days'));
if (is_post()) {
    csrf_check();
    foreach ($f as $k => $_) { $f[$k] = post($k); }
    $sid = ctype_digit($f['service']) ? (int)$f['service'] : 0;
    $okSvc = false;
    foreach ($svcs as $s) { if ((int)$s['id'] === $sid) { $okSvc = true; } }
    if (!$okSvc) { $err[] = 'Choose one of the services this provider offers.'; }
    if (!valid_date($f['date']) || $f['date'] < $today || $f['date'] > $max) { $err[] = 'Choose a preferred date from today up to 90 days ahead.'; }
    if (len($f['address']) < 10 || len($f['address']) > 255) { $err[] = 'Enter a complete service address (10 to 255 characters).'; }
    if (len($f['description']) < 10 || len($f['description']) > 1000) { $err[] = 'Describe the problem in 10 to 1000 characters.'; }
    if (!$err) {
        $dup = q("SELECT id FROM bookings WHERE customer_id = ? AND provider_id = ? AND service_id = ? AND status IN ('pending','accepted','in_progress')", [$u['id'], $pid, $sid])->fetch();
        if ($dup) { $err[] = 'You already have an open request with this provider for this service (#' . $dup['id'] . ').'; }
    }
    if (!$err) {
        q('INSERT INTO bookings (customer_id, provider_id, service_id, preferred_date, address, description) VALUES (?, ?, ?, ?, ?, ?)',
          [$u['id'], $pid, $sid, $f['date'], $f['address'], $f['description']]);
        notify((int)$p['user_id'], 'New booking request from ' . $u['name'] . ' for ' . $f['date'] . '.', 'provider_bookings.php');
        flash('Request sent. It is not confirmed until the provider accepts it. It expires in ' . (int)BOOKING_EXPIRY_DAYS . ' days if there is no response.', 'ok');
        redirect('my_bookings.php');
    }
}
page_header('Request a booking', 'search');
?>
<div class="narrow card">
  <h1>Request a booking</h1>
  <p>With <strong><a href="provider.php?id=<?= (int)$p['id'] ?>"><?= e($p['name']) ?></a></strong>, <?= e($p['locality'] . ', ' . $p['city']) ?></p>
  <?php if (!$svcs): ?><div class="flash warn">This provider has not listed any services yet.</div><?php else: ?>
  <?php foreach ($err as $m): ?><div class="flash bad"><?= e($m) ?></div><?php endforeach; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label for="service">Service</label>
    <select id="service" name="service" required><option value="">Choose...</option>
      <?php foreach ($svcs as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $f['service'] === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['name'] . ' (' . price_range($s['price_min'], $s['price_max']) . ')') ?></option><?php endforeach; ?>
    </select>
    <label for="date">Preferred date</label><input id="date" name="date" type="date" required min="<?= e($today) ?>" max="<?= e($max) ?>" value="<?= e($f['date']) ?>">
    <label for="address">Service address</label><input id="address" name="address" required maxlength="255" value="<?= e($f['address']) ?>">
    <label for="description">What needs to be done?</label><textarea id="description" name="description" required minlength="10" maxlength="1000" rows="4"><?= e($f['description']) ?></textarea>
    <p class="muted small">Prices are indicative. Your address and phone are shared with the provider only after they accept.</p>
    <button class="btn block" type="submit">Send request</button>
  </form>
  <?php endif; ?>
</div>
<?php page_footer();
