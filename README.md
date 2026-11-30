# HostelDesk — Hostel Complaint Management

PHP 8.1+ · MySQL 5.7+/MariaDB · Tailwind CSS (CDN) · Vanilla JS

## Setup
1. Copy this folder into your web root (e.g. `htdocs/hostel-complaints` for XAMPP).
2. Import the database: `mysql -u root -p < schema.sql` (or import `schema.sql` in phpMyAdmin).
3. Edit the DB credentials at the top of `config.php`.
4. Open `http://localhost/hostel-complaints/login.php`.

## Demo accounts (password: `password123`)
| Role     | Email                 |
|----------|-----------------------|
| Admin    | admin@hostel.test     |
| Staff    | staff@hostel.test, it@hostel.test |
| Resident | resident@hostel.test, hina@hostel.test |

## Roles
- **Resident** — registers, files complaints (Water, Wi-Fi, Electricity, Plumbing, Cleaning, Furniture, Other), tracks status, comments, reopens resolved complaints.
- **Staff** — sees complaints assigned to them plus unassigned ones, takes ownership, moves status Pending → In Progress → Resolved (resolving requires a note).
- **Admin** — sees everything, assigns staff, views open-issues-by-type, manages users (create, change role, deactivate).

Every status change, assignment and comment is logged in `complaint_updates` and shown as a timeline on each complaint.

## Files
- `config.php` — DB connection, session, auth, CSRF and UI helpers
- `login.php`, `register.php`, `logout.php` — authentication
- `index.php` — role-aware dashboard with stats and filters
- `new_complaint.php` — file a complaint (residents)
- `complaint.php` — details, history timeline, status/assign/comment/reopen actions
- `users.php` — admin user management
- `partials/` — shared header/footer · `assets/app.js` — UI behaviour
- `schema.sql` — tables + demo data

Security: prepared statements throughout, `password_hash`, CSRF tokens on every form, session ID regeneration on login, role checks on every page and action.
