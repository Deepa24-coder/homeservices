<?php
require __DIR__ . '/inc_core.php';
$admin = require_role(['admin']);
expire_bookings();
$tabs = ['dashboard' => 'Dashboard', 'providers' => 'Providers and verification', 'users' => 'Users', 'services' => 'Services',
         'locations' => 'Locations', 'bookings' => 'Bookings', 'reviews' => 'Reviews', 'complaints' => 'Complaints'];
$tab = qs('tab');
if (!isset($tabs[$tab])) { $tab = 'dashboard'; }

if (is_post()) {
    csrf_check();
    $back = post('tab');
    if (!isset($tabs[$back])) { $back = 'dashboard'; }
    $act = post('action');
    try {
        switch ($act) {
            case 'doc_review':
                $did = (int)post('doc');
                $dec = post('decision');
                $note = mb_substr(post('note'), 0, 255);
                if (!in_array($dec, ['approved', 'rejected'], true)) { flash('Invalid decision.', 'bad'); break; }
                if ($dec === 'rejected' && $note === '') { flash('Add a short reason when rejecting a document.', 'bad'); break; }
                $d = q('SELECT d.id, d.provider_id, d.doc_type, pp.user_id FROM provider_documents d JOIN provider_profiles pp ON pp.id = d.provider_id WHERE d.id = ?', [$did])->fetch();
                if (!$d) { flash('Document not found.', 'bad'); break; }
                q('UPDATE provider_documents SET status = ?, admin_note = ? WHERE id = ?', [$dec, $note === '' ? null : $note, $did]);
                $st = recompute_verification((int)$d['provider_id']);
                notify((int)$d['user_id'], 'Your ' . str_replace('_', ' ', $d['doc_type']) . ' was ' . $dec . '. Verification status: ' . $st . '.', 'provider_profile.php');
                flash('Document ' . $dec . '. Provider status is now ' . $st . '.', 'ok');
                break;
            case 'suspend':
                $pid = (int)post('provider');
                $val = post('value') === '1' ? 1 : 0;
                q('UPDATE provider_profiles SET is_suspended = ? WHERE id = ?', [$val, $pid]);
                $uid = q('SELECT user_id FROM provider_profiles WHERE id = ?', [$pid])->fetchColumn();
                if ($uid) { notify((int)$uid, $val ? 'Your profile was suspended by an administrator.' : 'Your profile suspension was lifted.', 'provider_dashboard.php'); }
                flash($val ? 'Provider suspended.' : 'Suspension lifted.', 'ok');
                break;
            case 'user_toggle':
                $n = q("UPDATE users SET is_active = 1 - is_active WHERE id = ? AND role <> 'admin'", [(int)post('user')])->rowCount();
                flash($n ? 'User updated.' : 'Admin accounts cannot be disabled here.', $n ? 'ok' : 'bad');
                break;
            case 'service_add':
                $name = post('name'); $desc = post('description');
                if (len($name) < 2 || len($name) > 80 || len($desc) > 255) { flash('Name must be 2 to 80 characters and description under 255.', 'bad'); break; }
                q('INSERT INTO services (name, description) VALUES (?, ?)', [$name, $desc]);
                flash('Service added.', 'ok');
                break;
            case 'service_toggle':
                q('UPDATE services SET is_active = 1 - is_active WHERE id = ?', [(int)post('service')]);
                flash('Service updated.', 'ok');
                break;
            case 'service_edit':
                $name = post('name'); $desc = post('description');
                if (len($name) < 2 || len($name) > 80 || len($desc) > 255) { flash('Name must be 2 to 80 characters and description under 255.', 'bad'); break; }
                q('UPDATE services SET name = ?, description = ? WHERE id = ?', [$name, $desc, (int)post('service')]);
                flash('Service saved.', 'ok');
                break;
            case 'service_delete':
                $sid = (int)post('service');
                if ((int)q('SELECT COUNT(*) FROM bookings WHERE service_id = ?', [$sid])->fetchColumn() > 0) { flash('This service has bookings. Deactivate it instead of deleting.', 'bad'); break; }
                q('DELETE FROM services WHERE id = ?', [$sid]);
                flash('Service deleted.', 'ok');
                break;
            case 'location_add':
                $city = post('city'); $loc = post('locality'); $pin = post('pincode');
                if (len($city) < 2 || len($city) > 80 || len($loc) < 2 || len($loc) > 100 || !preg_match('/^[0-9A-Za-z -]{3,10}$/', $pin)) { flash('Enter a city, a locality and a 3 to 10 character PIN code.', 'bad'); break; }
                q('INSERT INTO locations (city, locality, pincode) VALUES (?, ?, ?)', [$city, $loc, $pin]);
                flash('Location added.', 'ok');
                break;
            case 'location_delete':
                $lid = (int)post('location');
                if ((int)q('SELECT COUNT(*) FROM provider_profiles WHERE location_id = ?', [$lid])->fetchColumn() > 0) { flash('Providers use this location. It cannot be deleted.', 'bad'); break; }
                q('DELETE FROM locations WHERE id = ?', [$lid]);
                flash('Location deleted.', 'ok');
                break;
            case 'review_toggle':
                q('UPDATE reviews SET is_hidden = 1 - is_hidden WHERE id = ?', [(int)post('review')]);
                flash('Review visibility changed.', 'ok');
                break;
            case 'complaint_update':
                $status = post('status'); $note = mb_substr(post('note'), 0, 500);
                if (!in_array($status, ['open', 'investigating', 'resolved', 'dismissed'], true)) { flash('Invalid status.', 'bad'); break; }
                $cid = (int)post('complaint');
                q('UPDATE complaints SET status = ?, admin_note = ? WHERE id = ?', [$status, $note === '' ? null : $note, $cid]);
                $cu = q('SELECT customer_id FROM complaints WHERE id = ?', [$cid])->fetchColumn();
                if ($cu) { notify((int)$cu, 'Your complaint #' . $cid . ' is now: ' . $status . '.', 'my_bookings.php'); }
                flash('Complaint updated.', 'ok');
                break;
            default:
                flash('Unknown action.', 'bad');
        }
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        flash('Database error. The change was not saved (duplicate name?).', 'bad');
    }
    redirect('admin.php?tab=' . urlencode($back));
}

