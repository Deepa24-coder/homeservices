<?php
require __DIR__ . '/inc_core.php';
page_header('Policies');
?>
<div class="narrow-text">
<h1>How trust works here</h1>
<h2>What "ID verified" means</h2>
<p>A provider is marked <strong>ID verified</strong> only after an administrator reviewed an uploaded identity document and approved it. It confirms that an ID document was checked. It is <strong>not</strong> a police or background check and does not certify skill or quality.</p>
<h2>Pricing</h2>
<p>Prices are indicative ranges set by providers, with their own notes on inspection or extra charges. The final price must be agreed between you and the provider before work starts.</p>
<h2>Bookings</h2>
<p>A booking request is not confirmed until the provider accepts it. Requests that get no response expire automatically after <?= (int)BOOKING_EXPIRY_DAYS ?> days. The customer's phone number and address are shared with the provider only after acceptance.</p>
<h2>Reviews</h2>
<p>Only customers with a booking marked completed can leave a review, one per booking. Administrators may hide reviews that are abusive or fraudulent.</p>
<h2>Complaints</h2>
<p>If something goes wrong on an accepted booking, use the complaint option in My bookings. Administrators investigate and may suspend providers.</p>
<h2>Privacy</h2>
<p>Provider phone numbers are visible only to logged-in customers. Verification documents are visible only to the provider and administrators.</p>
</div>
<?php page_footer();
