# BioLoop (PHP + MySQL + AJAX, separate HTML/CSS/JS)

Web platform for collecting used cooking oil (UCO) and tracing it to biodiesel. Roles: admin, operator, donor,
adviser. Plain PHP with JSON endpoints and `fetch`; no framework, no build step.

## Database setup (start here)
- **New setup:** phpMyAdmin > Import > `database/bioloop_full.sql`. That one file has every table and the sample data. **It deletes an existing `bioloop` database.**
- **Keep your existing data:** import `migrate_signup_verify.sql`, then `migrate_relations.sql` (safe to re-run).
- **Check the connection:** `php scripts/check_db.php`. Different MySQL user, password or port: copy `config/db.example.php` to `config/db.local.php`.
- The longer step-by-step import list further down is only needed if you are changing the individual SQL files.

## Sign-up, email code and Testing Records design (newest change)
- **Run `database/migrate_signup_verify.sql` LAST** (once on your existing database; after `migrate_admin_testing.sql` on a fresh install). Login fails until it is imported.
- **Email:** copy `config/mail.example.php` to `config/mail.local.php` and fill in an SMTP account (Gmail needs an App password). Until then, with `APP_DEBUG` on, emails and codes are written to `storage/mail-outbox.php`.
- **Donor sign-up is for Individuals only** (contact number required). Schools, restaurants and stalls are added by an admin, who can also type a new one. Individuals choose "Individual" as affiliation when logging in.
- **First login** of an account approved or added from now on asks for a 6-digit emailed code (3 minutes, 5 tries, resend after 60 s; settings in `config/config.php`). Existing accounts are not asked.
- Admin Testing Records now looks like the other admin pages (same header, summary cards, tabs, buttons and table).

## Admin Testing Records 
Records, Batches, Configuration and Activity Log tabs (`admin/testing-records.php`).
- **Run `database/migrate_admin_testing.sql` LAST** (after `migrate_map.sql` on a fresh install, or once on your existing database; back up first; safe to re-run).
  `seed_testing.sql` can only be run BEFORE it, because it writes the old `test_record` columns.
- **Many-to-many:** `standard_parameter` (standard <-> parameter, with limit and method) and `batch_reagent` (batch step <-> reagent, with amount).
- `test_record` now stores `parameter_id`, `standard_id`, `tester_id`; read it through the view `v_test_record`.
- `audit_log` (replaces `test_record_history`) feeds Version History and the Activity Log.
- Clearance: Released = stage Release; On Hold / Rejected = a `batch_decision` row; Pending = neither. Held or rejected batches cannot advance or be released.
- Lab reports are saved in `uploads/lab/` (must be writable by PHP). Logic: `includes/testing_admin.php`; endpoints `api/admin/testing_*.php`.

## Changes since BIOFUEL-Rey (read this first if you are merging or continuing from Rey's version)

Everything below was changed or added on top of `BIOFUEL-Rey`. Rey's operator and admin pages, accounts, donor side and hardware code are
otherwise unchanged. To move an existing Rey database forward run `portal.sql`, then `database/migrate_testing.sql` and `database/migrate_normalize.sql` (idempotent, back up first).
A fresh install uses the import order in "Set up".

### 1. Database
- **Batch stages: 7 -> 3.** `batch_stage` now has Intake (0), Processing (1), Release (2). `batch_stage_log` is remapped by the migration.
  `batch.ffa_pct` is removed (FFA is now just a test record). `batch.created_by` references `user_credentials` (operator or admin),
  constraint `fk_batch_creator`.
- **`batch_source` replaces `batch_pickup`:** many-to-many batch <-> pickup with `liters` (oil taken from that pickup). `v_batch_source` gives the
  source bins (the bins of those pickups) and `v_pickup_remaining` gives collected / used / remaining litres per pickup. A pickup can feed
  several batches and a batch can come from several pickups, but the litres taken from a pickup can never exceed what it collected
  (checked in `create_batch()` under `SELECT ... FOR UPDATE`).
- **`test_record` replaces Rey's `test_result` / `feedstock_test` / `b100_test` / `blend_test`** (and the views `v_test_detail`, `v_batch_ffa`).
  One row per test: batch, category (Feedstock / Biodiesel / Engine / Emissions), blend, parameter, result, limit, `limit_type` (max or min),
  method, standard, who recorded it. **Pass/fail is never stored**: `test_status_sql()` in `includes/testing.php` works it out. FK names are
  `fk_trec_batch` / `fk_trec_creator` (InnoDB constraint names are database-wide, `fk_test_batch` clashed with the old table).
  Rey's old test results are NOT carried over by the migration.
