<?php
require __DIR__ . '/inc_core.php';
$u = require_role(['provider']);
expire_bookings();
$pp = provider_of((int)$u['id']);
if (!$pp) { http_response_code(500); exit('Provider profile missing. Contact support.'); }
$pid = (int)$pp['id'];
$counts = [];
foreach (q('SELECT status, COUNT(*) AS n FROM bookings WHERE provider_id = ? GROUP BY status', [$pid])->fetchAll() as $r) { $counts[$r['status']] = (int)$r['n']; }
$agg = q('SELECT ROUND(AVG(rating),1) AS a, COUNT(*) AS n FROM reviews WHERE provider_id = ? AND is_hidden = 0', [$pid])->fetch();
$nSvc = (int)q('SELECT COUNT(*) FROM provider_services WHERE provider_id = ?', [$pid])->fetchColumn();
$nDoc = (int)q('SELECT COUNT(*) FROM provider_documents WHERE provider_id = ?', [$pid])->fetchColumn();
$nAv = (int)q('SELECT COUNT(*) FROM availability WHERE provider_id = ?', [$pid])->fetchColumn();
$status = $pp['verification_status'];
page_header('Provider dashboard', 'dash');
?>
<h1>Dashboard</h1>
<?php if ((int)$pp['is_suspended']): ?><div class="flash bad">Your profile is suspended by an administrator and is hidden from search. Contact support.</div><?php endif; ?>
<section class="card">
  <h2>Verification: <?= verify_badge($status, (int)$pp['is_demo']) ?></h2>
  <?php if ($status === 'verified'): ?><p>Your profile is public and can receive booking requests.</p>
  <?php elseif ($status === 'pending'): ?><p>Your documents are waiting for admin review. You are not listed publicly yet.</p>
  <?php elseif ($status === 'rejected'): ?><p>Your documents were rejected. Check the admin notes on your profile page and upload a clearer or valid ID proof.</p>
  <?php else: ?><p>You are <strong>not visible to customers</strong> until you upload an ID proof and an admin approves it.</p><?php endif; ?>
  <ul class="plain check">
    <li><?= $nSvc > 0 ? 'Done' : 'To do' ?>: add services and price ranges (<?= $nSvc ?>)</li>
    <li><?= $nDoc > 0 ? 'Done' : 'To do' ?>: upload verification documents (<?= $nDoc ?>)</li>
    <li><?= $nAv > 0 ? 'Done' : 'Optional' ?>: set working days and hours (<?= $nAv ?>)</li>
  </ul>
  <a class="btn" href="provider_profile.php">Edit profile, services and documents</a>
</section>
<div class="grid stats">
  <div class="card stat"><strong><?= (int)($counts['pending'] ?? 0) ?></strong><span>Pending requests</span></div>
  <div class="card stat"><strong><?= (int)($counts['accepted'] ?? 0) + (int)($counts['in_progress'] ?? 0) ?></strong><span>Active jobs</span></div>
  <div class="card stat"><strong><?= (int)($counts['completed'] ?? 0) ?></strong><span>Completed</span></div>
  <div class="card stat"><strong><?= (int)$agg['n'] > 0 ? e($agg['a']) : '-' ?></strong><span>Average rating (<?= (int)$agg['n'] ?>)</span></div>
</div>
<p><a class="btn" href="provider_bookings.php">View booking requests</a></p>
<?php page_footer();
