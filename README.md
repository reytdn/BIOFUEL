# BioLoop (PHP + MySQL + AJAX, separate HTML/CSS/JS)

Web platform for collecting used cooking oil (UCO) and tracing it to biodiesel. Roles: admin, operator, donor,
adviser. Plain PHP with JSON endpoints and `fetch`; no framework, no build step.

## Set up (XAMPP / Laragon)
1. Copy the project folder into `htdocs` (XAMPP) or `www` (Laragon) as `bioloop`. Start Apache and MySQL.
   Requires PHP 8.0+ (`pdo_mysql`, `mbstring`) and MySQL 5.7+ / MariaDB 10.2+.
2. phpMyAdmin > Import, **on a fresh database, in this order** (all in `database/`):
   `schema.sql`, `auth.sql`, `portal.sql`, `donor_rewards_admin.sql`, `seed_admin.sql`, `seed.sql`, `seed_portal.sql`, `seed_operator.sql`, `seed_adviser.sql`.
   - **Upgrading from the earlier layout?** The keys changed (see Keys below), so drop the old `bioloop` database and
     import everything again. Existing data is not migrated; the seed files recreate the sample data.
   - **Already have a database from the previous version of this project?** Run `database/migrate_associative.sql` once
     (it turns the many-to-many links into associative tables and keeps your data) instead of re-importing.
   - The schema files are safe to re-run. The `seed*.sql` files are for the first install only.
3. Open http://localhost/bioloop/ (database settings are in `config/config.php`).

## Test accounts (development only, change or delete before real use)
| Role | Email | Affiliation | Password |
|---|---|---|---|
| Admin | maria.reyes@bioloop.test | Data Team | mPnC-wy8X-HMN4-Gci8 |
| Operator | operator@bioloop.test | (none) | Operator-Loop-2026 |
| Operator | operator2@bioloop.test | (none) | Operator-Loop-2026 |
| Operator | operator3@bioloop.test | (none) | Operator-Loop-2026 |
| Adviser | adviser@bioloop.test | Lab Adviser | Adviser-Loop-2026 |
| Donor | donor@bioloop.test | Restaurant A | Donor-Loop-2026 |
| Donor | donor2@bioloop.test | Restaurant B | Donor-Loop-2026 |
| Donor | donor3@bioloop.test | NU Canteen | Donor-Loop-2026 |

Accounts are normally managed in the browser (admin **User Management**, below). The command-line tool is still there
for first-time setup and emergencies: `php scripts/accounts.php` (`add`, `list`, `reset`, `requests`, `approve`,
`reject`, `demo`). On XAMPP for Windows use `C:\xampp\php\php.exe`.
Editing an access request's `status` in phpMyAdmin does not create the account; approve it in User Management.

## See the live points
Open the donor in one browser and the operator in another (or a private window, since one browser holds one login).
1. Donor: *Scan bin QR* > pick a bin > *Confirm scan*. (A donor only scans; the bin measures the oil.)
2. Pretend to be the bin's sensor: `php scripts/simulate_deposit.php --bin=BIN-001 --liters=3.5`
3. Operator: *Deposits to verify* > *Review*. The window lists what the bin detected around the scan; pick the matching
   one and *Verify and credit*.
The donor's points, notifications, history and ranking update within about 3 seconds. The sample data already has one
scan waiting, with two detections to choose from.

## Where things are
- Pages (HTML with a PHP login check on top): `login.php`, `admin/`, `donor/`, `operator/`, `adviser/`
- Styles: `assets/css/`. Scripts: `assets/js/` (`portal.js` and `admin-shell.js` hold the shared code)
- JSON endpoints: `api/`, `api/auth/`, `api/donor/`, `api/operator/`, `api/admin/`, `api/adviser/`
- Logic: `includes/` (`auth.php` login and guards, `accounts.php` IDs and requests, `donor.php`, `operator.php`,
  `rewards.php`, `rewards_admin.php`, `bins.php`, `adviser.php`). Settings: `config/config.php`. SQL: `database/`
- `config/`, `includes/`, `database/` and `scripts/` have an `.htaccess` that blocks direct web access

## Notes
- **Live updates:** open pages poll the server every `LIVE_REFRESH_MS` (3 s) and redraw only what changed. Polling
  pauses while the tab is hidden and does not count as activity for the 2-hour idle logout.