function hid(string $tab, string $action, string $k = '', $v = ''): string {
    return csrf_field() . '<input type="hidden" name="tab" value="' . e($tab) . '"><input type="hidden" name="action" value="' . e($action) . '">'
         . ($k !== '' ? '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">' : '');
}

page_header('Admin panel', 'admin');
?>
<h1>Admin panel</h1>
<nav class="tabs" aria-label="Admin sections"><?php foreach ($tabs as $k => $label): ?><a href="admin.php?tab=<?= e($k) ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= e($label) ?></a><?php endforeach; ?></nav>

<?php if ($tab === 'dashboard'):
    $c = function (string $sql) { return (int)q($sql)->fetchColumn(); }; ?>
<div class="grid stats">
  <div class="card stat"><strong><?= $c("SELECT COUNT(*) FROM users WHERE role = 'customer'") ?></strong><span>Customers</span></div>
  <div class="card stat"><strong><?= $c("SELECT COUNT(*) FROM provider_profiles") ?></strong><span>Providers</span></div>
  <div class="card stat"><strong><?= $c("SELECT COUNT(*) FROM provider_profiles WHERE verification_status = 'verified'") ?></strong><span>Verified providers</span></div>
  <div class="card stat"><strong><?= $c("SELECT COUNT(DISTINCT provider_id) FROM provider_documents WHERE status = 'pending'") ?></strong><span>Awaiting verification</span></div>
  <div class="card stat"><strong><?= $c("SELECT COUNT(*) FROM bookings") ?></strong><span>Total bookings</span></div>
  <div class="card stat"><strong><?= $c("SELECT COUNT(*) FROM bookings WHERE status = 'pending'") ?></strong><span>Pending bookings</span></div>
  <div class="card stat"><strong><?= $c("SELECT COUNT(*) FROM complaints WHERE status IN ('open','investigating')") ?></strong><span>Open complaints</span></div>
  <div class="card stat"><strong><?= $c("SELECT COUNT(*) FROM reviews") ?></strong><span>Reviews</span></div>
</div>

