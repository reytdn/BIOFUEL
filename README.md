# BioLoop - Bin Monitoring + accounts (plain PHP, MySQL, HTML/CSS/JS)

All four login pages (donor, admin, operator, adviser) work. Only the admin login leads to real pages
so far (Dashboard and Bin Monitoring); the other roles land on a "coming soon" page.

## Set up (XAMPP / Laragon)
1. Copy the `bioloop` folder into `htdocs` (XAMPP) or `www` (Laragon). Start Apache and MySQL.
2. phpMyAdmin > Import, in this order: `database/schema.sql`, `database/auth.sql`, `database/seed_admin.sql`, `database/seed.sql`.
   (Use a fresh database if the Next.js repo's `bioloop_login.sql` was ever imported as `bioloop`:
   its `access_requests` table has different columns. Change DB_NAME in config/config.php and in the SQL `USE` lines.)
3. Admin login is ready (from seed_admin.sql): maria.reyes@bioloop.test, affiliation Data Team, starting password
   `mPnC-wy8X-HMN4-Gci8`. Change it before real use: `php scripts/accounts.php reset --email=maria.reyes@bioloop.test`
4. Optional test accounts for the other roles (terminal, inside the `bioloop` folder; on XAMPP/Windows use `C:\xampp\php\php.exe`):
   - `php scripts/accounts.php demo` creates operator@, adviser@ and donor@bioloop.test (you choose the shared password)
   - or a specific account: `php scripts/accounts.php add --level=adviser --email=... --first=... --last=... --affiliation="Lab Adviser"`
5. Open http://localhost/bioloop/

## Accounts
- `user_credentials`: email, password hash, access level, lock/last-login info. No names.
- `admin_accounts`, `operator_accounts`, `adviser_accounts`, `donor_accounts`: ID, first/middle/last name, suffix, affiliation.
- `affiliation`: the dropdown choices per role. Add a new restaurant = add a row (donor); nothing else to change.
- IDs: ADM-MR26001 = role + first/last initials + 2-digit year + counter. The counter runs per role per year.
- Operator affiliation is automatic ("Operator"), so its login has no affiliation field.
- Logging in needs email + password + the affiliation chosen on the form to match the account.

## Access requests (donor, operator, adviser)
The "Request access" link on those three login pages saves the form into `access_requests` (status `pending`, password hashed).
The operator form has no affiliation dropdown (it is automatically "Operator"). Admin accounts are never self-requested.
No admin screen yet, so use the terminal:
    php scripts/accounts.php requests              list pending
    php scripts/accounts.php approve 3             creates the credentials + donor account (new ID is printed)
    php scripts/accounts.php reject 3
Changing `status` by hand in phpMyAdmin does not create the account.

"Forgot password?" saves a row in `password_reset_requests`; fix it with
`php scripts/accounts.php reset --email=someone@example.com`.

## Files
- login.php?role=donor|admin|operator|adviser, logout.php, index.php, coming-soon.php
- admin/dashboard.php, admin/bin-monitoring.php, api/*.php (admin-only), api/auth/*.php (public: request access, forgot password)
- includes/admin_shell.php (header, navigation drawer, log out prompt shared by every admin page), includes/bins.php (bin health rules)
- includes/auth.php (sessions, login, lockout, CSRF, page/API guards), includes/accounts.php (IDs, create, approve),
  includes/roles.php (login page text), includes/helpers.php, db.php, predictions.php
- config/config.php (DB, session, ROLE_HOME, suffix list, support email/phone)
- scripts/accounts.php, database/*.sql, assets/css, assets/js
- config/, includes/, database/, scripts/ have an .htaccess that blocks direct web access

## Bin health (Optimal / Near capacity / Offline)
Calculated, not stored, so the `bin` table has no status column for it (includes/bins.php):
- offline -> Offline
- online and 80% full or more -> Near capacity (change BIN_NEAR_CAPACITY_PCT in config/config.php)
- otherwise -> Optimal

## Adding a module page
- New admin page: start it with `$admin = require_admin_page();`, then set `$shellTitle` / `$shellActive` and
  `require __DIR__ . '/../includes/admin_shell.php';` right after `<body>` (copy admin/dashboard.php).
- Link it in the navigation: edit `$navItems` in includes/admin_shell.php (set the link instead of null).
  "Manage Users" sits at the bottom of the drawer (`$navManageUsers`) until its page exists.
- Dashboard cards: edit `$modules` in admin/dashboard.php.
- New admin endpoint: `require_admin_api();` first thing inside `run_api`.

## Turning pickup requests on later
1. config/config.php: PICKUP_WRITES_ENABLED = true
2. assets/js/bin-monitoring.js: PICKUP_SUBMIT_ENABLED = true
