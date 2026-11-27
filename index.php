<?php
require __DIR__ . '/inc_core.php';
$services = q('SELECT id, name, description FROM services WHERE is_active = 1 ORDER BY name')->fetchAll();
$locs = q('SELECT DISTINCT locality, pincode FROM locations ORDER BY locality')->fetchAll();
$featured = q('SELECT t.* FROM (' . provider_select() . ' WHERE ' . PUBLIC_PROVIDER . ') t ORDER BY t.avg_rating IS NULL, t.avg_rating DESC, t.experience_years DESC LIMIT 6')->fetchAll();
$reviews = q("SELECT r.rating, r.comment, SPLIT_PART(c.name, ' ', 1) AS who, u.name AS provider_name, r.provider_id
              FROM reviews r JOIN users c ON c.id = r.customer_id JOIN provider_profiles pp ON pp.id = r.provider_id JOIN users u ON u.id = pp.user_id
              WHERE r.is_hidden = 0 ORDER BY r.created_at DESC LIMIT 3")->fetchAll();
page_header('Find trusted local home service professionals', 'home');
?>
<section class="hero">
  <h1>Hire a home service professional without guessing.</h1>
  <p class="lead">Compare verified local plumbers, electricians, carpenters and more. See indicative prices up front. Reviews come only from completed bookings.</p>
  <form class="searchbar" method="get" action="search.php">
    <label class="sr" for="hs">Service</label>
    <select id="hs" name="service">
      <option value="">Any service</option>
      <?php foreach ($services as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?>
    </select>
    <label class="sr" for="hw">City, locality or PIN code</label>
    <input id="hw" name="where" list="loclist" placeholder="City, locality or PIN code" maxlength="100">
    <datalist id="loclist"><?php foreach ($locs as $l): ?><option value="<?= e($l['locality']) ?>"></option><option value="<?= e($l['pincode']) ?>"></option><?php endforeach; ?></datalist>
    <button class="btn" type="submit">Search</button>
  </form>
</section>

<section>
  <h2>Popular services</h2>
  <div class="grid cats">
    <?php foreach ($services as $s): ?>
      <a class="card cat" href="search.php?service=<?= (int)$s['id'] ?>"><strong><?= e($s['name']) ?></strong><span class="muted"><?= e($s['description']) ?></span></a>
    <?php endforeach; ?>
    <?php if (!$services): ?><p class="muted">No service categories yet.</p><?php endif; ?>
  </div>
</section>

<section>
  <h2>Verified professionals</h2>
  <?php if ($featured): ?>
    <div class="grid cards"><?php foreach ($featured as $p) { provider_card($p); } ?></div>
  <?php else: ?>
    <p class="muted">No verified professionals are listed yet. Providers appear here only after an admin approves their ID document.</p>
  <?php endif; ?>
</section>

<section class="how">
  <h2>How it works</h2>
  <ol class="steps">
    <li><strong>Search</strong> by service and your locality or PIN code.</li>
    <li><strong>Compare</strong> verification status, experience, prices and reviews side by side.</li>
    <li><strong>Request a booking.</strong> It is confirmed only when the provider accepts it.</li>
    <li><strong>Review</strong> the work after it is marked completed.</li>
  </ol>
</section>

<section>
  <h2>Customer reviews</h2>
  <?php if ($reviews): ?>
    <div class="grid cards">
      <?php foreach ($reviews as $r): ?>
        <blockquote class="card"><span class="stars"><?= e(stars($r['rating'])) ?></span>
          <p><?= e($r['comment'] !== '' ? $r['comment'] : 'No written comment.') ?></p>
          <footer class="muted"><?= e($r['who']) ?> on <a href="provider.php?id=<?= (int)$r['provider_id'] ?>"><?= e($r['provider_name']) ?></a></footer></blockquote>
      <?php endforeach; ?>
    </div>
  <?php else: ?><p class="muted">No reviews yet. Reviews can only be written after a booking is completed.</p><?php endif; ?>
</section>

<section class="cta">
  <h2>Are you a service professional?</h2>
  <p>Create a free profile, upload your ID for verification, set your own price ranges and receive booking requests.</p>
  <a class="btn" href="register.php?role=provider">Become a provider</a>
</section>
<?php page_footer();