<?php elseif ($tab === 'providers'):
    $rows = q("SELECT pp.id, pp.verification_status, pp.is_suspended, pp.is_demo, u.name, u.email, u.phone, l.locality, l.city
               FROM provider_profiles pp JOIN users u ON u.id = pp.user_id JOIN locations l ON l.id = pp.location_id
               ORDER BY CASE pp.verification_status WHEN 'pending' THEN 1 WHEN 'unverified' THEN 2 WHEN 'rejected' THEN 3 ELSE 4 END, pp.id DESC LIMIT 200")->fetchAll(); ?>
<?php foreach ($rows as $p):
    $docs = q('SELECT id, doc_type, file_name, status, admin_note, uploaded_at FROM provider_documents WHERE provider_id = ? ORDER BY id DESC', [$p['id']])->fetchAll(); ?>
<article class="card">
  <div class="bhead"><strong><?= e($p['name']) ?></strong> <?= verify_badge($p['verification_status'], (int)$p['is_demo']) ?> <?= $p['is_suspended'] ? '<span class="badge bad">Suspended</span>' : '' ?></div>
  <p class="muted small"><?= e($p['email'] . ' | ' . $p['phone'] . ' | ' . $p['locality'] . ', ' . $p['city']) ?> | <a href="provider.php?id=<?= (int)$p['id'] ?>">Profile</a></p>
  <?php foreach ($docs as $d): ?>
    <form method="post" class="docrow"><?= hid('providers', 'doc_review', 'doc', (string)$d['id']) ?>
      <span><a href="doc.php?id=<?= (int)$d['id'] ?>"><?= e(str_replace('_', ' ', $d['doc_type'])) ?>: <?= e($d['file_name']) ?></a> <?= status_badge($d['status']) ?></span>
      <input name="note" maxlength="255" placeholder="Note (required to reject)" value="<?= e($d['admin_note'] ?? '') ?>" aria-label="Admin note">
      <button class="btn small" name="decision" value="approved" type="submit">Approve</button>
      <button class="btn small ghost" name="decision" value="rejected" type="submit">Reject</button>
    </form>
  <?php endforeach; ?>
  <?php if (!$docs): ?><p class="muted small">No documents uploaded.</p><?php endif; ?>
  <form method="post" class="inline"><?= hid('providers', 'suspend', 'provider', (string)$p['id']) ?><input type="hidden" name="value" value="<?= $p['is_suspended'] ? '0' : '1' ?>">
    <button class="btn small ghost" type="submit" data-confirm="<?= $p['is_suspended'] ? 'Lift suspension?' : 'Suspend this provider?' ?>"><?= $p['is_suspended'] ? 'Lift suspension' : 'Suspend' ?></button></form>
</article>
<?php endforeach; if (!$rows): ?><p class="muted">No providers yet.</p><?php endif; ?>

<?php elseif ($tab === 'users'):
    $rows = q('SELECT id, role, name, email, phone, is_active, created_at FROM users ORDER BY id DESC LIMIT 200')->fetchAll(); ?>
<div class="tablewrap"><table><thead><tr><th>ID</th><th>Role</th><th>Name</th><th>Email</th><th>Phone</th><th>Joined</th><th>Active</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= (int)$r['id'] ?></td><td><?= e($r['role']) ?></td><td><?= e($r['name']) ?></td><td><?= e($r['email']) ?></td><td><?= e($r['phone']) ?></td><td><?= e(substr($r['created_at'], 0, 10)) ?></td>
  <td><?php if ($r['role'] !== 'admin'): ?><form method="post" class="inline"><?= hid('users', 'user_toggle', 'user', (string)$r['id']) ?><button class="btn small ghost" type="submit"><?= $r['is_active'] ? 'Disable' : 'Enable' ?></button></form><?php else: ?>-<?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div>

<?php elseif ($tab === 'services'):
    $rows = q('SELECT id, name, description, is_active FROM services ORDER BY name')->fetchAll(); ?>
<div class="card"><h2>Add service</h2>
<form method="post" class="inlineform"><?= hid('services', 'service_add') ?><input name="name" placeholder="Name" required maxlength="80"><input name="description" placeholder="Short description" maxlength="255"><button class="btn" type="submit">Add</button></form></div>
<?php foreach ($rows as $r): ?>
<div class="card"><form method="post" class="inlineform"><?= hid('services', 'service_edit', 'service', (string)$r['id']) ?>
  <input name="name" required maxlength="80" value="<?= e($r['name']) ?>" aria-label="Name"><input name="description" maxlength="255" value="<?= e($r['description']) ?>" aria-label="Description">
  <button class="btn small" type="submit">Save</button></form>
  <form method="post" class="inline"><?= hid('services', 'service_toggle', 'service', (string)$r['id']) ?><button class="btn small ghost" type="submit"><?= $r['is_active'] ? 'Deactivate' : 'Activate' ?></button></form>
  <form method="post" class="inline"><?= hid('services', 'service_delete', 'service', (string)$r['id']) ?><button class="btn small ghost" data-confirm="Delete this service permanently?" type="submit">Delete</button></form>
  <?= $r['is_active'] ? '' : '<span class="badge muted">Inactive</span>' ?></div>
<?php endforeach; ?>

<?php elseif ($tab === 'locations'):
    $rows = q('SELECT l.id, l.city, l.locality, l.pincode, (SELECT COUNT(*) FROM provider_profiles p WHERE p.location_id = l.id) AS n FROM locations l ORDER BY l.city, l.locality')->fetchAll(); ?>
<div class="card"><h2>Add location</h2>
<form method="post" class="inlineform"><?= hid('locations', 'location_add') ?><input name="city" placeholder="City" required maxlength="80"><input name="locality" placeholder="Locality" required maxlength="100"><input name="pincode" placeholder="PIN code" required maxlength="10"><button class="btn" type="submit">Add</button></form></div>
<div class="tablewrap"><table><thead><tr><th>City</th><th>Locality</th><th>PIN</th><th>Providers</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['city']) ?></td><td><?= e($r['locality']) ?></td><td><?= e($r['pincode']) ?></td><td><?= (int)$r['n'] ?></td>
  <td><form method="post" class="inline"><?= hid('locations', 'location_delete', 'location', (string)$r['id']) ?><button class="btn small ghost" data-confirm="Delete this location?" type="submit">Delete</button></form></td></tr><?php endforeach; ?>
