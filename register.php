<?php
require __DIR__ . '/inc_core.php';
if (me()) { redirect('index.php'); }
$role = (qs('role') === 'provider' || post('role') === 'provider') ? 'provider' : 'customer';
$locs = q('SELECT id, city, locality, pincode FROM locations ORDER BY city, locality')->fetchAll();
$err = [];
$f = ['name' => '', 'email' => '', 'phone' => '', 'location_id' => '', 'experience' => '0'];
if (is_post()) {
    csrf_check();
    foreach ($f as $k => $_) { $f[$k] = post($k); }
    $f['email'] = strtolower($f['email']);
    $pw = raw('password');
    if (len($f['name']) < 2 || len($f['name']) > 100) { $err[] = 'Enter your full name (2 to 100 characters).'; }
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL) || strlen($f['email']) > 150) { $err[] = 'Enter a valid email address.'; }
    if (!valid_phone($f['phone'])) { $err[] = 'Enter a valid phone number (10 to 13 digits, optional leading +).'; }
    if ($m = valid_password($pw)) { $err[] = $m; }
    if ($pw !== raw('password2')) { $err[] = 'Passwords do not match.'; }
    if ($role === 'provider') {
        if (!ctype_digit($f['location_id']) || strlen($f['location_id']) > 18 || !q('SELECT id FROM locations WHERE id = ?', [(int)$f['location_id']])->fetch()) { $err[] = 'Choose your service locality.'; }
        if (!ctype_digit($f['experience']) || (int)$f['experience'] > 60) { $err[] = 'Experience must be a whole number from 0 to 60.'; }
    }
    if (!$err && q('SELECT id FROM users WHERE email = ?', [$f['email']])->fetch()) { $err[] = 'That email is already registered. Try logging in.'; }
    if (!$err) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $uid = insert_id('INSERT INTO users (role, name, email, phone, password_hash) VALUES (?, ?, ?, ?, ?)', [$role, $f['name'], $f['email'], $f['phone'], password_hash($pw, PASSWORD_DEFAULT)]);
            if ($role === 'provider') {
                q('INSERT INTO provider_profiles (user_id, location_id, experience_years) VALUES (?, ?, ?)', [$uid, (int)$f['location_id'], (int)$f['experience']]);
            }
            $pdo->commit();
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log($ex->getMessage());
            $err[] = 'Could not create the account. The email may already be registered.';
        }
        if (!$err) {
            flash($role === 'provider'
                ? 'Account created. Log in, add your services and prices, and upload an ID document. You will be listed publicly only after admin verification.'
                : 'Account created. You can log in now.', 'ok');
            redirect('login.php');
        }
    }
}
page_header($role === 'provider' ? 'Provider sign up' : 'Sign up', 'login');
?>
<div class="narrow card">
  <h1><?= $role === 'provider' ? 'Become a provider' : 'Create your account' ?></h1>
  <p class="muted"><?= $role === 'provider' ? 'Looking to hire instead?' : 'Offer services?' ?> <a href="register.php?role=<?= $role === 'provider' ? 'customer' : 'provider' ?>"><?= $role === 'provider' ? 'Sign up as a customer' : 'Sign up as a provider' ?></a></p>
  <?php foreach ($err as $m): ?><div class="flash bad"><?= e($m) ?></div><?php endforeach; ?>
  <form method="post" autocomplete="on">
    <?= csrf_field() ?>
    <input type="hidden" name="role" value="<?= e($role) ?>">
    <label for="name">Full name</label><input id="name" name="name" required maxlength="100" value="<?= e($f['name']) ?>" autocomplete="name">
    <label for="email">Email</label><input id="email" name="email" type="email" required maxlength="150" value="<?= e($f['email']) ?>" autocomplete="email">
    <label for="phone">Phone</label><input id="phone" name="phone" type="tel" required maxlength="14" value="<?= e($f['phone']) ?>" autocomplete="tel">
    <?php if ($role === 'provider'): ?>
      <label for="location_id">Service locality</label>
      <select id="location_id" name="location_id" required><option value="">Choose...</option>
        <?php foreach ($locs as $l): ?><option value="<?= (int)$l['id'] ?>" <?= $f['location_id'] === (string)$l['id'] ? 'selected' : '' ?>><?= e($l['locality'] . ', ' . $l['city'] . ' - ' . $l['pincode']) ?></option><?php endforeach; ?>
      </select>
      <label for="experience">Years of experience</label><input id="experience" name="experience" type="number" min="0" max="60" required value="<?= e($f['experience']) ?>">
    <?php endif; ?>
    <label for="password">Password (8+ characters, letters and numbers)</label><input id="password" name="password" type="password" required minlength="8" maxlength="200" autocomplete="new-password">
    <label for="password2">Confirm password</label><input id="password2" name="password2" type="password" required minlength="8" maxlength="200" autocomplete="new-password">
    <button class="btn block" type="submit">Create account</button>
  </form>
  <p class="muted small">Already registered? <a href="login.php">Log in</a></p>
</div>
<?php page_footer();
