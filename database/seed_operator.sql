-- BioLoop - sample data for the operator pages (development only). Import AFTER seed_portal.sql.
-- Gives Batch Records, Testing Records, Logistics, Pickup history, Notifications and My activity log something to show.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bioloop;

SET @yy = DATE_FORMAT(CURDATE(), '%y');
SET @op = (SELECT credential_id FROM user_credentials WHERE email = 'operator@bioloop.test');
SET @b1 = (SELECT bin_id FROM bin WHERE bin_code = 'BIN-001');
SET @b2 = (SELECT bin_id FROM bin WHERE bin_code = 'BIN-002');
SET @b3 = (SELECT bin_id FROM bin WHERE bin_code = 'BIN-003');
SET @k1 = (SELECT batch_id FROM batch WHERE batch_code = CONCAT('UCO-', @yy, '-0001'));
SET @k2 = (SELECT batch_id FROM batch WHERE batch_code = CONCAT('UCO-', @yy, '-0002'));
SET @k3 = (SELECT batch_id FROM batch WHERE batch_code = CONCAT('UCO-', @yy, '-0003'));

-- Batch 1 is released (Admin approved), batch 2 is waiting for its FFA result, batch 3 is at intake.
UPDATE batch SET stage = 6 WHERE batch_id = @k1;
INSERT INTO batch_source (batch_id, bin_id, liters) VALUES (@k1, @b1, 60.00), (@k2, @b1, 30.00), (@k2, @b2, 25.00), (@k3, @b3, 40.00);

-- The old PU-0001 pickup went into batch 1; two newer ones went into batches 2 and 3.
UPDATE pickup_request SET pickup_batch_id = @k1 WHERE pickup_code = CONCAT('PU-', @yy, '-0001');
INSERT INTO pickup_request (pickup_code, pickup_bin_id, pickup_requester_id, pickup_status, pickup_load_volume, pickup_requested_at, pickup_scheduled_time,
                            pickup_collected_time, pickup_collected_by, pickup_collected_volume, pickup_batch_id) VALUES
(CONCAT('PU-', @yy, '-0002'), @b1, @op, 'collected', 30.00, NOW() - INTERVAL 3 DAY, NOW() - INTERVAL 3 DAY, NOW() - INTERVAL 3 DAY, @op, 30.00, @k2),
(CONCAT('PU-', @yy, '-0003'), @b2, @op, 'collected', 25.00, NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 2 DAY, @op, 25.00, @k2),
(CONCAT('PU-', @yy, '-0004'), @b3, @op, 'collected', 40.00, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 1 DAY, @op, 40.00, @k3);
UPDATE code_counters SET last_number = 4 WHERE counter_key = 'PU' AND year_code = @yy;

-- Tests: batch 1 passed everything, batch 2 is waiting for titration.
INSERT INTO test_result (test_code, batch_id, stage, outcome, entered_by, entered_at, created_at) VALUES
(CONCAT('TEST-', @yy, '-0001'), @k1, 'feedstock', 'pass', @op, NOW() - INTERVAL 6 DAY, NOW() - INTERVAL 6 DAY);
INSERT INTO feedstock_test (test_id, ffa_pct, water_pct, acid_value, visual) VALUES (LAST_INSERT_ID(), 1.90, 0.04, 3.80, 'clear');
INSERT INTO test_result (test_code, batch_id, stage, outcome, entered_by, entered_at, created_at) VALUES
(CONCAT('TEST-', @yy, '-0002'), @k1, 'b100', 'pass', @op, NOW() - INTERVAL 5 DAY, NOW() - INTERVAL 5 DAY);
INSERT INTO b100_test (test_id, viscosity, flash_point) VALUES (LAST_INSERT_ID(), 4.40, 132.0);
INSERT INTO test_result (test_code, batch_id, stage, outcome, entered_by, entered_at, created_at) VALUES
(CONCAT('TEST-', @yy, '-0003'), @k1, 'blend', 'pass', @op, NOW() - INTERVAL 4 DAY, NOW() - INTERVAL 4 DAY);
INSERT INTO blend_test (test_id, blend_target, blend_ratio) VALUES (LAST_INSERT_ID(), 33, 33.40);
INSERT INTO test_result (test_code, batch_id, stage, outcome, created_at) VALUES
(CONCAT('TEST-', @yy, '-0004'), @k2, 'feedstock', 'pending', NOW() - INTERVAL 1 DAY);
INSERT INTO code_counters (counter_key, year_code, last_number) VALUES ('TEST', @yy, 4)
  ON DUPLICATE KEY UPDATE last_number = 4;

-- Deliveries: the seeded DEL-0001 becomes an inbound order; add a delivered outbound one.
UPDATE delivery_order SET order_type = 'inbound', bin_id = @b2, in_transit_at = NOW() - INTERVAL 2 HOUR WHERE delivery_code = CONCAT('DEL-', @yy, '-0001');
INSERT INTO delivery_order (delivery_code, order_type, batch_id, recipient_id, liters, status, scheduled_date, in_transit_at, delivered_at, created_by, created_at) VALUES
(CONCAT('DEL-', @yy, '-0002'), 'outbound', @k1, (SELECT recipient_id FROM recipient WHERE recipient_name = 'Farm cooperative'), 60.00, 'delivered', CURDATE() - INTERVAL 4 DAY, NOW() - INTERVAL 4 DAY, NOW() - INTERVAL 4 DAY + INTERVAL 2 HOUR, @op, NOW() - INTERVAL 5 DAY);
UPDATE code_counters SET last_number = 2 WHERE counter_key = 'DEL' AND year_code = @yy;

INSERT INTO team_notification (kind, title, body, ref, created_at) VALUES
('tests',      CONCAT('TEST-', @yy, '-0004 needs an FFA result'), CONCAT('UCO-', @yy, '-0002 is waiting for titration.'), 'seed-1', NOW() - INTERVAL 5 HOUR),
('batches',    CONCAT('UCO-', @yy, '-0001 passed B33 blend checks'), 'Waiting for Admin release.', 'seed-2', NOW() - INTERVAL 1 DAY),
('deliveries', CONCAT('DEL-', @yy, '-0001 is in transit'), 'BIN-002 to hub.', 'seed-3', NOW() - INTERVAL 2 HOUR);

INSERT INTO operator_activity (operator_id, kind, title, detail, created_at) VALUES
(@op, 'pickups', CONCAT('Logged pickup PU-', @yy, '-0004'), 'BIN-003 • 36.6 kg', NOW() - INTERVAL 1 DAY),
(@op, 'batches', CONCAT('Created UCO-', @yy, '-0003'), 'BIN-003 • 40.0 L of UCO', NOW() - INTERVAL 1 DAY),
(@op, 'tests',   CONCAT('Saved TEST-', @yy, '-0003'), CONCAT('B33 ratio 33.4% • linked to UCO-', @yy, '-0001'), NOW() - INTERVAL 4 DAY),
(@op, 'orders',  CONCAT('Created DEL-', @yy, '-0002'), 'UCO-26-0001 to farm cooperative', NOW() - INTERVAL 5 DAY);
