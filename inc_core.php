<?php
require_once __DIR__ . '/config.php';
date_default_timezone_set(TIMEZONE);
error_reporting(E_ALL);
ini_set('display_errors', DEBUG ? '1' : '0');
ini_set('log_errors', '1');

set_exception_handler(function ($ex) {
    error_log((string)$ex);
    if (!headers_sent()) { http_response_code(500); }
    echo DEBUG ? '<pre>' . htmlspecialchars((string)$ex) . '</pre>'
               : 'Something went wrong. If you have just deployed, open install.php first.';
});

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_name('frhs_sid');
    session_start();
}
if (!headers_sent()) {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; frame-ancestors 'none'; form-action 'self'");
}

const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

/* ---------- basics ---------- */
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/* Current time in the site's timezone as a plain timestamp (matches the column defaults in schema.sql). */
const NOW_IST = "(NOW() AT TIME ZONE 'Asia/Kolkata')";

/* Opens a new Supabase (PostgreSQL) connection. Throws on failure. Emulated prepares keep it working
   with both the direct connection and Supabase's connection poolers. */
function new_pdo(): PDO {
    $dsn = 'pgsql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';sslmode=require';
    return new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => true,
        PDO::ATTR_TIMEOUT => 10,
    ]);
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        if (DB_PASS === '') {
            http_response_code(500);
            exit('Database password missing. Open config.php and set DB_PASS (Supabase > Project Settings > Database).');
        }
        try {
            $pdo = new_pdo();
        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            http_response_code(500);
            exit(DEBUG ? 'Database connection failed: ' . htmlspecialchars($ex->getMessage())
                       : 'Database connection failed. Check DB_PASS / DB_HOST in config.php (see README), then run install.php.');
        }
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/* Runs an INSERT and returns the new row's id (PostgreSQL RETURNING). */
function insert_id(string $sql, array $params = []): int {
    return (int)q($sql . ' RETURNING id', $params)->fetchColumn();
}

function redirect(string $url): void { header('Location: ' . $url); exit; }
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function post(string $k): string { $v = $_POST[$k] ?? ''; return is_scalar($v) ? trim((string)$v) : ''; }
function raw(string $k): string { $v = $_POST[$k] ?? ''; return is_scalar($v) ? (string)$v : ''; }
function qs(string $k): string { $v = $_GET[$k] ?? ''; return is_scalar($v) ? trim((string)$v) : ''; }
function len(string $s): int { return mb_strlen($s, 'UTF-8'); }

function flash(?string $msg = null, string $type = 'info'): array {
    if ($msg !== null) { $_SESSION['flash'][] = [$type, $msg]; return []; }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    $t = $_POST['csrf'] ?? '';
    if (!is_string($t) || !hash_equals($_SESSION['csrf'] ?? '', $t)) {
        http_response_code(400);
        exit('Invalid or expired form. Go back, refresh the page and try again.');
    }
}

/* ---------- auth ---------- */
function me(): ?array {
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $r = q('SELECT id, role, name, email, phone, is_active FROM users WHERE id = ?', [(int)$_SESSION['uid']])->fetch();
            if ($r && (int)$r['is_active'] === 1) { $user = $r; } else { unset($_SESSION['uid']); }
        }
    }
    return $user;
}

function require_role(array $roles): array {
    $u = me();
    if (!$u) { flash('Please log in to continue.', 'warn'); redirect('login.php'); }
    if (!in_array($u['role'], $roles, true)) { http_response_code(403); exit('403 Forbidden: you do not have access to this page.'); }
    return $u;
}

function valid_password(string $p): string {
    if (strlen($p) < 8) { return 'Password must be at least 8 characters.'; }
    if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/[0-9]/', $p)) { return 'Password must contain at least one letter and one number.'; }
    if (strlen($p) > 200) { return 'Password is too long.'; }
    return '';
}
function valid_phone(string $p): bool { return (bool)preg_match('/^\+?[0-9]{10,13}$/', $p); }
function valid_date(string $d): bool {
    $x = DateTime::createFromFormat('Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d;
}
function valid_time(string $t): bool { return (bool)preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $t); }

/* ---------- domain helpers ---------- */
function notify(int $uid, string $msg, string $link = ''): void {
    q('INSERT INTO notifications (user_id, message, link) VALUES (?, ?, ?)', [$uid, mb_substr($msg, 0, 255), $link]);
}

