<?php
require __DIR__ . '/inc_core.php';
$u = require_role(['customer']);
$bid = (int)($_GET['booking'] ?? 0);
$b = q("SELECT b.id, b.provider_id, pp.user_id AS puser, s.name AS service, u.name AS provider_name
        FROM bookings b JOIN provider_profiles pp ON pp.id = b.provider_id JOIN users u ON u.id = pp.user_id JOIN services s ON s.id = b.service_id
        WHERE b.id = ? AND b.customer_id = ? AND b.status = 'completed'", [$bid, $u['id']])->fetch();
if (!$b) { http_response_code(404); exit('Only completed bookings that belong to you can be reviewed.'); }
if (q('SELECT id FROM reviews WHERE booking_id = ?', [$bid])->fetch()) { flash('You already reviewed this booking.', 'warn'); redirect('my_bookings.php'); }
$err = [];
$rating = '';
$comment = '';
if (is_post()) {
    csrf_check();
    $rating = post('rating');
    $comment = post('comment');
    if (!in_array($rating, ['1', '2', '3', '4', '5'], true)) { $err[] = 'Choose a rating from 1 to 5.'; }
    if (len($comment) > 1000) { $err[] = 'Comment is too long (max 1000 characters).'; }
    if (!$err) {
        try {
            q('INSERT INTO reviews (booking_id, customer_id, provider_id, rating, comment) VALUES (?, ?, ?, ?, ?)', [$bid, $u['id'], $b['provider_id'], (int)$rating, $comment]);
            notify((int)$b['puser'], 'You received a ' . (int)$rating . '-star review.', 'provider_dashboard.php');
            flash('Thanks. Your review is published.', 'ok');
            redirect('my_bookings.php');
        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            $err[] = 'This booking already has a review.';
        }
    }
}
page_header('Write a review', 'bookings');
?>
<div class="narrow card">
  <h1>Review <?= e($b['provider_name']) ?></h1>
  <p class="muted">Booking #<?= (int)$b['id'] ?> - <?= e($b['service']) ?></p>
  <?php foreach ($err as $m): ?><div class="flash bad"><?= e($m) ?></div><?php endforeach; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label for="rating">Rating</label>
    <select id="rating" name="rating" required><option value="">Choose...</option>
      <?php foreach ([5 => 'Excellent', 4 => 'Good', 3 => 'Average', 2 => 'Poor', 1 => 'Very poor'] as $n => $t): ?><option value="<?= $n ?>" <?= $rating === (string)$n ? 'selected' : '' ?>><?= $n ?> - <?= e($t) ?></option><?php endforeach; ?>
    </select>
    <label for="comment">Comment (optional)</label><textarea id="comment" name="comment" rows="4" maxlength="1000"><?= e($comment) ?></textarea>
    <button class="btn block" type="submit">Publish review</button>
  </form>
</div>
<?php page_footer();
