-- BioLoop - sample data for the operator pages (development only). Import AFTER seed_portal.sql.
-- Gives Batch Records, Logistics, Pickup history, Notifications and My activity log something to show. The lab results
-- (Testing Records) come from seed_testing.sql, which runs after this file.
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

-- All three sample batches start at Intake (stage 0), set by seed_portal.sql. seed_batch_profile.sql later moves two of them forward.
-- batch <-> stage history: one row per stage a batch has reached (dev data: a stage every 8 hours after creation).
INSERT INTO batch_stage_log (batch_id, stage_no, entered_at, entered_by)
SELECT b.batch_id, s.stage_no, LEAST(b.created_at + INTERVAL s.stage_no * 8 HOUR, NOW()), b.created_by
  FROM batch b JOIN batch_stage s ON s.stage_no <= b.stage;

-- Two newer pickups. The old PU-0001 (120 L from BIN-001) is split: 60 L went into batch 1 and the rest is still unbatched.
-- requested -> planned for -> en route -> collected differ, as in real use. PU-0002 and PU-0003 were collected before their planned time,
-- PU-0004 after it (collected late). PU-0005 is open and already past its planned time, so it shows as Late. PU-0006 is on its way, on time.
INSERT INTO pickup_request (pickup_code, pickup_bin_id, pickup_requester_id, pickup_status, pickup_load_volume, pickup_requested_at, pickup_scheduled_time,
                            pickup_enroute_time, pickup_collected_time, pickup_collected_by, pickup_collected_volume) VALUES
(CONCAT('PU-', @yy, '-0002'), @b1, @op, 'collected', 30.00, NOW() - INTERVAL 4 DAY, NOW() - INTERVAL 3 DAY + INTERVAL 30 MINUTE, NOW() - INTERVAL 3 DAY - INTERVAL 30 MINUTE, NOW() - INTERVAL 3 DAY, @op, 30.00),
(CONCAT('PU-', @yy, '-0003'), @b2, @op, 'collected', 25.00, NOW() - INTERVAL 3 DAY, NOW() - INTERVAL 49 HOUR + INTERVAL 30 MINUTE, NOW() - INTERVAL 49 HOUR - INTERVAL 30 MINUTE, NOW() - INTERVAL 49 HOUR, @op, 25.00),
(CONCAT('PU-', @yy, '-0004'), @b3, @op, 'collected', 40.00, NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 1 DAY - INTERVAL 1 HOUR, NOW() - INTERVAL 1 DAY - INTERVAL 30 MINUTE, NOW() - INTERVAL 1 DAY, @op, 40.00),
(CONCAT('PU-', @yy, '-0005'), @b2, @op, 'scheduled', 18.00, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 2 HOUR, NULL, NULL, NULL, NULL),
(CONCAT('PU-', @yy, '-0006'), @b3, @op, 'en_route', 12.00, NOW() - INTERVAL 5 HOUR, NOW() + INTERVAL 1 HOUR, NOW() - INTERVAL 20 MINUTE, NULL, NULL, NULL);
SET @p1 = (SELECT pickup_id FROM pickup_request WHERE pickup_code = CONCAT('PU-', @yy, '-0001'));
SET @p2 = (SELECT pickup_id FROM pickup_request WHERE pickup_code = CONCAT('PU-', @yy, '-0002'));
SET @p3 = (SELECT pickup_id FROM pickup_request WHERE pickup_code = CONCAT('PU-', @yy, '-0003'));
SET @p4 = (SELECT pickup_id FROM pickup_request WHERE pickup_code = CONCAT('PU-', @yy, '-0004'));
-- batch <-> pickup (many-to-many, batch_source): batch 2 is made of two pickups from two bins. The source bins of a batch
-- are never stored, they are the bins of its pickups. `liters` is the oil of that pickup used by that batch: UCO-0001 60 L,
-- UCO-0002 55 L = 30 + 25, UCO-0003 40 L. PU-0001 (120 L) therefore still has 60 L unused; the other three are fully used.
INSERT IGNORE INTO batch_source (batch_id, pickup_id, liters) VALUES (@k1, @p1, 60.00), (@k2, @p2, 30.00), (@k2, @p3, 25.00), (@k3, @p4, 40.00);
UPDATE code_counters SET last_number = 6 WHERE counter_key = 'PU' AND year_code = @yy;

INSERT INTO team_notification (kind, title, body, ref, created_at) VALUES
('tests',      CONCAT('TR-', @yy, '-00014: Fail'), CONCAT('UCO-', @yy, '-0003 has a result outside its limit.'), 'seed-1', NOW() - INTERVAL 30 MINUTE),
('batches',    CONCAT('UCO-', @yy, '-0003 created'), '40.0 L of used cooking oil is at intake.', 'seed-2', NOW() - INTERVAL 2 HOUR);

INSERT INTO operator_activity (operator_id, kind, title, detail, created_at) VALUES
(@op, 'pickups', CONCAT('Logged pickup PU-', @yy, '-0004'), 'BIN-003 • 36.6 kg', NOW() - INTERVAL 1 DAY),
(@op, 'batches', CONCAT('Created UCO-', @yy, '-0003'), 'BIN-003 • 40.0 L of UCO', NOW() - INTERVAL 2 HOUR),
(@op, 'tests',   CONCAT('Saved TR-', @yy, '-00011'), CONCAT('Free fatty acid (FFA) 1.45 % • linked to UCO-', @yy, '-0003'), NOW() - INTERVAL 1 HOUR);
