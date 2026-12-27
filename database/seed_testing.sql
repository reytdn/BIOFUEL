-- BioLoop - sample testing records and their remarks for the three sample batches (development only).
-- Run after seed_operator.sql (which creates the pickups and batch sources), seed_adviser.sql and seed_portal.sql.
-- Safe to re-run: nothing is added twice.
--
-- Results: 14 test records, 5 of them failing, across Feedstock, Biodiesel, Engine and Emissions, with 12 remarks on them
-- from the operator (who records the tests) and the adviser (who oversees them and gives instructions). The batches are at Intake when this runs (seed_batch_profile.sql moves two on), so the product, engine and emissions rows
-- are illustrative: nothing in the database ties a test to a stage.

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;   -- the same collation as the tables, so codes built with @yy can be compared
USE bioloop;

SET @yy  = DATE_FORMAT(CURDATE(), '%y');
SET @op  = (SELECT credential_id FROM user_credentials WHERE email = 'operator@bioloop.test');
SET @adv = (SELECT credential_id FROM user_credentials WHERE email = 'adviser@bioloop.test');       -- from seed_adviser.sql (its comments are skipped if it is missing)

INSERT INTO code_counters (counter_key, year_code, last_number) VALUES ('TR', @yy, 14)
ON DUPLICATE KEY UPDATE last_number = GREATEST(last_number, VALUES(last_number));

SET @b1 = (SELECT batch_id FROM batch WHERE batch_code = CONCAT('UCO-', @yy, '-0001'));
SET @b2 = (SELECT batch_id FROM batch WHERE batch_code = CONCAT('UCO-', @yy, '-0002'));
SET @b3 = (SELECT batch_id FROM batch WHERE batch_code = CONCAT('UCO-', @yy, '-0003'));

-- ---------------------------------------------------------------
-- Test records. limit_type: 'max' = must not exceed the limit, 'min' = must reach it.
-- ---------------------------------------------------------------
INSERT IGNORE INTO test_record
 (test_code, tested_batch_id, test_category, biodiesel_blend, test_parameter, test_result, test_unit, test_limit, limit_unit, limit_type,
  test_method, test_standard, attached_file, created_by, created_at, updated_at) VALUES
