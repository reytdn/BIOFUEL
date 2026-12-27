# Database normalization (BioLoop)

Goal: every fact is stored in one place, so it cannot disagree with itself (no update, insert or delete anomalies).
The schema was checked table by table against 1NF, 2NF and 3NF. Import order is unchanged:
`schema`, `auth`, `portal`, `donor_rewards_admin`, `seed_admin`, `seed`, `seed_portal`, `seed_operator`, `seed_adviser`, `seed_testing`, `migrate_map`.
**Drop the `bioloop` database and import everything again** (tables and columns changed).

## What changed

| # | Problem found | Normal form | Fix |
|---|---|---|---|
| 1 | `deposit.donor_id` repeated who poured a deposit, which `donor_deposit.deposit_id` already says | 3NF (duplicate dependency) | Column dropped. The donor of a deposit is the `donor_deposit` row that points at it. |
| 2 | `donor_deposit.points` repeated the amount already in `point_ledger.delta` | 3NF | Column dropped. Points are read from the ledger row whose `reference` is the entry code. |
| 3 | `point_ledger` kind (deposit / redeem / refund / adjustment) was guessed from the look of `reference` (`REF-%`) | 1NF (a value carrying hidden meaning) | New lookup `ledger_entry_type(type_id, type_name, counts_as_earned)`, `point_ledger.type_id` FK. "Earned" is a flag, not a string test. |
| 4 | `batch.ffa_pct` repeated the FFA of the feedstock test | 3NF | Column dropped. FFA is a `test_record` row like any other result. |
| 5 | Stage names lived in PHP (`BATCH_STAGES`), `batch.stage` was a bare number | Lookup missing | New `batch_stage(stage_no, stage_name)` with 3 rows (Intake, Processing, Release), `batch.stage` is an FK. Pages read the names from the table. |
| 6 | Delivery `destination` was free text, approved recipients were a PHP constant | Repeating text, no integrity | New `recipient(recipient_id, name, type hub/pilot, is_active)`, `delivery_order.recipient_id` FK. Add or switch off a recipient with SQL, no code change. |
| 7 | `pickup_request.pickup_collected_weight` was stored next to the volume it is calculated from | 3NF | Now a generated column (volume x 0.915), like the other weight columns. |
| 8 | `test_result` had 8 measurement columns, most NULL for any one test | Sparse columns, mixed facts | Replaced by `test_record`: one row = one parameter, one value, one limit (`test_unit`, `test_limit`, `limit_type`). Pass/fail is derived, never stored. Comments are their own table, `test_remark`. |
| 9 | `batch.liters` repeated the sum of the batch's `batch_source` rows | 3NF (derived value) | Column dropped. View `v_batch` adds it up. |
| 10 | `batch_source` had a spare surrogate `id` beside its real key | Consistency | Primary key is now `(batch_id, pickup_id)`. |

## Many-to-many links are associative entities

Wherever two things can each have many of the other, the link is its own table with a composite primary key made of the two
foreign keys, plus the facts that belong to the pair (not to either side alone).

| Link | Associative table | Key | Facts about the pair |
|---|---|---|---|
| batch <-> pickup (a batch can be made from several pickups; one pickup can feed several batches) | `batch_source` | `(batch_id, pickup_id)` | `liters` taken from that pickup. The oil a pickup has left is derived (view `v_pickup_remaining`), never stored; source bins are the bins of the pickups (view `v_batch_source`) |
| batch <-> stage (a batch passes many stages; a stage holds many batches) | `batch_stage_log` | `(batch_id, stage_no)` | `entered_at`, `entered_by` |
| delivery order <-> batch (an order delivers several released batches to a pilot recipient) | `delivery_batch` | `(delivery_id, batch_id)` | `liters` of that batch |
| operator <-> team notification (every operator reads every alert) | `team_notification_read` | `(notification_id, operator_id)` | `read_at` |

What this removed (all were the same fact stored twice, or a many-to-many squeezed into one column):
- `batch_source` (litres per bin) repeated the litres of the pickups. Source bins are now found through the pickups (view `v_batch_source`).
- `pickup_request.pickup_batch_id` pointed a pickup at one batch only. Replaced by `batch_source`.
- `delivery_order.bin_id` / `batch_id` were an "exactly one is filled" pair of columns. Replaced by `delivery_batch`. Delivery orders are now only for released batches going to pilot recipients: collecting oil from a bin is a pickup, so `delivery_bin`, `delivery_order.order_type` and the hub recipient were removed.
- `delivery_order.liters` repeated the litres of the order's lines. It is now their sum (view `v_delivery_total`).
- `batch.stage` is kept as the batch's *current* stage (it is what the pages read and lock); the history is `batch_stage_log`.