function provider_of(int $userId): ?array {
    $r = q('SELECT * FROM provider_profiles WHERE user_id = ?', [$userId])->fetch();
    return $r ?: null;
}

function expire_bookings(): void {
    $days = (int)BOOKING_EXPIRY_DAYS;
    $rows = q("SELECT id, customer_id FROM bookings WHERE status = 'pending' AND created_at < (" . NOW_IST . " - INTERVAL '$days days')")->fetchAll();
    foreach ($rows as $r) {
        $n = q("UPDATE bookings SET status = 'expired' WHERE id = ? AND status = 'pending'", [$r['id']])->rowCount();
        if ($n > 0) {
            notify((int)$r['customer_id'], 'Booking request #' . $r['id'] . ' expired because the provider did not respond. You can request another provider.', 'my_bookings.php');
        }
    }
}

/* A provider is "verified" only when admin has approved at least one ID-proof document. */
function recompute_verification(int $providerId): string {
    $st = q("SELECT COUNT(*) FILTER (WHERE doc_type = 'id_proof' AND status = 'approved') AS a, COUNT(*) FILTER (WHERE status = 'pending') AS p, COUNT(*) AS c FROM provider_documents WHERE provider_id = ?", [$providerId])->fetch();
    if ((int)$st['a'] > 0) { $s = 'verified'; }
    elseif ((int)$st['p'] > 0) { $s = 'pending'; }
    elseif ((int)$st['c'] > 0) { $s = 'rejected'; }
    else { $s = 'unverified'; }
    q('UPDATE provider_profiles SET verification_status = ? WHERE id = ?', [$s, $providerId]);
    return $s;
}

function provider_select(int $svc = 0): string {
    $f = $svc > 0 ? " AND ps.service_id = {$svc}" : '';
    return "SELECT pp.id, u.name, pp.experience_years, pp.verification_status, pp.is_demo, l.locality, l.city,
      (SELECT ROUND(AVG(r.rating),1) FROM reviews r WHERE r.provider_id = pp.id AND r.is_hidden = 0) AS avg_rating,
      (SELECT COUNT(*) FROM reviews r WHERE r.provider_id = pp.id AND r.is_hidden = 0) AS review_count,
      (SELECT MIN(ps.price_min) FROM provider_services ps WHERE ps.provider_id = pp.id{$f}) AS pmin,
      (SELECT MAX(ps.price_max) FROM provider_services ps WHERE ps.provider_id = pp.id{$f}) AS pmax,
      (SELECT STRING_AGG(s.name, ', ' ORDER BY s.name) FROM provider_services ps JOIN services s ON s.id = ps.service_id WHERE ps.provider_id = pp.id AND s.is_active = 1) AS service_names
      FROM provider_profiles pp JOIN users u ON u.id = pp.user_id JOIN locations l ON l.id = pp.location_id";
}

const PUBLIC_PROVIDER = "pp.verification_status = 'verified' AND pp.is_suspended = 0 AND u.is_active = 1";

/* ---------- presentation helpers ---------- */
function inr($n): string { return "\u{20B9}" . number_format((float)$n, 0); }
function price_range($min, $max): string {
    if ($min === null || $max === null) { return 'Ask provider'; }
    return ((float)$min === (float)$max) ? inr($min) : inr($min) . ' - ' . inr($max);
}
function stars($r): string { $n = max(0, min(5, (int)round((float)$r))); return str_repeat("\u{2605}", $n) . str_repeat("\u{2606}", 5 - $n); }

function verify_badge(string $status, int $demo = 0): string {
    $map = ['verified' => ['ok', 'ID verified'], 'pending' => ['warn', 'Verification pending'],
            'rejected' => ['bad', 'Verification rejected'], 'unverified' => ['muted', 'Not verified']];
    $m = $map[$status] ?? $map['unverified'];
    $h = '<span class="badge ' . $m[0] . '" title="An admin checked an identity document. This is not a background or skill check.">' . e($m[1]) . '</span>';
    if ($demo) { $h .= ' <span class="badge demo">DEMO DATA</span>'; }
    return $h;
}

function status_badge(string $s): string {
    $cls = ['pending' => 'warn', 'accepted' => 'info', 'in_progress' => 'info', 'completed' => 'ok',
            'rejected' => 'bad', 'cancelled' => 'muted', 'expired' => 'muted',
            'open' => 'warn', 'investigating' => 'info', 'resolved' => 'ok', 'dismissed' => 'muted',
            'approved' => 'ok'];
    return '<span class="badge ' . ($cls[$s] ?? 'muted') . '">' . e(ucwords(str_replace('_', ' ', $s))) . '</span>';
}

