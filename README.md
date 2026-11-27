# Finding Reliable Home Services (PHP + Supabase)

Plain PHP + Supabase (PostgreSQL) + HTML/CSS/JS. No Composer, no npm, no CDN. Every file sits in ONE folder (no sub-folders).

## Requirements
PHP 7.4 or newer (8.x fine) with extensions pdo_pgsql, mbstring, fileinfo. Apache 2.4 (XAMPP works). A Supabase project (already set in config.php).
XAMPP: open php.ini (Apache > Config > PHP) and remove the leading `;` from `extension=pdo_pgsql` and `extension=pgsql`, then restart Apache.

## Setup (3 steps)
1. Open `config.php` and set `DB_PASS` to your Supabase database password
   (Supabase Dashboard > Project Settings > Database > Database password, or "Reset database password").
   The project URL and publishable key are already filled in.
2. Open `install.php` in the browser. Fill the form (admin account, city, localities). Tick demo data to try the site.
   (Alternative: paste `schema.sql` into Supabase > SQL Editor > Run, then still run the installer to create the admin.)
3. DELETE `install.php`. Log in at `login.php` as the admin you created.

Local XAMPP: copy the folder into `htdocs/homeservices` and open `http://localhost/homeservices/install.php`.
Shared hosting: upload all files to `public_html`, use HTTPS, keep DEBUG false.

## If the database connection fails
The direct Supabase host is IPv6 only. If your PC or host has no IPv6, use the Session pooler:
Supabase Dashboard > Connect > Session pooler, then in config.php set DB_HOST (aws-0-<region>.pooler.supabase.com), DB_PORT 5432
and DB_USER (postgres.ajkmrwukozvyxslhaxnn). Set DEBUG to true temporarily to see the exact error.

## How Supabase is used (and why it is safe)
The PHP server talks to the Supabase Postgres database directly with the database password. The publishable key is NOT used for
queries. `schema.sql` turns on Row Level Security on every table with no policies, so nobody can read or write your data through
Supabase's public REST API using that key (users' password hashes and uploaded ID documents stay private).
Never put the database password or a secret / service_role key in any browser-side file.

## What is protected
`.htaccess` blocks web access to `config.php`, `inc_*.php`, `schema.sql` and README.md (needs Apache with AllowOverride enabled).
If you use Nginx, add equivalent deny rules yourself or those files are exposed.

## Roles
Customer: search, filter, compare 2-4 providers, request bookings, cancel, review completed jobs, file complaints.
Provider: profile, services and price ranges, availability, ID/document upload, accept/reject/start/complete requests.
Admin: approve/reject documents (ID proof approval = "verified"), suspend providers, manage users, services, locations, bookings, reviews, complaints.

## Test checklist (run all before demo)
1. Register customer, log in, log out. 2. Register provider, add services, upload an ID (PDF/JPG/PNG).
3. As admin approve the ID: provider appears in search. 4. Reject a different test provider's document: they stay hidden.
5. Search by service, locality name and PIN code. 6. Select 2-3 providers and compare.
7. Customer requests booking; duplicate request is blocked. 8. Provider accepts, starts, completes.
9. Customer reviews once; second attempt is blocked. 10. Customer files a complaint; admin changes its status.
11. Logged-out user opening `admin.php` is sent to login; customer opening it gets 403.
12. Five wrong passwords lock that email for 15 minutes.

## Known limitations (be honest in your viva)
- "Verified" means an admin looked at an ID document. It is not a background check.
- No payments, chat, maps or email/SMS. Alerts are in-site only.
- Documents are stored in the database as base64 text (simple deploy, not ideal at scale; Supabase Storage would be the upgrade).
- Booking expiry runs when pages load, not by a scheduled job.
- Not penetration-tested. Use HTTPS and regular backups before real use.

## Deploy with Docker (Render, Railway, any Docker host)
A `Dockerfile` is included. Push these files to a GitHub repo (files at the repo root), create a Web Service from it on Render
(Runtime: Docker) and add environment variables: DB_PASS (your Supabase database password), and, because these hosts usually
have no IPv6, DB_HOST (aws-0-<region>.pooler.supabase.com), DB_PORT (5432) and DB_USER (postgres.ajkmrwukozvyxslhaxnn)
from Supabase > Connect > Session pooler. Then open /install.php on your new link, create the admin and delete install.php
(delete it from the repo and redeploy).
