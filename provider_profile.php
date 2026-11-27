<?php
require __DIR__ . '/inc_core.php';
$u = require_role(['provider']);
$pp = provider_of((int)$u['id']);
if (!$pp) { http_response_code(500); exit('Provider profile missing.'); }
$pid = (int)$pp['id'];
$locs = q('SELECT id, city, locality, pincode FROM locations ORDER BY city, locality')->fetchAll();
$services = q('SELECT id, name FROM services WHERE is_active = 1 ORDER BY name')->fetchAll();
$err = [];

if (is_post()) {
    csrf_check();
    $act = post('action');

    if ($act === 'profile') {
        $loc = post('location_id'); $exp = post('experience'); $bio = post('bio');
        if (!ctype_digit($loc) || strlen($loc) > 18 || !q('SELECT id FROM locations WHERE id = ?', [(int)$loc])->fetch()) { $err[] = 'Choose a valid locality.'; }
        if (!ctype_digit($exp) || (int)$exp > 60) { $err[] = 'Experience must be 0 to 60 years.'; }
        if (len($bio) > 1500) { $err[] = 'Description is too long (max 1500 characters).'; }
        if (!$err) {
            q('UPDATE provider_profiles SET location_id = ?, experience_years = ?, bio = ? WHERE id = ?', [(int)$loc, (int)$exp, $bio, $pid]);
            flash('Profile saved.', 'ok'); redirect('provider_profile.php');
        }
    }

    if ($act === 'services') {
        $rows = [];
        $sel = (array)($_POST['svc'] ?? []);
        foreach ($services as $s) {
            $sid = (int)$s['id'];
            if (!isset($sel[$sid])) { continue; }
            $min = $_POST['min'][$sid] ?? ''; $maxv = $_POST['max'][$sid] ?? ''; $note = $_POST['note'][$sid] ?? '';
            if (!is_scalar($min) || !is_scalar($maxv) || !is_scalar($note) || !is_numeric($min) || !is_numeric($maxv)) { $err[] = $s['name'] . ': enter numeric minimum and maximum prices.'; continue; }
            $min = (float)$min; $maxv = (float)$maxv; $note = trim((string)$note);
            if ($min < 0 || $maxv < $min || $maxv > 1000000) { $err[] = $s['name'] . ': prices must satisfy 0 <= min <= max <= 1,000,000.'; continue; }
            if (len($note) > 255) { $err[] = $s['name'] . ': pricing note is too long.'; continue; }
            $rows[$sid] = [$min, $maxv, $note];
        }
        if (!$err) {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                if ($rows) {
                    $ph = implode(',', array_fill(0, count($rows), '?'));
                    q("DELETE FROM provider_services WHERE provider_id = ? AND service_id NOT IN ($ph)", array_merge([$pid], array_keys($rows)));
                } else {
                    q('DELETE FROM provider_services WHERE provider_id = ?', [$pid]);
                }
                foreach ($rows as $sid => $r) {
                    q('INSERT INTO provider_services (provider_id, service_id, price_min, price_max, price_note) VALUES (?, ?, ?, ?, ?)
                       ON CONFLICT (provider_id, service_id) DO UPDATE SET price_min = EXCLUDED.price_min, price_max = EXCLUDED.price_max, price_note = EXCLUDED.price_note', [$pid, $sid, $r[0], $r[1], $r[2]]);
                }
                $pdo->commit();
                flash('Services and prices saved.', 'ok');
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log($ex->getMessage());
                flash('Could not save services.', 'bad');
            }
            redirect('provider_profile.php');
        }
    }

    if ($act === 'availability') {
        $rows = [];
        foreach (DAYS as $d => $label) {
            if (!isset($_POST['day'][$d])) { continue; }
            $st = $_POST['start'][$d] ?? ''; $en = $_POST['end'][$d] ?? '';
            if (!is_string($st) || !is_string($en) || !valid_time($st) || !valid_time($en) || $st >= $en) { $err[] = $label . ': enter a valid start time earlier than the end time.'; continue; }
            $rows[$d] = [$st, $en];
        }
        if (!$err) {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                q('DELETE FROM availability WHERE provider_id = ?', [$pid]);
                foreach ($rows as $d => $r) { q('INSERT INTO availability (provider_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)', [$pid, $d, $r[0], $r[1]]); }
                $pdo->commit();
                flash('Availability saved.', 'ok');
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log($ex->getMessage());
                flash('Could not save availability.', 'bad');
            }
            redirect('provider_profile.php');
        }
    }

    if ($act === 'upload') {
        $type = post('doc_type');
        $fl = $_FILES['doc'] ?? null;
        if (!in_array($type, ['id_proof', 'address_proof', 'trade_certificate', 'other'], true)) { $err[] = 'Choose a document type.'; }
        if (!$fl || !isset($fl['error']) || is_array($fl['error']) || $fl['error'] !== UPLOAD_ERR_OK) { $err[] = 'Upload failed. Choose a file under ' . round(MAX_DOC_BYTES / 1048576, 1) . ' MB (also check PHP upload_max_filesize).'; }
        elseif ($fl['size'] <= 0 || $fl['size'] > MAX_DOC_BYTES) { $err[] = 'File must be under ' . round(MAX_DOC_BYTES / 1048576, 1) . ' MB.'; }
        elseif (!is_uploaded_file($fl['tmp_name'])) { $err[] = 'Invalid upload.'; }
        if (!$err) {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($fl['tmp_name']);
            $ext = strtolower(pathinfo((string)$fl['name'], PATHINFO_EXTENSION));
            $allowed = ['application/pdf' => ['pdf'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png']];
            if (!isset($allowed[$mime]) || !in_array($ext, $allowed[$mime], true)) { $err[] = 'Only PDF, JPG or PNG files are accepted, and the extension must match the content.'; }
            elseif ((int)q('SELECT COUNT(*) FROM provider_documents WHERE provider_id = ?', [$pid])->fetchColumn() >= 10) { $err[] = 'You have reached the limit of 10 documents.'; }
        }
        if (!$err) {
            $data = file_get_contents($fl['tmp_name']);
            $safe = substr(preg_replace('/[^A-Za-z0-9._-]/', '_', basename((string)$fl['name'])), 0, 150);
            q('INSERT INTO provider_documents (provider_id, doc_type, file_name, mime, file_size, data) VALUES (?, ?, ?, ?, ?, ?)', [$pid, $type, $safe, $mime, strlen($data), base64_encode($data)]);
            recompute_verification($pid);
            foreach (q("SELECT id FROM users WHERE role = 'admin' AND is_active = 1")->fetchAll() as $a) {
                notify((int)$a['id'], $u['name'] . ' uploaded a verification document.', 'admin.php?tab=providers');
            }
            flash('Document uploaded. An admin will review it.', 'ok');
            redirect('provider_profile.php');
        }
    }

    if ($act === 'delete_doc') {
        $did = (int)post('doc');
        q("DELETE FROM provider_documents WHERE id = ? AND provider_id = ? AND status <> 'approved'", [$did, $pid]);
        recompute_verification($pid);
        flash('Document removed (approved documents cannot be deleted).', 'ok');
        redirect('provider_profile.php');
    }
    $pp = provider_of((int)$u['id']);
}

$mine = [];
foreach (q('SELECT service_id, price_min, price_max, price_note FROM provider_services WHERE provider_id = ?', [$pid])->fetchAll() as $r) { $mine[(int)$r['service_id']] = $r; }
$av = [];
foreach (q('SELECT day_of_week, start_time, end_time FROM availability WHERE provider_id = ?', [$pid])->fetchAll() as $r) { $av[(int)$r['day_of_week']] = $r; }
$docs = q('SELECT id, doc_type, file_name, file_size, status, admin_note, uploaded_at FROM provider_documents WHERE provider_id = ? ORDER BY id DESC', [$pid])->fetchAll();
page_header('My provider profile', 'pprofile');
?>
<h1>My provider profile</h1>
<p>Status: <?= verify_badge($pp['verification_status'], (int)$pp['is_demo']) ?> <a class="small" href="provider.php?id=<?= $pid ?>">Preview public page</a></p>
<?php foreach ($err as $m): ?><div class="flash bad"><?= e($m) ?></div><?php endforeach; ?>

<section class="card"><h2>Profile</h2>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="profile">
  <label for="location_id">Service locality</label>
  <select id="location_id" name="location_id" required>
    <?php foreach ($locs as $l): ?><option value="<?= (int)$l['id'] ?>" <?= (int)$pp['location_id'] === (int)$l['id'] ? 'selected' : '' ?>><?= e($l['locality'] . ', ' . $l['city'] . ' - ' . $l['pincode']) ?></option><?php endforeach; ?>
  </select>
  <label for="experience">Years of experience</label><input id="experience" name="experience" type="number" min="0" max="60" required value="<?= (int)$pp['experience_years'] ?>">
  <label for="bio">About you and your work</label><textarea id="bio" name="bio" rows="4" maxlength="1500"><?= e($pp['bio']) ?></textarea>
  <button class="btn" type="submit">Save profile</button>
</form></section>

<section class="card"><h2>Services and indicative prices (INR)</h2>
<p class="muted small">Be honest. If there is an inspection fee or extra charges, say so in the note. Customers see these terms.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="services">
  <div class="tablewrap"><table><thead><tr><th>Offer</th><th>Service</th><th>Min</th><th>Max</th><th>Pricing note</th></tr></thead><tbody>
  <?php foreach ($services as $s): $sid = (int)$s['id']; $m = $mine[$sid] ?? null; ?>
    <tr>
      <td><input type="checkbox" name="svc[<?= $sid ?>]" value="1" <?= $m ? 'checked' : '' ?> aria-label="Offer <?= e($s['name']) ?>"></td>
      <td><?= e($s['name']) ?></td>
      <td><input class="sm" type="number" min="0" max="1000000" step="1" name="min[<?= $sid ?>]" value="<?= $m ? e((int)$m['price_min']) : '' ?>" aria-label="Minimum price"></td>
      <td><input class="sm" type="number" min="0" max="1000000" step="1" name="max[<?= $sid ?>]" value="<?= $m ? e((int)$m['price_max']) : '' ?>" aria-label="Maximum price"></td>
      <td><input name="note[<?= $sid ?>]" maxlength="255" value="<?= $m ? e($m['price_note']) : '' ?>" placeholder="e.g. Inspection fee 300, parts extra" aria-label="Pricing note"></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <button class="btn" type="submit">Save services</button>
</form></section>

<section class="card"><h2>Availability</h2>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="availability">
  <div class="tablewrap"><table><thead><tr><th>Works</th><th>Day</th><th>From</th><th>To</th></tr></thead><tbody>
  <?php foreach (DAYS as $d => $label): $a = $av[$d] ?? null; ?>
    <tr>
      <td><input type="checkbox" name="day[<?= $d ?>]" value="1" <?= $a ? 'checked' : '' ?> aria-label="Works on <?= e($label) ?>"></td>
      <td><?= e($label) ?></td>
      <td><input class="sm" type="time" name="start[<?= $d ?>]" value="<?= e($a ? substr($a['start_time'], 0, 5) : '09:00') ?>"></td>
      <td><input class="sm" type="time" name="end[<?= $d ?>]" value="<?= e($a ? substr($a['end_time'], 0, 5) : '18:00') ?>"></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <button class="btn" type="submit">Save availability</button>
</form></section>

<section class="card"><h2>Verification documents</h2>
<p class="muted small">You must have an approved <strong>ID proof</strong> to be listed. PDF, JPG or PNG, max <?= e(round(MAX_DOC_BYTES / 1048576, 1)) ?> MB. Only you and administrators can open these files.</p>
<?php if ($docs): ?><div class="tablewrap"><table><thead><tr><th>Type</th><th>File</th><th>Status</th><th>Admin note</th><th></th></tr></thead><tbody>
  <?php foreach ($docs as $d): ?>
  <tr><td><?= e(str_replace('_', ' ', $d['doc_type'])) ?></td><td><a href="doc.php?id=<?= (int)$d['id'] ?>"><?= e($d['file_name']) ?></a></td><td><?= status_badge($d['status']) ?></td><td><?= e($d['admin_note'] ?? '') ?></td>
  <td><?php if ($d['status'] !== 'approved'): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete_doc"><input type="hidden" name="doc" value="<?= (int)$d['id'] ?>"><button class="btn small ghost" data-confirm="Delete this document?" type="submit">Delete</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="upload">
  <label for="doc_type">Document type</label>
  <select id="doc_type" name="doc_type" required><option value="id_proof">ID proof (required)</option><option value="address_proof">Address proof</option><option value="trade_certificate">Trade certificate</option><option value="other">Other</option></select>
  <label for="doc">File</label><input id="doc" name="doc" type="file" accept=".pdf,.jpg,.jpeg,.png" required>
  <button class="btn" type="submit">Upload</button>
</form></section>
<?php page_footer();
