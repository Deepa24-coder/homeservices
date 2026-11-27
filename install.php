<?php
require __DIR__ . '/inc_core.php';

function try_pdo(): ?PDO {
    if (DB_PASS === '') { return null; }
    try { return new_pdo(); } catch (Throwable $t) { error_log($t->getMessage()); return null; }
}
function installed(): bool {
    $p = try_pdo();
    if (!$p) { return false; }
    try { return (int)$p->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0; }
    catch (Throwable $t) { return false; }
}

$missing = [];
foreach (['pdo_pgsql', 'mbstring', 'fileinfo'] as $ext) { if (!extension_loaded($ext)) { $missing[] = $ext; } }

$err = [];
$done = false;
$f = ['aname' => '', 'aemail' => '', 'city' => '', 'locs' => "", 'demo' => ''];

if (!$missing && is_post()) {
    csrf_check();
    foreach ($f as $k => $_) { $f[$k] = trim((string)($_POST[$k] ?? '')); }
    $apw = raw('apw');
    if (DB_PASS === '') { $err[] = 'Set DB_PASS in config.php first (Supabase > Project Settings > Database > Database password).'; }
    if (len($f['aname']) < 2) { $err[] = 'Enter the admin name.'; }
    if (!filter_var($f['aemail'], FILTER_VALIDATE_EMAIL)) { $err[] = 'Enter a valid admin email.'; }
    if ($m = valid_password($apw)) { $err[] = 'Admin password: ' . $m; }
    if (strlen($apw) < 10) { $err[] = 'Admin password must be at least 10 characters.'; }
    if (len($f['city']) < 2) { $err[] = 'Enter the initial service city.'; }
    $locLines = [];
    foreach (preg_split('/\r\n|\r|\n/', $f['locs']) as $line) {
        $line = trim($line);
        if ($line === '') { continue; }
        $parts = array_map('trim', explode(',', $line));
        if (count($parts) !== 2 || len($parts[0]) < 2 || !preg_match('/^[0-9A-Za-z -]{3,10}$/', $parts[1])) { $err[] = 'Bad locality line: "' . $line . '". Use: Locality name, PIN'; continue; }
        $locLines[] = $parts;
    }
    if (!$locLines) { $err[] = 'Enter at least one locality (one per line: Locality name, PIN).'; }

    if (!$err) {
        try { new_pdo(); }
        catch (PDOException $ex) {
            error_log($ex->getMessage());
            $err[] = 'Could not connect to Supabase. Check DB_PASS in config.php. If your network has no IPv6, switch to the Session pooler values (see config.php and README).' . (DEBUG ? ' Details: ' . $ex->getMessage() : '');
        }
    }
    if (!$err) {
        try {
            if (installed()) { throw new RuntimeException('Already installed.'); }
            $sql = preg_replace('/^\s*--.*$/m', '', (string)file_get_contents(__DIR__ . '/schema.sql'));
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) { db()->exec($stmt); }

            if ((int)q('SELECT COUNT(*) FROM services')->fetchColumn() === 0) {
                $seed = ['Plumber' => 'Leaks, taps, pipes and fittings', 'Electrician' => 'Wiring, switches and fault finding', 'Carpenter' => 'Furniture, doors and repairs',
                         'Painter' => 'Interior and exterior painting', 'Cleaning' => 'Home and kitchen deep cleaning', 'AC repair' => 'Servicing and repair of air conditioners',
                         'Appliance repair' => 'Washing machines, fridges and more'];
                foreach ($seed as $n => $d) { q('INSERT INTO services (name, description) VALUES (?, ?)', [$n, $d]); }
            }
            foreach ($locLines as $l) { q('INSERT INTO locations (city, locality, pincode) VALUES (?, ?, ?) ON CONFLICT DO NOTHING', [$f['city'], $l[0], $l[1]]); }

            q("INSERT INTO users (role, name, email, phone, password_hash) VALUES ('admin', ?, ?, '0000000000', ?)", [$f['aname'], strtolower($f['aemail']), password_hash($apw, PASSWORD_DEFAULT)]);

            if ($f['demo'] === '1') {
                $locIds = array_map('intval', q('SELECT id FROM locations ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
                $svcIds = q('SELECT id, name FROM services ORDER BY id')->fetchAll();
                $demo = [['Demo Plumber', 'Plumber', 8, 250, 900, 'Inspection fee 150, parts extra'], ['Demo Electrician', 'Electrician', 5, 200, 800, 'Visit charge 200 included in first hour'],
                         ['Demo Carpenter', 'Carpenter', 12, 400, 2500, 'Quote after site visit'], ['Demo Painter', 'Painter', 6, 1500, 9000, 'Per room, paint cost extra']];
                foreach ($demo as $i => $d) {
                    $uid = insert_id("INSERT INTO users (role, name, email, phone, password_hash, is_active) VALUES ('provider', ?, ?, '9000000000', ?, 1)", [$d[0], 'demo' . ($i + 1) . '@demo.invalid', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
                    $ppid = insert_id("INSERT INTO provider_profiles (user_id, location_id, bio, experience_years, verification_status, is_demo) VALUES (?, ?, ?, ?, 'verified', 1)",
                      [$uid, $locIds[$i % count($locIds)], 'Demo profile for testing. Not a real professional.', $d[2]]);
                    foreach ($svcIds as $s) {
                        if ($s['name'] === $d[1]) { q('INSERT INTO provider_services (provider_id, service_id, price_min, price_max, price_note) VALUES (?, ?, ?, ?, ?)', [$ppid, $s['id'], $d[3], $d[4], $d[5]]); }
                    }
                }
            }
            $done = true;
        } catch (Throwable $ex) {
            error_log((string)$ex);
            $err[] = $ex instanceof RuntimeException ? $ex->getMessage() : 'Installation failed: ' . (DEBUG ? $ex->getMessage() : 'see the PHP error log. Make sure you are connecting as the postgres user.');
        }
    }
}
$already = !$done && installed();
page_header('Install');
?>
<div class="narrow card">
<h1>Installer</h1>
<?php if ($missing): ?>
  <div class="flash bad">Missing PHP extensions: <?= e(implode(', ', $missing)) ?>. Enable them in php.ini (XAMPP: Apache > Config > php.ini) and restart Apache.</div>
<?php elseif ($done): ?>
  <div class="flash ok">Installation complete.</div>
  <p><strong>Now delete install.php from the server.</strong> Then <a href="login.php">log in as admin</a>.</p>
<?php elseif ($already): ?>
  <div class="flash warn">Already installed. Delete install.php from the server.</div>
<?php else: ?>
  <?php foreach ($err as $m): ?><div class="flash bad"><?= e($m) ?></div><?php endforeach; ?>
  <p class="muted">Edit config.php first (set DB_PASS to your Supabase database password). This creates the tables, default services, your service locations and the admin account.</p>
  <form method="post"><?= csrf_field() ?>
    <label for="aname">Admin name</label><input id="aname" name="aname" required value="<?= e($f['aname']) ?>">
    <label for="aemail">Admin email</label><input id="aemail" name="aemail" type="email" required value="<?= e($f['aemail']) ?>">
    <label for="apw">Admin password (10+ characters, letters and numbers)</label><input id="apw" name="apw" type="password" required minlength="10" autocomplete="new-password">
    <label for="city">Initial service city</label><input id="city" name="city" required maxlength="80" value="<?= e($f['city']) ?>">
    <label for="locs">Localities, one per line as: Locality name, PIN</label>
    <textarea id="locs" name="locs" rows="5" required placeholder="Example Nagar, 560001"><?= e($f['locs']) ?></textarea>
    <label class="chk"><input type="checkbox" name="demo" value="1" <?= $f['demo'] === '1' ? 'checked' : '' ?>> Load 4 clearly marked DEMO providers (cannot log in, no fake reviews)</label>
    <button class="btn block" type="submit">Install</button>
  </form>
<?php endif; ?>
</div>
<?php page_footer();
