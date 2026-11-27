<?php
require __DIR__ . '/inc_core.php';
$services = q('SELECT id, name FROM services WHERE is_active = 1 ORDER BY name')->fetchAll();
$locs = q('SELECT DISTINCT locality, pincode FROM locations ORDER BY locality')->fetchAll();

$svc = (int)qs('service');
$where = mb_substr(qs('where'), 0, 100);
$name = mb_substr(qs('name'), 0, 100);
$maxp = qs('maxprice');
$minr = qs('minrating');
$mine = qs('minexp');
$sort = qs('sort');

$conds = [PUBLIC_PROVIDER];
$par = [];
if ($svc > 0) { $conds[] = 'EXISTS (SELECT 1 FROM provider_services x WHERE x.provider_id = pp.id AND x.service_id = :svc)'; $par[':svc'] = $svc; }
if ($where !== '') {
    $like = '%' . addcslashes($where, '%_\\') . '%';
    $conds[] = '(l.locality ILIKE :w1 OR l.city ILIKE :w2 OR l.pincode ILIKE :w3)';
    $par[':w1'] = $like; $par[':w2'] = $like; $par[':w3'] = $like;
}
if ($name !== '') { $conds[] = 'u.name ILIKE :nm'; $par[':nm'] = '%' . addcslashes($name, '%_\\') . '%'; }

$outer = [];
if ($maxp !== '' && is_numeric($maxp) && (float)$maxp > 0) { $outer[] = 't.pmin IS NOT NULL AND t.pmin <= :maxp'; $par[':maxp'] = min((float)$maxp, 100000000.0); }
if ($minr !== '' && is_numeric($minr) && (float)$minr > 0) { $outer[] = 't.avg_rating IS NOT NULL AND t.avg_rating >= :minr'; $par[':minr'] = min((float)$minr, 5.0); }
if ($mine !== '' && ctype_digit($mine) && (int)$mine > 0) { $outer[] = 't.experience_years >= :mine'; $par[':mine'] = min((int)$mine, 100); }

$orders = [
    'rating' => 't.avg_rating IS NULL, t.avg_rating DESC, t.review_count DESC',
    'price'  => 't.pmin IS NULL, t.pmin ASC',
    'exp'    => 't.experience_years DESC',
];
if (!isset($orders[$sort])) { $sort = 'rating'; }

$sql = 'SELECT t.* FROM (' . provider_select($svc) . ' WHERE ' . implode(' AND ', $conds) . ') t'
     . ($outer ? ' WHERE ' . implode(' AND ', $outer) : '')
     . ' ORDER BY ' . $orders[$sort] . ' LIMIT 50';
$rows = q($sql, $par)->fetchAll();

page_header('Find services', 'search');
?>
<h1>Find a professional</h1>
<form class="filters card" method="get" action="search.php">
  <div><label for="service">Service</label>
    <select id="service" name="service"><option value="">Any</option>
      <?php foreach ($services as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $svc === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
    </select></div>
  <div><label for="where">City, locality or PIN</label>
    <input id="where" name="where" value="<?= e($where) ?>" list="loclist" maxlength="100">
    <datalist id="loclist"><?php foreach ($locs as $l): ?><option value="<?= e($l['locality']) ?>"></option><option value="<?= e($l['pincode']) ?>"></option><?php endforeach; ?></datalist></div>
  <div><label for="name">Name</label><input id="name" name="name" value="<?= e($name) ?>" maxlength="100"></div>
  <div><label for="maxprice">Max starting price (INR)</label><input id="maxprice" name="maxprice" type="number" min="0" step="50" value="<?= e($maxp) ?>"></div>
  <div><label for="minrating">Min rating</label>
    <select id="minrating" name="minrating"><option value="">Any</option>
      <?php foreach ([3, 4, 5] as $r): ?><option value="<?= $r ?>" <?= $minr === (string)$r ? 'selected' : '' ?>><?= $r ?>+ stars</option><?php endforeach; ?>
    </select></div>
  <div><label for="minexp">Min experience (years)</label><input id="minexp" name="minexp" type="number" min="0" max="60" value="<?= e($mine) ?>"></div>
  <div><label for="sort">Sort by</label>
    <select id="sort" name="sort">
      <option value="rating" <?= $sort === 'rating' ? 'selected' : '' ?>>Rating</option>
      <option value="price" <?= $sort === 'price' ? 'selected' : '' ?>>Lowest price</option>
      <option value="exp" <?= $sort === 'exp' ? 'selected' : '' ?>>Experience</option>
    </select></div>
  <div class="fbtn"><button class="btn" type="submit">Apply filters</button> <a class="btn ghost" href="search.php">Reset</a></div>
</form>

<p class="muted"><?= count($rows) ?> verified professional<?= count($rows) === 1 ? '' : 's' ?> found. Only providers with an admin-approved ID document are listed.</p>
<?php if ($rows): ?>
<form method="get" action="compare.php">
  <div class="grid cards"><?php foreach ($rows as $p) { provider_card($p, true); } ?></div>
  <p class="stickybar"><button class="btn" type="submit">Compare selected (choose 2 to 4)</button></p>
</form>
<?php else: ?>
  <div class="card empty"><strong>No match.</strong> Try removing a filter, searching by PIN code, or check back later. This platform lists only verified providers, so a new locality may have none yet.</div>
<?php endif;
page_footer();