function provider_card(array $p, bool $selectable = false): void { ?>
<article class="card provider">
  <div class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($p['name'], 0, 1, 'UTF-8'), 'UTF-8')) ?></div>
  <div class="pbody">
    <h3><a href="provider.php?id=<?= (int)$p['id'] ?>"><?= e($p['name']) ?></a></h3>
    <p><?= verify_badge($p['verification_status'], (int)$p['is_demo']) ?></p>
    <p class="muted"><?= e($p['service_names'] ?: 'No services listed') ?></p>
    <p><?= e($p['locality'] . ', ' . $p['city']) ?> &middot; <?= (int)$p['experience_years'] ?> yrs experience</p>
    <p><?php if ((int)$p['review_count'] > 0): ?><span class="stars"><?= e(stars($p['avg_rating'])) ?></span> <?= e($p['avg_rating']) ?> (<?= (int)$p['review_count'] ?> reviews)<?php else: ?><span class="muted">No reviews yet</span><?php endif; ?></p>
    <p class="price"><?= e(price_range($p['pmin'], $p['pmax'])) ?> <small class="muted">indicative</small></p>
    <div class="actions">
      <a class="btn small" href="provider.php?id=<?= (int)$p['id'] ?>">View profile</a>
      <a class="btn small ghost" href="provider.php?id=<?= (int)$p['id'] ?>#contact">Contact</a>
      <?php if ($selectable): ?><label class="chk"><input type="checkbox" name="ids[]" value="<?= (int)$p['id'] ?>"> Compare</label><?php endif; ?>
    </div>
  </div>
</article>
<?php }

function page_header(string $title, string $active = ''): void {
    $u = me();
    $unread = $u ? (int)q('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$u['id']])->fetchColumn() : 0;
    $links = [['index.php', 'Home', 'home'], ['search.php', 'Find services', 'search']];
    if ($u && $u['role'] === 'customer') { $links[] = ['my_bookings.php', 'My bookings', 'bookings']; }
    if ($u && $u['role'] === 'provider') {
        $links[] = ['provider_dashboard.php', 'Dashboard', 'dash'];
        $links[] = ['provider_bookings.php', 'Requests', 'requests'];
        $links[] = ['provider_profile.php', 'My profile', 'pprofile'];
    }
    if ($u && $u['role'] === 'admin') { $links[] = ['admin.php', 'Admin panel', 'admin']; }
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | <?= e(SITE_NAME) ?></title>
<link rel="stylesheet" href="style.css">
<script src="app.js" defer></script>
</head>
<body>
<header class="site-header">
  <div class="wrap nav">
    <a class="brand" href="index.php"><?= e(SITE_NAME) ?></a>
    <nav aria-label="Main">
      <?php foreach ($links as $l): ?><a href="<?= e($l[0]) ?>" class="<?= $active === $l[2] ? 'on' : '' ?>"><?= e($l[1]) ?></a><?php endforeach; ?>
      <?php if ($u): ?>
        <a href="notifications.php" class="<?= $active === 'notif' ? 'on' : '' ?>">Alerts<?= $unread > 0 ? ' <span class="count">' . $unread . '</span>' : '' ?></a>
        <a href="profile.php" class="<?= $active === 'account' ? 'on' : '' ?>"><?= e(explode(' ', $u['name'])[0]) ?></a>
        <form method="post" action="logout.php" class="inline"><?= csrf_field() ?><button class="linkbtn" type="submit">Log out</button></form>
      <?php else: ?>
        <a href="login.php" class="<?= $active === 'login' ? 'on' : '' ?>">Log in</a>
        <a href="register.php" class="btn small">Sign up</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<main class="wrap">
<?php foreach (flash() as $f): ?><div class="flash <?= e($f[0]) ?>" role="status"><?= e($f[1]) ?></div><?php endforeach; ?>
<?php }

function page_footer(): void { ?>
</main>
<footer class="site-footer">
  <div class="wrap foot">
    <div><strong><?= e(SITE_NAME) ?></strong><p class="muted">Prices shown are indicative. Always confirm the final quote with the provider before work starts.</p></div>
    <div><a href="policies.php">Verification, pricing and review policies</a><br>Support: <?= e(CONTACT_EMAIL) ?></div>
  </div>
</footer>
</body>
</html>
<?php }
