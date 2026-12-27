-- BioLoop - sample batch profile data (development only): what was done to the sample batches.
-- Run after seed_testing.sql. Safe to re-run: nothing is added twice and a stage is only ever moved forward.
--
--   UCO-0001  60 L   FFA 1.9 % is under the 2 % limit, so single-step transesterification (no esterification row). Finished and
--                    Released by the Admin, with yields and a post-lab FFA test.
--   UCO-0002  55 L   FFA 2.6 % is over the limit, so esterification first, then transesterification. Still Processing: no yields yet.
--   UCO-0003  40 L   Just collected, still at Intake. Only the appearance has been noted.
-- Initial FFA and post-lab FFA are test_record rows (the first comes from seed_testing.sql, the second is added here).

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bioloop;

SET @yy  = DATE_FORMAT(CURDATE(), '%y');
SET @op  = (SELECT credential_id FROM user_credentials WHERE email = 'operator@bioloop.test');
SET @adm = COALESCE((SELECT credential_id FROM user_credentials WHERE email = 'maria.reyes@bioloop.test'), @op);
SET @b1  = (SELECT batch_id FROM batch WHERE batch_code = CONCAT('UCO-', @yy, '-0001'));
SET @b2  = (SELECT batch_id FROM batch WHERE batch_code = CONCAT('UCO-', @yy, '-0002'));
SET @b3  = (SELECT batch_id FROM batch WHERE batch_code = CONCAT('UCO-', @yy, '-0003'));

-- Appearance, and the yields of the finished batch.
UPDATE batch SET feedstock_appearance = 'Dark amber',   biodiesel_liters = 56.40, glycerol_liters = 6.10 WHERE batch_id = @b1 AND feedstock_appearance IS NULL;
UPDATE batch SET feedstock_appearance = 'Brown, cloudy'                                                 WHERE batch_id = @b2 AND feedstock_appearance IS NULL;
UPDATE batch SET feedstock_appearance = 'Light amber'                                                   WHERE batch_id = @b3 AND feedstock_appearance IS NULL;

-- Stages: UCO-0001 Released (Admin approved), UCO-0002 Processing. batch_stage_log keeps who moved it and when.
UPDATE batch SET stage = 2, updated_at = created_at + INTERVAL 16 HOUR WHERE batch_id = @b1 AND stage < 2;
UPDATE batch SET stage = 1, updated_at = created_at + INTERVAL 8 HOUR  WHERE batch_id = @b2 AND stage < 1;
INSERT IGNORE INTO batch_stage_log (batch_id, stage_no, entered_at, entered_by)
SELECT b.batch_id, s.stage_no, LEAST(b.created_at + INTERVAL s.stage_no * 8 HOUR, NOW()), IF(s.stage_no = 2, @adm, @op)
  FROM batch b JOIN batch_stage s ON s.stage_no BETWEEN 1 AND b.stage WHERE b.batch_id IN (@b1, @b2);

-- Reaction steps.
INSERT IGNORE INTO batch_process_step
 (batch_id, step, catalyst, catalyst_g, alcohol, alcohol_l, ffa_after, molar_ratio, temperature_c, duration_min, agitation_rpm, settling_h, recorded_by, recorded_at)
SELECT @b1, 'transesterification', 'KOH',   420.00, 'Methanol', 12.50, NULL, 6.00, 60.0, 120, 600, 12.0, @op, created_at + INTERVAL 6 HOUR FROM batch WHERE batch_id = @b1
UNION ALL
SELECT @b2, 'esterification',      'H2SO4', 110.00, 'Methanol', 11.00, 0.93, NULL, NULL, NULL, NULL, NULL, @op, created_at + INTERVAL 3 HOUR FROM batch WHERE batch_id = @b2
UNION ALL
SELECT @b2, 'transesterification', 'KOH',   385.00, 'Methanol', 11.50, NULL, 6.00, 60.0, 120, 600, 12.0, @op, created_at + INTERVAL 7 HOUR FROM batch WHERE batch_id = @b2;

-- Post-lab FFA of the finished biodiesel on UCO-0001: a lab test, so it is a test_record like any other.
INSERT INTO code_counters (counter_key, year_code, last_number) VALUES ('TR', @yy, 15)
ON DUPLICATE KEY UPDATE last_number = GREATEST(last_number, VALUES(last_number));
INSERT IGNORE INTO test_record
 (test_code, tested_batch_id, test_category, biodiesel_blend, test_parameter, test_result, test_unit, test_limit, limit_unit, limit_type,
  test_method, test_standard, attached_file, created_by, created_at, updated_at)
SELECT CONCAT('TR-', @yy, '-00015'), @b1, 'Biodiesel', 'B100', 'Free fatty acid (FFA)', 0.0800, '%', 0.2500, '%', 'max',
       'AOCS Ca 5a-40', 'Custom', NULL, @op, NOW() - INTERVAL 3 DAY + INTERVAL 8 HOUR, NOW() - INTERVAL 3 DAY + INTERVAL 8 HOUR FROM DUAL WHERE @b1 IS NOT NULL;