- **Keys:** every table has a numeric surrogate key that foreign keys use (`user_credentials.credential_id`,
  `bin.bin_id`, ...) and, where people need to read it, a unique natural key column that the app shows:
  `bin.bin_code` BIN-001, `pickup_request.pickup_code` PU-26-0001, `batch.batch_code` UCO-26-0001,
  `delivery_order.delivery_code` DEL-26-0001, `donor_deposit.entry_code` DEP-26-000001, and `account_code` in the four
  account tables (ADM-MR26001). The four account tables use `credential_id` as their own primary key (one login = one
  account), so a foreign key to `donor_accounts` can only point at a real donor. In PHP, `$user['id']` is the
  credential_id and `$user['code']` is the account code. APIs and URLs use the readable codes (`?bin_code=BIN-001`).
  The running numbers come from `code_counters` (`includes/codes.php`).
- **Deposit flow:** `deposit` is raw sensor data (bin, volume, time; `donor_id` empty). `donor_deposit` is the donor's QR
  scan (bin and scan time; no volume), pending until an operator matches it with a detected deposit. Verifying links the
  two (`donor_deposit.deposit_id`, `deposit.donor_id`), credits `point_ledger` (liters come from the detected deposit
  x the points rate) and sends a `notification`. It does not change the bin level: the sensor already counted it.
  Bin Monitoring shows a detection's source as the donor's affiliation once verified, "Unverified" before.
  The review window lists detections from `DEPOSIT_MATCH_BEFORE_MIN` before to `DEPOSIT_MATCH_AFTER_MIN` after the scan.
  Balance = sum of `point_ledger`. Rate: editable on the admin Donor Reward page (`POINTS_PER_LITER` is the fallback).
- **Many-to-many links** are associative tables (see `NORMALIZATION.md`): `batch_pickup` (which pickups made a batch, and how many
  litres of each), `batch_stage_log` (when each batch reached each stage, and who moved it), `delivery_bin` and `delivery_batch`
  (what a delivery order carries; one order can carry several bins or several released batches).
- **Pickups:** `pickup_request` is the only pickup table. An operator logging a pickup completes the bin's open request
  (scheduled or en route) or records a new one already collected, and the bin level resets to 0.
- **Bin health** (Optimal / Near capacity / Offline) is calculated in `includes/bins.php`, not stored.
- **Account codes:** `ADM-MR26001` = role prefix + first/last initials + 2-digit year + counter (per role per year).
- **Writes use** prepared statements, CSRF tokens on every POST, and server-side role checks on every page and endpoint.
- **Pickup requests** (`api/pickup_request.php`) accept admins and operators. Only the backend exists; there is no
  operator or admin screen for it yet, and writes stay off while `PICKUP_WRITES_ENABLED` is false. The requester is
  `pickup_request.pickup_requester_id` (references `user_credentials`).

## Admin: User Management (`admin/user-management.php`)
Opened from **Manage Users** at the bottom of the admin menu (a badge shows how many requests are waiting). Tabs:
- **Access requests:** approve or reject pending requests. Approving creates the credentials and the role account in one
  transaction and keeps the password the person chose.
- **Password requests:** people who used "Forgot password?". *Reset password* makes a one-time temporary password,
  shown once, to hand over in person. *Dismiss* closes the request without changing anything.
- **Accounts:** search by name, email or ID; filter by role or status (active, inactive, locked, must change password).
  *Manage* edits name, suffix, affiliation and email, unlocks, resets the password, and deactivates or reactivates.
  *+ Add account* creates any role with a temporary password.
- **Activity:** history of every action above (`account_events`).

Rules: you cannot deactivate yourself or the last active admin, and you reset your own password through *Change
password*. Account IDs and roles never change. Endpoints: `api/admin/users.php` (state, polled), `api/admin/user_action.php`
(POST actions). Logic: `includes/user_admin.php`.

**Passwords:** a reset sets `must_change_password`. At the next sign-in the person is sent to `change-password.php`
before anything else. Any password reset or change also raises `session_version`, which signs the account out of every
other device. Everyone can change their own password at `change-password.php` (admin account menu, donor and operator
account pages); it asks for the current password and counts wrong attempts toward the normal lockout.

## Admin: Donor Reward System (`admin/donor-rewards.php`)
Top donors with tiers, rewards catalog, points rule, redemptions (mark Claimed or Cancel), point adjustments and CSV
export. Shares tables with the donor and operator portals, so changes show on both sides without a reload.
Endpoints: `api/admin/rewards.php`, `reward_action.php`, `rewards_export.php`. Logic: `includes/rewards_admin.php`.

