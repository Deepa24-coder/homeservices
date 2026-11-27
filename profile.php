<?php
require __DIR__ . '/inc_core.php';
$u = require_role(['customer', 'provider', 'admin']);
$err = [];
if (is_post()) {
    csrf_check();
    $act = post('action');
    if ($act === 'details') {
        $name = post('name'); $phone = post('phone');
        if (len($name) < 2 || len($name) > 100) { $err[] = 'Enter your full name (2 to 100 characters).'; }
        if (!valid_phone($phone)) { $err[] = 'Enter a valid phone number.'; }
        if (!$err) { q('UPDATE users SET name = ?, phone = ? WHERE id = ?', [$name, $phone, $u['id']]); flash('Details updated.', 'ok'); redirect('profile.php'); }
    } elseif ($act === 'password') {
        $cur = raw('current'); $new = raw('new');
        $row = q('SELECT password_hash FROM users WHERE id = ?', [$u['id']])->fetch();
        if (!password_verify($cur, $row['password_hash'])) { $err[] = 'Current password is incorrect.'; }
        if ($m = valid_password($new)) { $err[] = $m; }
        if ($new !== raw('new2')) { $err[] = 'New passwords do not match.'; }
        if (!$err) {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
            session_regenerate_id(true);
            flash('Password changed.', 'ok');
            redirect('profile.php');
        }
    }
}
page_header('My account', 'account');
?>
<div class="two">
  <div class="card">
    <h1>My account</h1>
    <?php foreach ($err as $m): ?><div class="flash bad"><?= e($m) ?></div><?php endforeach; ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="details">
      <label for="name">Full name</label><input id="name" name="name" required maxlength="100" value="<?= e($u['name']) ?>">
      <label>Email (cannot be changed)</label><input value="<?= e($u['email']) ?>" disabled>
      <label for="phone">Phone</label><input id="phone" name="phone" required maxlength="14" value="<?= e($u['phone']) ?>">
      <button class="btn" type="submit">Save details</button>
    </form>
  </div>
  <div class="card">
    <h2>Change password</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="password">
      <label for="current">Current password</label><input id="current" name="current" type="password" required autocomplete="current-password">
      <label for="new">New password</label><input id="new" name="new" type="password" required minlength="8" autocomplete="new-password">
      <label for="new2">Confirm new password</label><input id="new2" name="new2" type="password" required minlength="8" autocomplete="new-password">
      <button class="btn" type="submit">Change password</button>
    </form>
  </div>
</div>
<?php page_footer();
