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

## Kept on purpose
- **`admin_accounts`, `operator_accounts`, `adviser_accounts`, `donor_accounts`**: same columns, but each is its own table so a foreign key
  (a deposit, a claim, a batch) can only point at an account of the right role. Merging them would drop that guarantee. They are in
  3NF; if you prefer one `user_account` table, say so and the role check moves into the application.
- **`reward_claim.reward_name` and `cost`**: a record of the reward at the time of the claim, so a later rename or price change does not rewrite history.
- **`test_result.outcome`**: the screening decision saved with the test (the limits can change later, a saved decision should not).
- **`delivery_order.liters`**: the volume ordered at that time (a bin's oil changes after a pickup).
- **`bin.bin_current_*`** and **generated `*_weight` columns**: the sensor's current reading, and values calculated by the database from litres.
- **`delivery_order.bin_id` / `batch_id`**: exactly one is filled, depending on `order_type` (inbound: bin, outbound: batch).

## Check it yourself
```sql
-- each deposit belongs to at most one donor entry
SELECT deposit_id, COUNT(*) FROM donor_deposit WHERE deposit_id IS NOT NULL GROUP BY deposit_id HAVING COUNT(*) > 1;   -- 0 rows
-- every ledger row has a known type, every delivery a recipient, every batch a stage
SELECT COUNT(*) FROM point_ledger p LEFT JOIN ledger_entry_type t ON t.type_id = p.type_id WHERE t.type_id IS NULL;      -- 0
-- the donor's balance and earned points come only from the ledger
SELECT donor_name, balance, earned, tier FROM v_donor_rewards;
```
