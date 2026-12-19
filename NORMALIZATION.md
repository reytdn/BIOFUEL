# Database normalization (BioLoop)

Goal: every fact is stored in one place, so it cannot disagree with itself (no update, insert or delete anomalies).
The schema was checked table by table against 1NF, 2NF and 3NF. Import order is unchanged:
`schema`, `auth`, `portal`, `donor_rewards_admin`, `seed_admin`, `seed`, `seed_portal`, `seed_operator`, `seed_adviser`.
**Drop the `bioloop` database and import everything again** (tables and columns changed).

## What changed

| # | Problem found | Normal form | Fix |
|---|---|---|---|
| 1 | `deposit.donor_id` repeated who poured a deposit, which `donor_deposit.deposit_id` already says | 3NF (duplicate dependency) | Column dropped. The donor of a deposit is the `donor_deposit` row that points at it. |
| 2 | `donor_deposit.points` repeated the amount already in `point_ledger.delta` | 3NF | Column dropped. Points are read from the ledger row whose `reference` is the entry code. |
| 3 | `point_ledger` kind (deposit / redeem / refund / adjustment) was guessed from the look of `reference` (`REF-%`) | 1NF (a value carrying hidden meaning) | New lookup `ledger_entry_type(type_id, type_name, counts_as_earned)`, `point_ledger.type_id` FK. "Earned" is a flag, not a string test. |
| 4 | `batch.ffa_pct` repeated the FFA of the feedstock test | 3NF | Column dropped. View `v_batch_ffa` gives the latest feedstock FFA of each batch. |
| 5 | Stage names lived in PHP (`BATCH_STAGES`), `batch.stage` was a bare number | Lookup missing | New `batch_stage(stage_no, stage_name)`, `batch.stage` is an FK. Pages read the names from the table. |
| 6 | Delivery `destination` was free text, approved recipients were a PHP constant | Repeating text, no integrity | New `recipient(recipient_id, name, type hub/pilot, is_active)`, `delivery_order.recipient_id` FK. Add or switch off a recipient with SQL, no code change. |
| 7 | `pickup_request.pickup_collected_weight` was stored next to the volume it is calculated from | 3NF | Now a generated column (volume x 0.915), like the other weight columns. |
| 8 | `test_result` had 8 measurement columns, most NULL for any one test (feedstock, B100, blend) | Sparse columns, mixed facts | Split: `test_result` (common) + `feedstock_test`, `b100_test`, `blend_test` (1:1 on `test_id`). View `v_test_detail` joins them back for the pages. |

## Many-to-many links are associative entities

Wherever two things can each have many of the other, the link is its own table with a composite primary key made of the two
foreign keys, plus the facts that belong to the pair (not to either side alone).

| Link | Associative table | Key | Facts about the pair |
|---|---|---|---|
| batch <-> pickup (a batch is made of many collections; one collection can be split over batches) | `batch_pickup` | `(batch_id, pickup_id)` | `liters` taken from that pickup |
| batch <-> stage (a batch passes many stages; a stage holds many batches) | `batch_stage_log` | `(batch_id, stage_no)` | `entered_at`, `entered_by` |
| delivery order <-> bin (an inbound order collects from several bins) | `delivery_bin` | `(delivery_id, bin_id)` | `liters` from that bin |
| delivery order <-> batch (an outbound order delivers several released batches) | `delivery_batch` | `(delivery_id, batch_id)` | `liters` of that batch |
| operator <-> team notification (every operator reads every alert) | `team_notification_read` | `(notification_id, operator_id)` | `read_at` |

What this removed (all were the same fact stored twice, or a many-to-many squeezed into one column):
- `batch_source` (litres per bin) repeated the litres of the pickups. Source bins are now found through the pickups (view `v_batch_source`).
- `pickup_request.pickup_batch_id` pointed a pickup at one batch only. Replaced by `batch_pickup`.
- `delivery_order.bin_id` / `batch_id` were an "exactly one is filled" pair of columns. Replaced by `delivery_bin` / `delivery_batch`.
- `delivery_order.liters` repeated the litres of the order's lines. It is now their sum (view `v_delivery_total`).
- `batch.stage` is kept as the batch's *current* stage (it is what the pages read and lock); the history is `batch_stage_log`.

Existing database: run `database/migrate_associative.sql` once instead of re-importing. It copies the old links into the new tables.

## Kept on purpose
- **`admin_accounts`, `operator_accounts`, `adviser_accounts`, `donor_accounts`**: same columns, but each is its own table so a foreign key
  (a deposit, a claim, a batch) can only point at an account of the right role. Merging them would drop that guarantee. They are in
  3NF; if you prefer one `user_account` table, say so and the role check moves into the application.
- **`reward_claim.reward_name` and `cost`**: a record of the reward at the time of the claim, so a later rename or price change does not rewrite history.
- **`test_result.outcome`**: the screening decision saved with the test (the limits can change later, a saved decision should not).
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
