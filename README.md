# BioLoop (PHP + MySQL + AJAX, separate HTML/CSS/JS)

Structure, database design and login follow **BIOFUEL - Kate**. The donor and operator portals from
the dashboards project were rebuilt on top of it.

## Set up (XAMPP / Laragon)
1. Copy the `bioloop` folder into `htdocs` (XAMPP) or `www` (Laragon). Start Apache and MySQL.
2. phpMyAdmin > Import, **on a fresh database, in this order**:
   `schema.sql`, `auth.sql`, `portal.sql`, `seed_admin.sql`, `seed.sql`, `seed_portal.sql`, then `donor_rewards_admin.sql` (all in `database/`).
   - Already installed? Just import `donor_rewards_admin.sql` on your existing `bioloop` database. It is safe to re-run.
   - If you already imported the old `bioloop_login.sql`, drop the `bioloop` database first (its tables differ).
   - `seed.sql` wipes bins and deposits and is for the first install only.
3. Open http://localhost/bioloop/ (database settings are in `config/config.php`).

## Test accounts (development only, change or delete before real use)
| Role | Email | Affiliation | Password |
|---|---|---|---|
| Donor | donor@bioloop.test | Restaurant A | Donor-Loop-2026 |
| Donor | donor2@bioloop.test | Restaurant B | Donor-Loop-2026 |
| Donor | donor3@bioloop.test | NU Canteen | Donor-Loop-2026 |
| Operator | operator@bioloop.test | (none) | Operator-Loop-2026 |
| Admin | maria.reyes@bioloop.test | Data Team | mPnC-wy8X-HMN4-Gci8 |

Account tools: `php scripts/accounts.php` (add, list, reset, requests, approve, reject).

## See the live points
Open the donor in one browser and the operator in another (or a private window, since one browser
holds one login). Donor: *Scan bin QR* > *Record deposit*. Operator: *Deposits to verify* > *Review* >
*Verify and credit*. The donor's points, notifications, history and leaderboard update within about 3 seconds.

## Where things are
- Pages (HTML, with a PHP login check on top): `login.php`, `donor/`, `operator/`, `admin/`
- Styles: `assets/css/` (`auth.css`, `portal.css`, `admin-base.css`, `dashboard.css`, `bin-monitoring.css`)
- AJAX scripts: `assets/js/` (`portal.js` holds the shared AJAX and refresh code)
- AJAX endpoints (JSON): `api/`, `api/donor/`, `api/operator/`
- Database and login logic: `includes/`, `config/config.php`, `database/`

## How "real time" works
Open pages ask the server again every `LIVE_REFRESH_MS` (3 s) and redraw only what changed. Refreshing
pauses while the tab is hidden and does not count as activity for the 2-hour idle logout.

## Admin: Donor Reward System (`admin/donor-rewards.php`)
Everything here shares the same tables as the donor and operator portals, and open pages refresh every 3 s, so changes show on both sides without reloading.
- Summary cards, **Top Donors** ranking (Week / Month / All time, search) with Bronze / Silver / Gold tiers.
- **Rewards Catalog**: add, edit, enable / disable, set stock, delete (only if never redeemed). Donors see changes at once.
- **Points rule**: edit points per liter and the tier thresholds. The operator's *Verify and credit* uses the new rate.
- **Redemptions**: every donor redemption appears here; mark it *Claimed* or *Cancel* it (points and stock go back, donor is notified).
- **Adjust points** per donor (bonus or correction, with a reason; the donor is notified).
- **Export** CSV of the donor ranking or of all redemptions.
- Endpoints: `api/admin/rewards.php`, `api/admin/reward_action.php`, `api/admin/rewards_export.php`. Logic: `includes/rewards_admin.php`, `includes/rewards.php`.

## Flow of a deposit
`donor_deposit` (pending) > operator verifies > row in `deposit` + bin volume goes up + `point_ledger`
credit + `notification`. Balance = sum of `point_ledger`. Rate: `POINTS_PER_LITER` (10).

## ESP32
- Level sensor (`sensors/sensors.ino`): set `ESP32_SENSOR_IP` in `config/config.php`. While a live page is
  open, the server reads the sensor and updates `ESP32_BIN_ID`. Readings overwrite that bin's volume,
  including after verifications and pickups. PHP must be on the same network as the board.
- Camera (`esp32/`): unchanged, still uses `python receiver.py`.

## Not built / different from before
- Admin pickup requests are still switched off, as in Kate's version (`PICKUP_WRITES_ENABLED`).
- Adviser pages, the other admin modules and Operator "Testing Records" are still "coming soon".
- SMS alerts: the preference is saved but nothing is sent.
- Following Kate's structure, there is no admin 2-step code, no "Keep me signed in", and accounts
  have no phone or address fields.
