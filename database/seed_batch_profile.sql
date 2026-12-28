-- Sample batch process data (batch_profile, batch_step, batch_reagent) and one clearance decision, so the
-- admin Testing Records > Batches tab and the adviser Batch History / Reports have something to show.
-- Run after seed_testing.sql and migrate_admin_testing.sql. Safe to re-run. Amounts are kg (oil, yields), g (catalyst), L (alcohol).
USE bioloop;

INSERT INTO batch_profile (batch_id, appearance, biodiesel_kg, glycerol_kg)
SELECT batch_id, 'Dark brown, clear', 48.20, 5.10 FROM batch WHERE batch_code = 'UCO-26-0001'
ON DUPLICATE KEY UPDATE appearance = VALUES(appearance), biodiesel_kg = VALUES(biodiesel_kg), glycerol_kg = VALUES(glycerol_kg);
INSERT INTO batch_profile (batch_id, appearance, biodiesel_kg, glycerol_kg)
SELECT batch_id, 'Light brown, slightly cloudy', NULL, NULL FROM batch WHERE batch_code = 'UCO-26-0002'
ON DUPLICATE KEY UPDATE appearance = VALUES(appearance);

-- UCO-26-0001: FFA 1.9 % is under the limit, so no esterification.
INSERT IGNORE INTO batch_step (batch_id, step, temperature_c, time_min, molar_ratio, agitation_rpm, settling_h, resulting_ffa)
SELECT batch_id, 'transesterification', 60.0, 90.0, 6.00, 600.0, 12.0, NULL FROM batch WHERE batch_code = 'UCO-26-0001';
-- UCO-26-0002: FFA 2.6 % needs esterification first.
INSERT IGNORE INTO batch_step (batch_id, step, temperature_c, time_min, molar_ratio, agitation_rpm, settling_h, resulting_ffa)
SELECT batch_id, 'esterification', 60.0, 60.0, 9.00, 500.0, NULL, 0.90 FROM batch WHERE batch_code = 'UCO-26-0002';

INSERT IGNORE INTO batch_reagent (batch_id, step, reagent_id, amount)
SELECT b.batch_id, 'transesterification', g.reagent_id, IF(g.reagent_kind = 'catalyst', 330.00, 11.00)
  FROM batch b JOIN reagent g ON g.reagent_name IN ('KOH', 'Methanol') WHERE b.batch_code = 'UCO-26-0001';
INSERT IGNORE INTO batch_reagent (batch_id, step, reagent_id, amount)
SELECT b.batch_id, 'esterification', g.reagent_id, IF(g.reagent_kind = 'catalyst', 40.00, 14.00)
  FROM batch b JOIN reagent g ON g.reagent_name IN ('H2SO4', 'Methanol') WHERE b.batch_code = 'UCO-26-0002';

-- UCO-26-0001: post-lab FFA of the finished biodiesel (needs migrate_post_ffa.sql).
INSERT IGNORE INTO test_record (test_code, tested_batch_id, biodiesel_blend, test_result, test_unit, test_limit, limit_unit, limit_type, test_method,
                                created_by, created_at, updated_at, recorded_at, parameter_id, standard_id)
SELECT 'TR-26-00015', b.batch_id, 'B100', 0.21, '%', sp.limit_value, sp.unit, sp.limit_type, sp.method,
       (SELECT created_by FROM test_record WHERE test_id = 1), NOW(), NOW(), NOW(), p.parameter_id, sp.standard_id
  FROM batch b JOIN test_parameter p ON p.batch_field = 'post_ffa' JOIN standard_parameter sp ON sp.parameter_id = p.parameter_id
 WHERE b.batch_code = 'UCO-26-0001' ORDER BY sp.standard_id LIMIT 1;
UPDATE code_counters SET last_number = GREATEST(last_number, 15) WHERE counter_key = 'TR' AND year_code = 26;
