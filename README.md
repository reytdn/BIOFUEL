# BioLoop (PHP + MySQL + AJAX, separate HTML/CSS/JS)

Web platform for collecting used cooking oil (UCO) and tracing it to biodiesel: bins and pickups, batches, lab testing, deliveries to
pilot recipients, and a points system for donors. Four roles: **donor, operator, adviser, admin**. Plain PHP with JSON endpoints and `fetch`;
no framework, no build step. Requires PHP 8.0+ (`pdo_mysql`, `mbstring`) and MySQL 5.7+ / MariaDB 10.2+.

## 1. Set up (XAMPP / Laragon)
1. Copy the folder into `htdocs` (XAMPP) or `www` (Laragon) as `bioloop`. Start Apache and MySQL.
2. **New setup:** phpMyAdmin > Import > `database/bioloop_full.sql`. One file: every table plus the sample data. **It deletes an existing `bioloop` database.**
3. Open http://localhost/bioloop/. Database settings are in `config/config.php`; for a different MySQL user, password or port copy
   `config/db.example.php` to `config/db.local.php`. Check the connection with `php scripts/check_db.php`.
4. **Email (optional):** copy `config/mail.example.php` to `config/mail.local.php` and fill in an SMTP account (Gmail needs an App password).
   Until then, with `APP_DEBUG` on, emails and login codes are written to `storage/mail-outbox.php`.
5. `uploads/lab/` (lab report files) and `storage/reports/` (generated reports) must be writable by PHP.

**Keeping your existing data instead?** Back up first. Run what your database is missing, in this order: `migrate_testing.sql` then `migrate_normalize.sql`
(only for databases from before the 3-stage batches), `migrate_map.sql` (**once only**), `migrate_admin_testing.sql`, `migrate_signup_verify.sql`, `migrate_relations.sql`, `migrate_post_ffa.sql`, `migrate_reports.sql` (`seed_reports.sql` adds two sample export requests).
All except `migrate_map.sql` are safe to re-run, and each file's header says what it does. `seed_testing.sql` and `seed_batch_profile.sql` can be re-run to restore the sample test records and batch process data.
The other `database/*.sql` files (`schema`, `auth`, `portal`, `donor_rewards_admin`, `seed*`) are the pieces `bioloop_full.sql` was built from; you only need them to change one part.

> If an import stops at an `INSERT INTO bin` line, the file is from before the fix for MySQL's generated weight columns. Use the current `bioloop_full.sql`.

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

## 2. How the pieces fit

### Roles and pages
| Role | Login | What they do |
|---|---|---|
| Donor | `login.php` (affiliation "Individual" etc.) | Scan a bin QR, earn points, redeem rewards, notifications, account. |
| Operator | `login.php?role=operator` | Bin Monitoring, log pickups, verify donor scans, create batches, **record the batch process**, record test results, deliveries. |
| Adviser | `login.php?role=adviser` | Read-only: dashboard, Testing Records (+ remarks), **Batch History**, **Reports**. |
| Admin | `login.php?role=admin` | Everything: Logistics, **Testing Records** (records, batches, configuration, activity log), Reports Generation (`admin/reports.php`), Donor Rewards, User Management. |

Sign-up is for **individual donors** only (contact number required). Schools, restaurants and stalls are added by an admin.
The **first login** of an account approved or added by an admin asks for a 6-digit emailed code (3 minutes, 5 tries, resend after 60 s; settings in `config/config.php`). Older accounts are not asked.

### The life of a batch
1. **Bin** fills (sensor or `scripts/simulate_deposit.php`), a donor scans, an operator verifies the deposit and the donor gets points.
2. **Pickup request** (admin or operator): `scheduled` > `en_route` > `collected`, or `cancelled`. "Late" is not a status: an open pickup past its planned time is late.
   Only operators log the collection. A **partial pickup** ("Bin emptied completely" unticked) leaves the rest in the bin.
