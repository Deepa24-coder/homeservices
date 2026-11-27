<?php
require __DIR__ . '/inc_core.php';
$ids = [];
foreach ((array)($_GET['ids'] ?? []) as $v) {
    if (is_scalar($v) && ctype_digit((string)$v) && (int)$v > 0) { $ids[(int)$v] = (int)$v; }
}
$ids = array_values($ids);
page_header('Compare providers', 'search');
if (count($ids) < 2 || count($ids) > 4) {
    echo '<h1>Compare providers</h1><div class="card empty">Select between 2 and 4 providers on the search page, then press Compare.</div><p><a class="btn" href="search.php">Back to search</a></p>';
    page_footer();
    exit;
}
$ph = implode(',', array_fill(0, count($ids), '?'));
$rows = q(provider_select() . " WHERE pp.id IN ($ph) AND " . PUBLIC_PROVIDER, $ids)->fetchAll();
if (count($rows) < 2) {
    echo '<h1>Compare providers</h1><div class="card empty">Some selected providers are no longer available. Please search again.</div><p><a class="btn" href="search.php">Back to search</a></p>';
    page_footer();
    exit;
}
$rowIds = array_map('intval', array_column($rows, 'id'));
$ph2 = implode(',', array_fill(0, count($rowIds), '?'));
$ps = q("SELECT ps.provider_id, s.name, ps.price_min, ps.price_max FROM provider_services ps JOIN services s ON s.id = ps.service_id WHERE s.is_active = 1 AND ps.provider_id IN ($ph2) ORDER BY s.name", $rowIds)->fetchAll();
$by = [];
foreach ($ps as $r) { $by[(int)$r['provider_id']][] = $r; }
?>
<h1>Compare providers</h1>
<div class="tablewrap"><table class="compare">
  <thead><tr><th></th><?php foreach ($rows as $p): ?><th><a href="provider.php?id=<?= (int)$p['id'] ?>"><?= e($p['name']) ?></a></th><?php endforeach; ?></tr></thead>
  <tbody>
    <tr><th>Verification</th><?php foreach ($rows as $p): ?><td><?= verify_badge($p['verification_status'], (int)$p['is_demo']) ?></td><?php endforeach; ?></tr>
    <tr><th>Locality</th><?php foreach ($rows as $p): ?><td><?= e($p['locality'] . ', ' . $p['city']) ?></td><?php endforeach; ?></tr>
    <tr><th>Experience</th><?php foreach ($rows as $p): ?><td><?= (int)$p['experience_years'] ?> years</td><?php endforeach; ?></tr>
    <tr><th>Rating</th><?php foreach ($rows as $p): ?><td><?= (int)$p['review_count'] > 0 ? e(stars($p['avg_rating'])) . ' ' . e($p['avg_rating']) : '<span class="muted">No reviews yet</span>' ?></td><?php endforeach; ?></tr>
    <tr><th>Reviews</th><?php foreach ($rows as $p): ?><td><?= (int)$p['review_count'] ?></td><?php endforeach; ?></tr>
    <tr><th>Overall price range</th><?php foreach ($rows as $p): ?><td><?= e(price_range($p['pmin'], $p['pmax'])) ?></td><?php endforeach; ?></tr>
    <tr><th>Services and prices</th><?php foreach ($rows as $p): ?><td>
      <?php foreach ($by[(int)$p['id']] ?? [] as $s): ?><div><?= e($s['name']) ?>: <?= e(price_range($s['price_min'], $s['price_max'])) ?></div><?php endforeach; ?>
      <?php if (empty($by[(int)$p['id']])): ?><span class="muted">None listed</span><?php endif; ?>
    </td><?php endforeach; ?></tr>
    <tr><th></th><?php foreach ($rows as $p): ?><td><a class="btn small" href="provider.php?id=<?= (int)$p['id'] ?>">View profile</a></td><?php endforeach; ?></tr>
  </tbody>
</table></div>
<p class="muted">Prices are indicative ranges set by providers. Confirm the final quote before work starts.</p>
<?php page_footer();