(CONCAT('TR-', @yy, '-00001'), @b1, 'Feedstock', NULL, 'Free fatty acid (FFA)', 1.9000, '%', 2.0000, '%', 'max', 'AOCS Ca 5a-40', 'Custom', NULL, @op, NOW() - INTERVAL 4 DAY + INTERVAL 2 HOUR, NOW() - INTERVAL 4 DAY + INTERVAL 2 HOUR),
(CONCAT('TR-', @yy, '-00002'), @b1, 'Feedstock', NULL, 'Moisture content', 0.3800, '%', 0.5000, '%', 'max', 'AOCS Ca 2c-25', 'Custom', NULL, @op, NOW() - INTERVAL 4 DAY + INTERVAL 3 HOUR, NOW() - INTERVAL 4 DAY + INTERVAL 3 HOUR),
(CONCAT('TR-', @yy, '-00003'), @b1, 'Biodiesel', 'B100', 'Flash point', 112.0000, '°C', 93.0000, '°C', 'min', 'ASTM D93', 'ASTM D6751', NULL, @op, NOW() - INTERVAL 3 DAY + INTERVAL 5 HOUR, NOW() - INTERVAL 3 DAY + INTERVAL 5 HOUR),
(CONCAT('TR-', @yy, '-00004'), @b1, 'Biodiesel', 'B100', 'Acid number', 0.3200, 'mg KOH/g', 0.5000, 'mg KOH/g', 'max', 'ASTM D664', 'ASTM D6751', NULL, @op, NOW() - INTERVAL 3 DAY + INTERVAL 6 HOUR, NOW() - INTERVAL 3 DAY + INTERVAL 6 HOUR),
(CONCAT('TR-', @yy, '-00005'), @b1, 'Biodiesel', 'B100', 'Total glycerin', 0.2100, '% mass', 0.2400, '% mass', 'max', 'ASTM D6584', 'ASTM D6751', NULL, @op, NOW() - INTERVAL 3 DAY + INTERVAL 7 HOUR, NOW() - INTERVAL 3 DAY + INTERVAL 7 HOUR),
(CONCAT('TR-', @yy, '-00006'), @b2, 'Feedstock', NULL, 'Free fatty acid (FFA)', 2.6000, '%', 2.0000, '%', 'max', 'AOCS Ca 5a-40', 'Custom', NULL, @op, NOW() - INTERVAL 2 DAY + INTERVAL 2 HOUR, NOW() - INTERVAL 2 DAY + INTERVAL 2 HOUR),
(CONCAT('TR-', @yy, '-00007'), @b2, 'Feedstock', NULL, 'Moisture content', 0.6200, '%', 0.5000, '%', 'max', 'AOCS Ca 2c-25', 'Custom', NULL, @op, NOW() - INTERVAL 2 DAY + INTERVAL 3 HOUR, NOW() - INTERVAL 2 DAY + INTERVAL 3 HOUR),
(CONCAT('TR-', @yy, '-00008'), @b2, 'Biodiesel', 'B20', 'Flash point', 64.0000, '°C', 52.0000, '°C', 'min', 'ASTM D93', 'ASTM D7467', NULL, @op, NOW() - INTERVAL 1 DAY + INTERVAL 1 HOUR, NOW() - INTERVAL 1 DAY + INTERVAL 1 HOUR),
(CONCAT('TR-', @yy, '-00009'), @b2, 'Biodiesel', 'B20', 'Water and sediment', 0.0400, '% vol', 0.0500, '% vol', 'max', 'ASTM D2709', 'ASTM D7467', NULL, @op, NOW() - INTERVAL 1 DAY + INTERVAL 2 HOUR, NOW() - INTERVAL 1 DAY + INTERVAL 2 HOUR),
(CONCAT('TR-', @yy, '-00010'), @b2, 'Biodiesel', 'B100', 'Acid number', 0.5800, 'mg KOH/g', 0.5000, 'mg KOH/g', 'max', 'ASTM D664', 'ASTM D6751', NULL, @op, NOW() - INTERVAL 1 DAY + INTERVAL 4 HOUR, NOW() - INTERVAL 1 DAY + INTERVAL 4 HOUR),
(CONCAT('TR-', @yy, '-00011'), @b3, 'Feedstock', NULL, 'Free fatty acid (FFA)', 1.4500, '%', 2.0000, '%', 'max', 'AOCS Ca 5a-40', 'Custom', NULL, @op, NOW() - INTERVAL 1 HOUR, NOW() - INTERVAL 1 HOUR),
(CONCAT('TR-', @yy, '-00012'), @b3, 'Engine', 'B10', 'Brake horsepower', 102.0000, 'BHP', 105.0000, 'BHP', 'min', 'Engine dynamometer', 'Custom', NULL, @op, NOW() - INTERVAL 50 MINUTE, NOW() - INTERVAL 50 MINUTE),
(CONCAT('TR-', @yy, '-00013'), @b3, 'Emissions', 'B10', 'Smoke opacity', 32.0000, '%', 40.0000, '%', 'max', 'Opacimeter (light extinction)', 'Custom', NULL, @op, NOW() - INTERVAL 40 MINUTE, NOW() - INTERVAL 40 MINUTE),
(CONCAT('TR-', @yy, '-00014'), @b3, 'Emissions', 'B20', 'Smoke opacity', 45.0000, '%', 40.0000, '%', 'max', 'Opacimeter (light extinction)', 'Custom', NULL, @op, NOW() - INTERVAL 30 MINUTE, NOW() - INTERVAL 30 MINUTE);

-- ---------------------------------------------------------------
-- Comments on them (a comment is only added if the same person has not already said the same thing on that record)
-- ---------------------------------------------------------------
INSERT INTO test_remark (test_id, author_id, body, created_at)
SELECT t.test_id, @op, 'Within the 2% limit for single-step transesterification.', t.created_at + INTERVAL 5 MINUTE FROM test_record t
 WHERE t.test_code = CONCAT('TR-', @yy, '-00001') AND @op IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM test_remark r WHERE r.test_id = t.test_id AND r.author_id = @op AND r.body = 'Within the 2% limit for single-step transesterification.');
INSERT INTO test_remark (test_id, author_id, body, created_at)
SELECT t.test_id, @op, 'Close to the limit. Worth watching on the next batch.', t.created_at + INTERVAL 10 MINUTE FROM test_record t
 WHERE t.test_code = CONCAT('TR-', @yy, '-00005') AND @op IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM test_remark r WHERE r.test_id = t.test_id AND r.author_id = @op AND r.body = 'Close to the limit. Worth watching on the next batch.');
