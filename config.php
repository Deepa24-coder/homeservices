<?php
// ===== SUPABASE PROJECT (already filled in for you) =====
define('SUPABASE_URL', 'https://ajkmrwukozvyxslhaxnn.supabase.co');
// Publishable key: safe to be public. It is NOT used for database queries in this PHP app
// (see README). Keep it here for any browser/REST use. NEVER put a secret / service_role key in front-end code.
define('SUPABASE_KEY', 'sb_publishable_xM8GDMGwBlNirhw1DnRh5A_vaqnb0iS');

// ===== DATABASE CONNECTION (the ONLY value you must fill in is DB_PASS) =====
// Supabase Dashboard > Project Settings > Database > Database password (or press "Reset database password").
// On Render/Railway you can instead set an environment variable named DB_PASS and leave this empty.
define('DB_PASS', getenv('DB_PASS') ?: '');

// Direct connection (works when your server/PC has IPv6):
define('DB_HOST', getenv('DB_HOST') ?: 'db.' . explode('.', (string)parse_url(SUPABASE_URL, PHP_URL_HOST))[0] . '.supabase.co');
define('DB_PORT', getenv('DB_PORT') ?: '5432');
define('DB_NAME', 'postgres');
define('DB_USER', getenv('DB_USER') ?: 'postgres');
// If the connection fails with "could not translate host name" or "Network is unreachable" (no IPv6),
// use the Session pooler instead. Dashboard > Connect > "Session pooler" shows the exact values. Replace the 3 lines above with:
//   DB_HOST = 'aws-0-<your-region>.pooler.supabase.com'   DB_PORT = '5432'   DB_USER = 'postgres.ajkmrwukozvyxslhaxnn'

// ===== SITE SETTINGS =====
define('SITE_NAME', 'Finding Reliable Home Services');
define('CONTACT_EMAIL', 'support@example.com');
define('TIMEZONE', 'Asia/Kolkata');
define('DEBUG', false);               // true only on your own machine
define('BOOKING_EXPIRY_DAYS', 3);     // pending requests auto-expire after this many days
define('MAX_DOC_BYTES', 1572864);     // 1.5 MB per verification document