- **`test_remark`** (new): the comments on a test record (`test_id`, `author_id`, `body`, `created_at`). Remarks are immutable.
- **Deliveries are outbound only.** A delivery order takes Released batches to a pilot recipient. Removed: `delivery_bin`, `delivery_order.order_type`
  (there is no "inbound" delivery any more: collecting from a bin is a pickup), the "Processing hub" recipient and `recipient.recipient_type`.
  `delivery_batch` and `v_delivery_total` stay.
- **`pickup_request`:** `pickup_status` is now `scheduled | en_route | collected | cancelled` (`missed` is gone). **"Late" is not stored**: an open
  pickup whose `pickup_scheduled_time` has passed is late, worked out in `pickup_requests()` (see `includes/operator_portal.php`). The unused
  `pickup_delivered_time` column is dropped. Timeline: requested -> planned for -> en route -> collected (columns documented in `portal.sql`).
- **New files:** `database/migrate_testing.sql` (the upgrade above), `database/seed_testing.sql` (14 sample test records, 12 remarks from the
  operator and adviser only). `seed_operator.sql` and `seed_portal.sql` were rewritten for the new model (3 batches at Intake, pickups with
  distinct timestamps incl. one late, one en route and one collected late, no sample delivery because nothing is Released).
  `NORMALIZATION.md` is updated to match.

### 2. Adviser role (new)
- Account `adviser@bioloop.test` ("Lab Adviser" affiliation, see Test accounts), `database/seed_adviser.sql`.
- `adviser/dashboard.php` (+ `api/adviser/dashboard.php`, `includes/adviser.php`, `assets/js/adviser-dashboard.js`, `adviser-dashboard.css`): failed tests,
  batches to review, recent activity, all from real data.
- `adviser/testing-records.php` (+ `api/adviser/testing_records.php`, `adviser-testing.js/css`): read-only list of every test record with its remarks;
  the adviser can add remarks (`api/adviser/remark.php`). The adviser oversees the lab work and gives instructions. The operator records the tests.
- `includes/adviser_shell.php` / `adviser-base.css`: the adviser and admin shells use the operator-style recycle logo (`.brand-dot`) and the sliding pill nav.
  The "BioLoop" text itself is unchanged.

### 3. Testing (operator + shared)
- `includes/testing.php` (new): categories, limits, `test_status_sql()`, `testing_records()`, `create_test_record()`, `add_test_remark()`, `failing_tests()`.
  Rey's `includes/tests.php` is removed (nothing else used it).
