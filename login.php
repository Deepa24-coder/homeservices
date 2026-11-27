<?php
require __DIR__ . '/inc_core.php';
if (me()) { redirect('index.php'); }
$err = '';
$email = '';
if (is_post()) {
    csrf_check();
    $email = strtolower(post('email'));
    $pw = raw('password');
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    q("DELETE FROM login_attempts WHERE attempted_at < (" . NOW_IST . " - INTERVAL '1 day')");
    $byEmail = (int)q('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > (' . NOW_IST . " - INTERVAL '15 minutes')", [$email])->fetchColumn();
    $byIp = (int)q('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > (' . NOW_IST . " - INTERVAL '15 minutes')", [$ip])->fetchColumn();
    if ($byEmail >= 5 || $byIp >= 30) {
        $err = 'Too many failed attempts. Please wait 15 minutes and try again.';
    } else {
        $u = q('SELECT id, role, password_hash, is_active FROM users WHERE email = ?', [$email])->fetch();
        $hash = $u ? $u['password_hash'] : '$2y$10$abcdefghijklmnopqrstuuabcdefghijklmnopqrstuvwxyz01234';
        $ok = password_verify($pw, $hash) && $u;
        if (!$ok) {
            q('INSERT INTO login_attempts (email, ip) VALUES (?, ?)', [substr($email, 0, 150), $ip]);
            $err = 'Incorrect email or password.';
        } elseif ((int)$u['is_active'] !== 1) {
            $err = 'This account has been disabled. Contact support.';
        } else {
            q('DELETE FROM login_attempts WHERE email = ?', [$email]);
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
            }
            $dest = ['admin' => 'admin.php', 'provider' => 'provider_dashboard.php', 'customer' => 'index.php'];
            redirect($dest[$u['role']] ?? 'index.php');
        }
    }
}
page_header('Log in', 'login');
?>
<div class="narrow card">
  <h1>Log in</h1>
  <?php if ($err): ?><div class="flash bad"><?= e($err) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label for="email">Email</label><input id="email" name="email" type="email" required maxlength="150" value="<?= e($email) ?>" autocomplete="email">
    <label for="password">Password</label><input id="password" name="password" type="password" required maxlength="200" autocomplete="current-password">
    <button class="btn block" type="submit">Log in</button>
  </form>
  <p class="muted small">New here? <a href="register.php">Create an account</a> or <a href="register.php?role=provider">register as a provider</a>.</p>
</div>
<?php page_footer();
