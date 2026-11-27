<?php
require __DIR__ . '/inc_core.php';
$u = require_role(['customer']);
$bid = (int)($_GET['booking'] ?? 0);
$b = q("SELECT b.id, s.name AS service, u.name AS provider_name FROM bookings b JOIN services s ON s.id = b.service_id JOIN provider_profiles pp ON pp.id = b.provider_id JOIN users u ON u.id = pp.user_id
        WHERE b.id = ? AND b.customer_id = ? AND b.status IN ('accepted','in_progress','completed')", [$bid, $u['id']])->fetch();
if (!$b) { http_response_code(404); exit('Complaints can be filed only for your accepted, in-progress or completed bookings.'); }
if (q('SELECT id FROM complaints WHERE booking_id = ?', [$bid])->fetch()) { flash('A complaint already exists for this booking.', 'warn'); redirect('my_bookings.php'); }
$err = [];
$subject = '';
$details = '';
if (is_post()) {
    csrf_check();
    $subject = post('subject');
    $details = post('details');
    if (len($subject) < 5 || len($subject) > 150) { $err[] = 'Subject must be 5 to 150 characters.'; }
    if (len($details) < 20 || len($details) > 2000) { $err[] = 'Describe the issue in 20 to 2000 characters.'; }
    if (!$err) {
        q('INSERT INTO complaints (booking_id, customer_id, subject, details) VALUES (?, ?, ?, ?)', [$bid, $u['id'], $subject, $details]);
        foreach (q("SELECT id FROM users WHERE role = 'admin' AND is_active = 1")->fetchAll() as $a) {
            notify((int)$a['id'], 'New complaint on booking #' . $bid . '.', 'admin.php?tab=complaints');
        }
        flash('Complaint submitted. An administrator will review it.', 'ok');
        redirect('my_bookings.php');
    }
}
page_header('Report an issue', 'bookings');
?>
<div class="narrow card">
  <h1>Report an issue</h1>
  <p class="muted">Booking #<?= (int)$b['id'] ?> with <?= e($b['provider_name']) ?> - <?= e($b['service']) ?></p>
  <?php foreach ($err as $m): ?><div class="flash bad"><?= e($m) ?></div><?php endforeach; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label for="subject">Subject</label><input id="subject" name="subject" required maxlength="150" value="<?= e($subject) ?>">
    <label for="details">What happened?</label><textarea id="details" name="details" rows="6" required minlength="20" maxlength="2000"><?= e($details) ?></textarea>
    <button class="btn block" type="submit">Submit complaint</button>
  </form>
</div>
<?php page_footer();