- Operator: `operator/testing-records.php` (list, filters, **New result**), `operator/test.php` (detail + remarks thread + remark form), `operator/batch.php`
  and `batch-records.php` (test counts, linked pickups with litres). The operator test gate before advancing a batch is removed (`BATCH_REQUIRED_TESTS = 11`
  is only a placeholder for the adviser's "tests done" count). Admin release (Processing -> Release) is unchanged (`OPERATOR_CAN_RELEASE = false`).
- Who comments: the adviser and operator. An admin account is technically allowed to comment, for system testing only, and the sample data has no admin remarks.

### 4. Batches
- **New Batch window** (`assets/js/operator-dashboard.js`, `operator-pages.js`, `new_batch_form_data()` in `operator_portal.php`): read-only Batch ID, Date Converted,
  one or more Linked Pickup rows each with its litres (defaults to what that pickup has left), read-only Starting UCO = the total, Cancel / Create Batch.
  `create_batch(operatorId, date, sources[])` in `includes/operator.php` validates and writes `batch_source`.
- Batches start at Intake only, and only from collected pickups that still have oil left.

### 5. Logistics (operator `operator/logistics.php`, admin `admin/logistics.php`)
- One page with a **Pickups / Deliveries toggle** (operator: `?view=pickups|deliveries`; admin: client-side). Pickups is the default.
- **Pickups view:** every pickup request with requested / planned for / collected times, litres, batch and status; stats Open / Collected / Late; filters
  All / Open / Late / Collected / Cancelled.
- **Request pickup** now works (the `PICKUP_WRITES_ENABLED` / `PICKUP_SUBMIT_ENABLED` switches are removed). `api/pickup_request.php` creates a `scheduled` request (one open
  request per bin) and notifies the team. Admin and operator use the same prompt (bin, priority, preferred time, instructions), on Logistics and on Bin Monitoring.
- **Pickup actions** (`update_pickup()` in `includes/operator.php`, endpoints `pickup_enroute` / `pickup_reschedule` / `pickup_cancel` in `api/operator/action.php` and
  `api/admin/logistics_action.php`): En route, Reschedule, Cancel for both roles, Log pickup on the row (operators only; `log_pickup(..., $pickupCode)` completes that
  exact request). A late pickup stays open: it can go en route, be collected (shown Collected + Late), rescheduled (no longer late) or cancelled.
- **Deliveries view:** only Released batches, only to pilot recipients; filters by status. `create_delivery($userId, $reference, $destination, $date)` no longer takes a type.
  The order detail page (`operator/order.php`) shows batches only.
- Other touched pages: `operator/help.php` text, `admin/dashboard.php` card text, `operator/dashboard.php` links (`logistics.php?view=deliveries`), `seg_links()` in
  `includes/operator_ui.php` can carry extra query values.

- **Partial pickups:** `log_pickup(..., $pickupCode = '', $emptied = true)`. The Log pickup window has "Bin emptied completely" (ticked by default; it unticks itself if the weight entered is less than the bin holds).
  Ticked: the bin level goes to 0 as before. Unticked: only the collected litres leave and the rest stays in the bin (a partial pickup cannot take more than the bin holds).
  Requesting, rescheduling or cancelling a pickup never changes the bin level.

### 6. Where to look when something breaks
- Route names changed: the delivery API actions are `delivery_new` (operator) / `order_new` (admin), both now take `references` / `reference` = batch code(s) and `destination` = pilot recipient name, no `type`.
- Any code of yours that reads `order_type`, `delivery_bin`, `batch_pickup`, `test_result`, `ffa_pct`, `pickup_delivered_time` or the pickup status `missed` must be updated.
- Seed files other than `seed_testing.sql` are not re-runnable on a database that already has the sample data.

## Set up (XAMPP / Laragon)
1. Copy the project folder into `htdocs` (XAMPP) or `www` (Laragon) as `bioloop`. Start Apache and MySQL.
   Requires PHP 8.0+ (`pdo_mysql`, `mbstring`) and MySQL 5.7+ / MariaDB 10.2+.
2. phpMyAdmin > Import, **on a fresh database, in this order** (all in `database/`):
   `schema.sql`, `auth.sql`, `portal.sql`, `donor_rewards_admin.sql`, `seed_admin.sql`, `seed.sql`, `seed_portal.sql`, `seed_operator.sql`, `seed_adviser.sql`, `seed_testing.sql`, `migrate_map.sql`, `migrate_admin_testing.sql`.
   - **Upgrading from the earlier layout?** The keys changed (see Keys below), so drop the old `bioloop` database and
     import everything again. Existing data is not migrated; the seed files recreate the sample data.
   - **Already have a database from the previous version of this project?** Run `database/migrate_associative.sql` once
     (it turns the many-to-many links into associative tables and keeps your data) instead of re-importing.
   - **Database from the previous version (7 batch stages, `batch_pickup`, `test_result`)?** Run `portal.sql`, then `database/migrate_testing.sql`
     once. It moves to 3 stages, `batch_source` (litres kept), `test_record` and `test_remark`. The old FFA, B100 and blend results are not
     carried over (see the header of that file). Back up first.
   - **After any of the upgrades above**, finish with `database/migrate_normalize.sql` (drops `batch.liters` and `batch_source.id`).
   - The schema files are safe to re-run. The `seed*.sql` files are for the first install only (they are not re-runnable on a database that
     already has the sample data). **To get the current sample data on an existing development database:** `DROP DATABASE bioloop;`
     (this deletes everything in it) and import the whole list above again on a fresh one. To keep your data, run the upgrade scripts only:
     it updates the structure but adds no sample rows. `seed_testing.sql` alone can be re-run safely to (re)add the sample test records and remarks.
   - **Maps:** `migrate_map.sql` comes last on a fresh install. Run it **once only**; a second run stops with a duplicate column error.
   - **Keeping an existing database?** Back it up, finish the upgrade steps above, then run `migrate_test_history.sql` and `migrate_map.sql`.
     A fresh install does not need `migrate_test_history.sql`: `portal.sql` already creates that table.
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

## Database design
The schema is normalized (1NF to 3NF): see **NORMALIZATION.md** for what changed, what was kept on purpose and why.
Lookup tables: `batch_stage`, `ledger_entry_type`, `recipient`. A batch has 3 stages (Intake, Processing, Release). Lab results are `test_record` rows, their comments `test_remark` rows (see *Testing records* below).

## Operator portal pages (`operator/`)
Dashboard, **Bin Monitoring** (select a bin, log a pickup with the weighed kg, set Active / Full / Maintenance / Offline),
**Pickup history**, **Batch Records** (+ batch detail; New batch is made from one or more collected pickups, see below),
**Testing Records** (+ test detail with its remarks; *New result* records a lab result on a batch),
**Logistics** (a Pickups / Deliveries toggle on both the operator and admin pages: Pickups tracks every bin collection from request to collected, Deliveries tracks released batches going out; + order detail; a delivery takes Released batches to a pilot recipient; collecting oil from a bin is a pickup, not a delivery),
**Notifications**, **My activity log** and **Help and guides**. Writes go through `api/operator/action.php`; the logic is in
`includes/operator.php`, `includes/testing.php` and `includes/operator_portal.php`. Settings (`OPERATOR_CAN_RELEASE`, `PILOT_RECIPIENTS`)
are at the bottom of `config/config.php` (recipients are rows of the `recipient` table).
- There is no test gate: a batch moves Intake -> Processing without a result. FFA is a test record like any other.
- With `OPERATOR_CAN_RELEASE = false` an operator cannot move a batch from Processing to Release (the Admin does that on **Logistics Operations**).
- **Upgrading?** These pages add columns and tables, so drop the `bioloop` database and import everything again.

## Adviser: Dashboard (`adviser/dashboard.php`)
Read-only home for advisers (`login.php?role=adviser`): totals, batch review overview, recently failed tests, recent
activity and the test passing rate (grouped *By Category* or *By Blend*, over 7, 30, 90 or 365 days). It uses the admin
top bar styling with a pill navigation (`includes/adviser_shell.php`, behaviour from `assets/js/admin-shell.js`).
Endpoint: `api/adviser/dashboard.php?group=category|blend&days=30` (advisers only, polled like the other portals).
**The dashboard is connected to the database.** All its data comes from `adviser_dashboard()` in `includes/adviser.php`:
- Totals: all-time count of test records, passed and failed.
- Batches to review: batches not yet at Release, oldest first (10 at most). Tests done and failing count each batch's
  *current* results, i.e. the latest record of every test (same category, blend and parameter), so a re-test replaces a failed
  attempt. `tests_total` is `BATCH_REQUIRED_TESTS` (11, in `includes/testing.php`), a placeholder until the admin's Testing
  Records Configuration defines the required tests. The status is always *pending*: *on hold* needs a stored decision.
- Recently failed tests (latest 5) and recent activity (tests recorded, grouped per person, batch and day, plus remarks added).
- Passing rate: share of tests passed in the chosen period, per category or blend; empty when nothing was tested.
Batch History, Reports, the filter, *Review* and the notification bell are not built yet and show "Coming soon".

## Testing records
- **Test record** (`test_record`): one parameter result on one batch, `TR-26-00001` style code. Category is Feedstock, Biodiesel,
  Engine or Emissions; `biodiesel_blend` (B5, B10, B20, B100) is empty for feedstock. The limit comes from the standard or is typed
  by the user; `limit_type` says whether it is a `max` or a `min`. **Pass or fail is not stored**: it is worked out from result,
  limit and limit type (`test_status_sql()` in `includes/testing.php`), so use that same expression for any pass count or passing
  rate. `test_parameter` and `test_standard` are plain text until the admin's Testing Records Configuration exists.
  Operators (and admins) record them: operator **Testing Records > New result**.
- **Test remark** (`test_remark`): the comments on a test record: `test_id`, `author_id` (the adviser oversees and instructs, the operator replies from the bench; an admin account may comment too, for system testing only),
  `body` (up to 1000 characters) and `created_at`. Remarks are not edited or deleted.
- **Batch source** (`batch_source`): which pickups a batch was made from and how many litres of each (many-to-many). A batch only
  exists because of pickups: `create_batch()` refuses to make one without at least one. A batch's litres are not stored: view `v_batch` sums its rows.
  The oil a pickup has left is **not stored**: it is `pickup_collected_volume` minus the sum of its `batch_source.liters`
  (view `v_pickup_remaining`), so it drops by itself as batches are made and the pickup row never changes. A batch cannot take more
  than a pickup has left (checked with the pickup rows locked, so two operators cannot take the same oil). Source bins are never stored.
- **Operator New batch form**: next batch ID (read-only), *Date converted* (today or earlier, not before any linked pickup was
  collected; saved as the batch's `created_at`), one or more *collected* pickups that still have oil (*Add another pickup*, up to 10), with the litres taken from each
  (it starts at everything the pickup has left). *Starting UCO* is the total of those litres, in **liters**. The batch and its
  `batch_source` rows are saved together (`create_batch()`).
- **Adviser Testing Records** (`adviser/testing-records.php`): read-only list with filters (batch code, date range, category,
  status), 9 per page, the selected record's details and its remark thread. The Remarks column counts them. Advisers add a remark
  with *Post* (Ctrl+Enter also works; `api/adviser/remark.php`, `add_test_remark()`); an unsent draft is kept per record while the
  page refreshes. Endpoint: `api/adviser/testing_records.php?q=&days=30&category=&status=&page=1`.

## Admin: Logistics Operations (`admin/logistics.php`)
Opened from **Logistics Operations** in the admin menu. It uses the same `delivery_order` rows as the operator **Logistics** page,
so an order created or moved along by either role shows up for both within a few seconds (and in the operators' Notifications).
The admin can create delivery orders for Released batches, move them scheduled > in transit > delivered (recipient confirmed),
export the list, and give the **final release** of batches that finished QC and blending (outbound orders need a Released batch).
Endpoints: `api/admin/logistics.php` (state, polled), `api/admin/logistics_action.php` (POST). Logic: `includes/logistics_admin.php`
and the shared functions in `includes/operator.php`.

## Not built yet
- Adviser pages other than the Dashboard and Testing Records: Batch History and Reports (their nav entries and the "See Batch History" button are placeholders)
- Admin modules still to build: Analytics, Reports, Accounts and Finances
- Pickup requests can be rescheduled, cancelled and marked en route, but there is no automatic "missed" handling: an open pickup past its planned time is just shown as Late until someone acts on it
- SMS alerts: the preference is saved but nothing is sent
- Predicted feedstock parameters are placeholders (`includes/predictions.php`)
- No admin 2-step code, no "Keep me signed in", no phone or address fields on accounts, no email sending
  (password requests are handled by an admin in User Management)


## Adviser Batch History and Reports
`adviser/batch-history.php` and `adviser/reports.php` are read-only. They show what the admin records under
Testing Records > Batches (`batch_profile`, `batch_step`, `batch_reagent`) plus the batch's test results.
No extra SQL file is needed. Logic: `includes/batch_profile.php`.

## Adviser changes re-applied on this version
Rey's version already contains the adviser Batch History, Reports and the reworked admin Testing Records, with his own `batch_profile` / `batch_step` / `batch_reagent` tables (kg). Those were kept. Changes made so that admin, adviser and operator agree:
- **Status:** adviser Batch History now shows the admin's clearance (Pending, On Hold, Released, Rejected) and filters by it, instead of the stage.
- **Three different FFA figures:** *initial FFA* (the oil, test flagged `batch_field = 'ffa'`), *FFA after esterification* (a setting of that step) and *post-lab FFA* (the finished biodiesel, a Biodiesel test flagged `batch_field = 'post_ffa'`). Run `database/migrate_post_ffa.sql` on an existing database (it is already inside `bioloop_full.sql`). The adviser reads both test figures by that flag, the same as the admin's batch form, so renaming a test in Configuration does not break it. **FAME conversion** is a whole percent in both places.
- **Units:** the operator's batch pages and dashboard now show kg like the admin and adviser. (The operator's "Liters taken" box in New Batch is still litres, because it matches the pickup's litres left.)
- **Operators record the process too:** *Record process* on the operator batch page saves appearance, both steps with their reagents, and the biodiesel and glycerol yield (`includes/batch_process.php`, action `batch_process`). It writes the same tables as the admin's Edit Batch and leaves a version in the admin's history ("Process recorded by the operator"). Closed once the batch is Released.
- **Operator batch page** shows the On Hold / Rejected flag and hides the move-forward button while the Admin holds the batch.
- **Icon:** "open full report" uses `#i-popout` (`#i-external` has no image).
- **Sample data:** `database/seed_batch_profile.sql` (also appended to `bioloop_full.sql`) fills in process steps and yields for UCO-26-0001 and UCO-26-0002.