3. **Batch** (operator or admin, New Batch): made from one or more collected pickups, with the litres taken from each (`batch_source`). Stages: Intake > Processing > Release.
4. **Process record** (operator *Record process*, or admin Testing Records > Batches > Edit): appearance, esterification (skip it if the oil's FFA is under the limit),
   transesterification, each with catalyst and alcohol amounts, temperature, time, molar ratio, agitation, and settling; then the biodiesel and glycerol yield.
   Both roles write the same tables and every save is a version in the admin's history.
5. **Tests** (`test_record`): anyone with access records a result on a batch; the adviser and operator comment with remarks. Pass or fail is worked out, never stored.
6. **Clearance** (admin only): Pending, On Hold, Rejected, Released. A held or rejected batch cannot advance or be released. Release is the admin's final approval (`OPERATOR_CAN_RELEASE = false`).
7. **Delivery order**: only Released batches, only to pilot recipients: scheduled > in transit > delivered.

### Batch profile (what Batch History and Reports show)
Nothing is typed twice, so the profile is put together by `batch_profile()` in `includes/batch_profile.php`:

| Profile item | Comes from |
|---|---|
| Date collected / converted | the batch's pickups / `batch.created_at` |
| Source, Starting UCO | the pickups' bins; the sum of `batch_source` litres, shown in **kg** |
| Initial FFA | latest test flagged `batch_field = 'ffa'` (Feedstock) |
| Appearance, biodiesel and glycerol yield | `batch_profile` (one row per batch; the admin will configure what it holds) |
| Esterification, Transesterification | `batch_step` (settings) and `batch_reagent` (catalyst and alcohol with amounts) |
| FFA after esterification | a setting of the esterification step |
| Post-lab FFA | latest test flagged `batch_field = 'post_ffa'` (Biodiesel): the FFA left in the finished biodiesel |
| FAME conversion | worked out: biodiesel kg / starting UCO kg, whole percent. Never stored |
| Status | clearance (Pending, On Hold, Released, Rejected), the same as the admin shows |

The three FFA figures are different things. The two test ones are found by the marker in Configuration (`test_parameter.batch_field`), not by name, so renaming a test does not break the pages.

### Units
Bins, pickups and deliveries are stored in **litres**; weights (kg) are calculated with `LITERS_TO_KG = 0.915` (see `config/config.php`). Batch pages and yields use kg.
The one place an operator still types litres is *Liters taken* in New Batch, because it matches each pickup's litres left.

### Database notes
- Surrogate numeric keys everywhere, readable codes for people: `BIN-001`, `PU-26-0001`, `UCO-26-0001`, `TR-26-00001`, `DEL-26-0001`, `DEP-26-000001`, account codes like `ADM-MR26001` (counters in `code_counters`).
- Derived values are never stored: batch litres (`v_batch`), a pickup's remaining oil (`v_pickup_remaining`), test pass/fail, "late", bin health, FAME conversion.
- Many-to-many links are tables of their own: `batch_source`, `batch_stage_log`, `delivery_batch`, `standard_parameter` (standard and parameter, with limit and method), `batch_reagent`.
- `test_record` stores `parameter_id`, `standard_id` and `tester_id`; read it through the view `v_test_record`. `audit_log` feeds the Version History and Activity Log of Testing Records.
- Weights are generated columns (litres x 0.915). Inserts into them must leave them out (MySQL refuses a value).
- See **NORMALIZATION.md** for the design reasoning and `database/*.sql` headers for upgrades.

### Admin Testing Records (`admin/testing-records.php`)
Tabs: **Records** (list, New Record with automatic Pass/Fail and *Override limit*, Edit with a required reason, Version History with *Restore this version*, delete keeps the old values),
**Batches** (edit a batch's process, yields, date, source and clearance; New Batch), **Configuration** (tests, standards, limits and methods), **Activity Log** (every change).
Lab reports can be attached (saved in `uploads/lab/`). The admin can also remark on a record. Logic: `includes/testing_admin.php`; endpoints `api/admin/testing_*.php`.

### Adviser pages
- **Dashboard:** totals, batches to review, failing tests, recent activity, passing rate by category or blend. `adviser_dashboard()` in `includes/adviser.php`.
  *Tests done* uses `BATCH_REQUIRED_TESTS` (a placeholder until Configuration defines the required tests).
- **Testing Records:** every record with filters, 9 per page, the remark thread, and a remark box (Ctrl+Enter posts). The batch ID links to Batch History.
- **Batch History:** batches newest first, filtered by batch ID, date converted, source bin and status. Selecting a row shows its profile; the icon opens the full report.
- **Reports:** one batch's profile, its current test results (filter by category, status, date, remarks) and every remark. Advisers can post remarks, each on one test.

### Logistics (operator `operator/logistics.php`, admin `admin/logistics.php`)
Pickups and Deliveries on both (the admin also has an Overview with the map). Same data, live for both roles. Pickup actions: En route, Reschedule, Cancel; Log pickup (operators).
The map shows bins and recipients (`api/map.php`, `assets/js/ops-map.js`; needs internet for map tiles).

## 3. Where things are
- Pages (HTML with a PHP login check on top): `login.php`, `register.php`, `verify-code.php`, `admin/`, `donor/`, `operator/`, `adviser/`
- Styles `assets/css/`, scripts `assets/js/` (`portal.js` and `admin-shell.js` hold the shared code). Use only icons that `assets/css/icons.css` maps to an image.
- JSON endpoints: `api/` (`auth/`, `donor/`, `operator/`, `admin/`, `adviser/`). Logic: `includes/` (`auth.php`, `accounts.php`, `login_codes.php`, `mailer.php`,
  `operator.php`, `batch_process.php`, `batch_profile.php`, `testing.php`, `testing_admin.php`, `adviser.php`, `rewards*.php`, `bins.php`, ...). SQL: `database/`.
- `config/`, `includes/`, `database/`, `scripts/`, `storage/` block direct web access (`.htaccess`).
- Security: prepared statements, CSRF token on every POST, role checks on every page and endpoint. Test accounts and `APP_DEBUG = true` are for development only.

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
- **Many-to-many links** are associative tables (see `NORMALIZATION.md`): `batch_source` (which pickups made a batch and how many litres of each; the source bins
  are the bins of those pickups), `batch_stage_log` (when each batch reached each stage, and who moved it), `delivery_batch`
  (what a delivery order carries; one order can carry several released batches).
- **Pickups:** `pickup_request` is the only pickup table. An operator logging a pickup completes the bin's open request
  (scheduled or en route) or records a new one already collected, and the bin level resets to 0, unless the operator logs a partial pickup ("Bin emptied completely" unticked): then only the collected litres leave the bin and the rest stays.
  **Status:** `scheduled` > `en_route` > `collected`, or `cancelled` (closed by an admin or operator). "Late" is not a status: an open pickup whose
  planned time has passed is late (worked out from the dates, like pass/fail), and rescheduling it clears that. A late pickup can still go
  en route and be logged as collected (it then shows Collected + Late). Admins and operators can mark en route, reschedule and cancel;
  only operators log the collection (the row's Log pickup completes that exact request).
  A pickup's timestamps read in order: `pickup_requested_at` (asked) > `pickup_scheduled_time` (planned for) > `pickup_enroute_time` (set off) >
  `pickup_collected_time` (bin emptied). A pickup ends there. The oil then goes into a batch, and only a Released batch is ever delivered.
- **Bin health** (Optimal / Near capacity / Offline) is calculated in `includes/bins.php`, not stored.
- **Account codes:** `ADM-MR26001` = role prefix + first/last initials + 2-digit year + counter (per role per year).
- **Writes use** prepared statements, CSRF tokens on every POST, and server-side role checks on every page and endpoint.
- **Pickup requests** (`api/pickup_request.php`) accept admins and operators and create a `scheduled` pickup (one open request per bin).
  Both roles use the same prompt (bin, priority, preferred collection time, instructions) on Logistics > Pickups and on Bin Monitoring.
  The requester is `pickup_request.pickup_requester_id` (references `user_credentials`). An operator then logs the collection (Log pickup),
  which completes the open request.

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

## 4. Not built yet
- Admin modules: Analytics, Accounts and Finances
- Automatic "missed" handling of pickups: an open pickup past its planned time is just shown as Late until someone acts
- SMS alerts: the preference is saved but nothing is sent
- Predicted feedstock parameters are placeholders (`includes/predictions.php`)
- Test required-ness per batch (`BATCH_REQUIRED_TESTS = 11` is a placeholder)
- Seed files other than `seed_testing.sql` and `seed_batch_profile.sql` are for the first install only

## Sales and billing tables (required by Accounts & Finances and Analytics)
Back up first. After the existing database import, run these once, in this order:
1. `database/migrate_analytics.sql` (also adds made-up sample rows; delete that part for real records)
2. `database/migrate_billing.sql`
3. `database/migrate_invoice.sql` (run once only)