INSERT INTO test_remark (test_id, author_id, body, created_at)
SELECT t.test_id, @adv, 'Noted. Please retest the next batch before release.', t.created_at + INTERVAL 1200 MINUTE FROM test_record t
 WHERE t.test_code = CONCAT('TR-', @yy, '-00005') AND @adv IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM test_remark r WHERE r.test_id = t.test_id AND r.author_id = @adv AND r.body = 'Noted. Please retest the next batch before release.');
INSERT INTO test_remark (test_id, author_id, body, created_at)
SELECT t.test_id, @op, 'Above the 2% limit. Acid esterification before transesterification is recommended.', t.created_at + INTERVAL 10 MINUTE FROM test_record t
 WHERE t.test_code = CONCAT('TR-', @yy, '-00006') AND @op IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM test_remark r WHERE r.test_id = t.test_id AND r.author_id = @op AND r.body = 'Above the 2% limit. Acid esterification before transesterification is recommended.');
INSERT INTO test_remark (test_id, author_id, body, created_at)
SELECT t.test_id, @adv, 'Agreed. Hold this batch until the esterification step is confirmed.', t.created_at + INTERVAL 180 MINUTE FROM test_record t
 WHERE t.test_code = CONCAT('TR-', @yy, '-00006') AND @adv IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM test_remark r WHERE r.test_id = t.test_id AND r.author_id = @adv AND r.body = 'Agreed. Hold this batch until the esterification step is confirmed.');
INSERT INTO test_remark (test_id, author_id, body, created_at)
SELECT t.test_id, @op, 'Dry the oil before processing.', t.created_at + INTERVAL 10 MINUTE FROM test_record t
 WHERE t.test_code = CONCAT('TR-', @yy, '-00007') AND @op IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM test_remark r WHERE r.test_id = t.test_id AND r.author_id = @op AND r.body = 'Dry the oil before processing.');
INSERT INTO test_remark (test_id, author_id, body, created_at)
SELECT t.test_id, @adv, 'Slightly over the limit. Retest after washing.', t.created_at + INTERVAL 10 MINUTE FROM test_record t
 WHERE t.test_code = CONCAT('TR-', @yy, '-00010') AND @adv IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM test_remark r WHERE r.test_id = t.test_id AND r.author_id = @adv AND r.body = 'Slightly over the limit. Retest after washing.');
INSERT INTO test_remark (test_id, author_id, body, created_at)
SELECT t.test_id, @op, 'Washed and queued for retest.', t.created_at + INTERVAL 120 MINUTE FROM test_record t
 WHERE t.test_code = CONCAT('TR-', @yy, '-00010') AND @op IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM test_remark r WHERE r.test_id = t.test_id AND r.author_id = @op AND r.body = 'Washed and queued for retest.');
INSERT INTO test_remark (test_id, author_id, body, created_at)
SELECT t.test_id, @adv, 'Please attach the retest result when it is in.', t.created_at + INTERVAL 180 MINUTE FROM test_record t
 WHERE t.test_code = CONCAT('TR-', @yy, '-00010') AND @adv IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM test_remark r WHERE r.test_id = t.test_id AND r.author_id = @adv AND r.body = 'Please attach the retest result when it is in.');
INSERT INTO test_remark (test_id, author_id, body, created_at)
SELECT t.test_id, @op, 'A little below the diesel baseline.', t.created_at + INTERVAL 5 MINUTE FROM test_record t
 WHERE t.test_code = CONCAT('TR-', @yy, '-00012') AND @op IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM test_remark r WHERE r.test_id = t.test_id AND r.author_id = @op AND r.body = 'A little below the diesel baseline.');
INSERT INTO test_remark (test_id, author_id, body, created_at)
SELECT t.test_id, @op, 'Over the 40% limit at B20. Opacity rises with the blend ratio.', t.created_at + INTERVAL 5 MINUTE FROM test_record t
 WHERE t.test_code = CONCAT('TR-', @yy, '-00014') AND @op IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM test_remark r WHERE r.test_id = t.test_id AND r.author_id = @op AND r.body = 'Over the 40% limit at B20. Opacity rises with the blend ratio.');
INSERT INTO test_remark (test_id, author_id, body, created_at)
SELECT t.test_id, @adv, 'Check the injectors and rerun at the same load. Please attach the dynamometer log.', t.created_at + INTERVAL 10 MINUTE FROM test_record t
 WHERE t.test_code = CONCAT('TR-', @yy, '-00014') AND @adv IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM test_remark r WHERE r.test_id = t.test_id AND r.author_id = @adv AND r.body = 'Check the injectors and rerun at the same load. Please attach the dynamometer log.');