</tbody></table></div>

<?php elseif ($tab === 'bookings'):
    $rows = q("SELECT b.id, b.preferred_date, b.status, b.created_at, s.name AS service, c.name AS customer, u.name AS provider
               FROM bookings b JOIN services s ON s.id = b.service_id JOIN users c ON c.id = b.customer_id JOIN provider_profiles pp ON pp.id = b.provider_id JOIN users u ON u.id = pp.user_id
               ORDER BY b.id DESC LIMIT 200")->fetchAll(); ?>
<div class="tablewrap"><table><thead><tr><th>#</th><th>Customer</th><th>Provider</th><th>Service</th><th>Preferred date</th><th>Status</th><th>Created</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= (int)$r['id'] ?></td><td><?= e($r['customer']) ?></td><td><?= e($r['provider']) ?></td><td><?= e($r['service']) ?></td><td><?= e($r['preferred_date']) ?></td><td><?= status_badge($r['status']) ?></td><td><?= e(substr($r['created_at'], 0, 16)) ?></td></tr><?php endforeach; ?>
</tbody></table></div>

<?php elseif ($tab === 'reviews'):
    $rows = q("SELECT r.id, r.rating, r.comment, r.is_hidden, r.created_at, c.name AS customer, u.name AS provider
               FROM reviews r JOIN users c ON c.id = r.customer_id JOIN provider_profiles pp ON pp.id = r.provider_id JOIN users u ON u.id = pp.user_id ORDER BY r.id DESC LIMIT 200")->fetchAll(); ?>
<?php foreach ($rows as $r): ?>
<div class="card"><span class="stars"><?= e(stars($r['rating'])) ?></span> <?= e($r['customer']) ?> reviewed <strong><?= e($r['provider']) ?></strong> <?= $r['is_hidden'] ? '<span class="badge bad">Hidden</span>' : '' ?>
  <p><?= e($r['comment']) ?></p>
  <form method="post" class="inline"><?= hid('reviews', 'review_toggle', 'review', (string)$r['id']) ?><button class="btn small ghost" type="submit"><?= $r['is_hidden'] ? 'Unhide' : 'Hide as abusive or fraudulent' ?></button></form></div>
<?php endforeach; if (!$rows): ?><p class="muted">No reviews yet.</p><?php endif; ?>

<?php elseif ($tab === 'complaints'):
    $rows = q("SELECT cp.id, cp.booking_id, cp.subject, cp.details, cp.status, cp.admin_note, cp.created_at, c.name AS customer, u.name AS provider
               FROM complaints cp JOIN users c ON c.id = cp.customer_id JOIN bookings b ON b.id = cp.booking_id JOIN provider_profiles pp ON pp.id = b.provider_id JOIN users u ON u.id = pp.user_id
               ORDER BY CASE cp.status WHEN 'open' THEN 1 WHEN 'investigating' THEN 2 WHEN 'resolved' THEN 3 ELSE 4 END, cp.id DESC LIMIT 200")->fetchAll(); ?>
<?php foreach ($rows as $r): ?>
<article class="card"><div class="bhead"><strong>#<?= (int)$r['id'] ?> <?= e($r['subject']) ?></strong> <?= status_badge($r['status']) ?></div>
  <p class="muted small">Booking #<?= (int)$r['booking_id'] ?> | <?= e($r['customer']) ?> vs <?= e($r['provider']) ?> | <?= e(substr($r['created_at'], 0, 16)) ?></p>
  <p><?= nl2br(e($r['details'])) ?></p>
  <form method="post" class="inlineform"><?= hid('complaints', 'complaint_update', 'complaint', (string)$r['id']) ?>
    <select name="status" aria-label="Status"><?php foreach (['open', 'investigating', 'resolved', 'dismissed'] as $s): ?><option value="<?= e($s) ?>" <?= $r['status'] === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?></select>
    <input name="note" maxlength="500" placeholder="Resolution note" value="<?= e($r['admin_note'] ?? '') ?>" aria-label="Resolution note"><button class="btn small" type="submit">Update</button></form></article>
<?php endforeach; if (!$rows): ?><p class="muted">No complaints.</p><?php endif; ?>
<?php endif;
page_footer();