## Hardware (maintained separately)
The level sensor (`sensors/`) and camera upload (`esp32/`, see `esp32/CAMERA_SETUP.md`) are handled by the hardware
developers and are not needed to run the app. The app uses no hardware by default; the optional live level feed is
off while `ESP32_SENSOR_IP` in `config/config.php` is empty. When the sensor integration is built it should write the
same thing `scripts/simulate_deposit.php` does: one `deposit` row per detected pour (no donor), plus the bin's level.

## Database design
The schema is normalized (1NF to 3NF): see **NORMALIZATION.md** for what changed, what was kept on purpose and why.
Lookup tables: `batch_stage`, `ledger_entry_type`, `recipient`. Test measurements are split into `feedstock_test`, `b100_test`, `blend_test`.

## Operator portal pages (`operator/`)
Dashboard, **Bin Monitoring** (select a bin, log a pickup with the weighed kg, set Active / Full / Maintenance / Offline),
**Pickup history**, **Batch Records** (+ batch detail; New batch takes the collected oil of the bins you tick),
**Testing Records** (+ test detail; feedstock, B100 and blend tests, screened by the rules in `includes/tests.php`),
**Logistics** (+ order detail; inbound = bin to hub, outbound = a Released batch to a pilot recipient),
**Notifications**, **My activity log** and **Help and guides**. Writes go through `api/operator/action.php`; the logic is in
`includes/operator.php`, `includes/tests.php` and `includes/operator_portal.php`. Settings (`OPERATOR_CAN_RELEASE`, `PILOT_RECIPIENTS`,
test limits) are at the bottom of `config/config.php` (recipients are rows of the `recipient` table).
- A batch reaching **FFA screening** creates a pending feedstock test; it cannot leave that stage until the FFA is entered, or at all if quarantined.
- With `OPERATOR_CAN_RELEASE = false` an operator cannot move a batch from QC and blending to Released (the Admin does that; the admin screen is not built yet).
- **Upgrading?** These pages add columns and tables, so drop the `bioloop` database and import everything again.

## Adviser: Dashboard (`adviser/dashboard.php`)
Read-only home for advisers (`login.php?role=adviser`): totals, batch review overview, recently failed tests, recent
activity and the test passing rate (grouped *By Category* or *By Blend*, over 7, 30, 90 or 365 days). It uses the admin
top bar styling with a pill navigation (`includes/adviser_shell.php`, behaviour from `assets/js/admin-shell.js`).
Endpoint: `api/adviser/dashboard.php?group=category|blend&days=30` (advisers only, polled like the other portals).
**It still shows empty states: the testing tables (`test_result`, `feedstock_test`, `b100_test`, `blend_test`) now exist but `adviser_dashboard()` is not wired to them yet.** All the data comes from one function,
`adviser_dashboard()` in `includes/adviser.php`: fill in the `TODO(testing tables)` spots and keep the row shapes
documented above that function, and the page draws the rest. Testing Records, Batch History, Reports, the filter,
*Review* and the notification bell are not built yet and show "Coming soon".

## Admin: Logistics Operations (`admin/logistics.php`)
Opened from **Logistics Operations** in the admin menu. It uses the same `delivery_order` rows as the operator **Logistics** page,
so an order created or moved along by either role shows up for both within a few seconds (and in the operators' Notifications).
The admin can create inbound and outbound orders, move them scheduled > in transit > delivered (outbound: recipient confirmed),
export the list, and give the **final release** of batches that finished QC and blending (outbound orders need a Released batch).
Endpoints: `api/admin/logistics.php` (state, polled), `api/admin/logistics_action.php` (POST). Logic: `includes/logistics_admin.php`
and the shared functions in `includes/operator.php`.

## Not built yet
- Adviser pages other than the dashboard (Testing Records, Batch History, Reports) and the other admin modules (Testing Records, Analytics, Reports, Accounts and Finances)
- Operator Testing Records tab
- Pickup request screens for admins and operators (the endpoint is ready but switched off, `PICKUP_WRITES_ENABLED`)
- SMS alerts: the preference is saved but nothing is sent
- Predicted feedstock parameters are placeholders (`includes/predictions.php`)
- No admin 2-step code, no "Keep me signed in", no phone or address fields on accounts, no email sending
  (password requests are handled by an admin in User Management)