Existing database: run `database/migrate_associative.sql` once instead of re-importing. It copies the old links into the new tables. Then run `database/migrate_testing.sql` (3 stages, `batch_source`, `test_record`, `test_remark`), then `database/migrate_normalize.sql`. If `migrate_testing.sql` was already applied, run only `migrate_normalize.sql`.

## Kept on purpose
- **`admin_accounts`, `operator_accounts`, `adviser_accounts`, `donor_accounts`**: same columns, but each is its own table so a foreign key
  (a deposit, a claim, a batch) can only point at an account of the right role. Merging them would drop that guarantee. They are in
  3NF; if you prefer one `user_account` table, say so and the role check moves into the application.
- **`reward_claim.reward_name` and `cost`**: a record of the reward at the time of the claim, so a later rename or price change does not rewrite history.
- **`test_record.test_limit`**: kept on the record because the user can override the standard's limit for one test.
- **`bin.bin_current_*`** and **generated `*_weight` columns**: the sensor's current reading, and values calculated by the database from litres.

## Check it yourself
```sql
-- each deposit belongs to at most one donor entry
SELECT deposit_id, COUNT(*) FROM donor_deposit WHERE deposit_id IS NOT NULL GROUP BY deposit_id HAVING COUNT(*) > 1;   -- 0 rows
-- every ledger row has a known type, every delivery a recipient, every batch a stage
SELECT COUNT(*) FROM point_ledger p LEFT JOIN ledger_entry_type t ON t.type_id = p.type_id WHERE t.type_id IS NULL;      -- 0
-- the donor's balance and earned points come only from the ledger
SELECT donor_name, balance, earned, tier FROM v_donor_rewards;
```

## Admin Testing Records (`migrate_admin_testing.sql`)

| Problem | Normal form | Fix |
|---|---|---|
| `test_record.test_category` depended on the parameter, not on the record | 3NF | `test_parameter(parameter_id, category, parameter_name)` |
| Parameter and standard names were free text repeated on every record | update anomaly | `parameter_id`, `standard_id` foreign keys |
| A standard limits many parameters, a parameter is limited by many standards | many-to-many | associative `standard_parameter(standard_id, parameter_id)` |
| A batch uses many reagents, a reagent is used by many batches | many-to-many | associative `batch_reagent(batch_id, step, reagent_id)` |
| Lab technician names | repeating text | `lab_tester` |

Not stored because they can be worked out: batch source (from pickups), starting kg (litres x 0.915), conversion %, Released / Pending clearance,
initial FFA and moisture (the latest feedstock test). `test_record.test_limit`, `limit_unit` and `test_method` stay on the record on purpose:
a later change in Configuration must not rewrite past results.

## Relationships and associative entities (current schema)

Every many-to-many relationship is resolved by its own table. No direct many-to-many and no list-in-a-column remains.

| Many-to-many | Associative entity | Primary key | Facts about the pair |
|---|---|---|---|
| batch - pickup | `batch_source` | `batch_id, pickup_id` | `liters` |
| batch - stage | `batch_stage_log` | `batch_id, stage_no` | `entered_at`, `entered_by` |
| delivery order - batch | `delivery_batch` | `delivery_id, batch_id` | `liters` |
| standard - test parameter | `standard_parameter` | `standard_id, parameter_id` | limit, unit, method |
| batch processing step - reagent | `batch_reagent` | `batch_id, step, reagent_id` | `amount` |
| team notification - operator | `team_notification_read` | `notification_id, operator_id` | `read_at` |
| donor - reward | `reward_claim` | `claim_id` (a donor can claim the same reward again) | cost and name at the time, status |
| donor - bin | `donor_deposit` | `entry_id` (a donor can use the same bin again) | time, status, matched deposit |

One-to-many links (for example affiliation to accounts, location to bins) are plain foreign keys and need no extra table.

## Sign-up and login tables (`migrate_signup_verify.sql`, `migrate_relations.sql`)

| Item | Normal form | Design |
|---|---|---|
| `access_requests.access_level` repeated `affiliation.access_level` | 3NF (transitive dependency) | Column dropped; read through `affiliation_id`. |
| `reward.updated_by`, `app_setting.updated_by` had no constraint | referential integrity | Foreign keys to `user_credentials`. |
| Donor type (Individual, School, Restaurant, Stall) | 3NF | `affiliation.category`: a fact about the affiliation, not repeated on each donor. |
| Contact number | 1NF | `donor_accounts.contact_number`, one value. |
| Login code | 1:1 with the account | `login_codes`, hash only, removed once used. |

`access_requests` keeps the name and email as typed: it is the history of what was asked, separate from the account created from it.
