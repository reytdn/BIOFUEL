-- Adds the "post-lab FFA" test: the free fatty acid left in the finished biodiesel.
-- It is a different test from the initial FFA of the oil (Feedstock) and from the FFA reached after esterification (a step setting).
-- Safe to re-run. Run after migrate_admin_testing.sql.
USE bioloop;

ALTER TABLE test_parameter MODIFY batch_field ENUM('ffa','moisture','post_ffa') DEFAULT NULL;

INSERT INTO test_parameter (category, parameter_name, is_required, batch_field)
SELECT 'Biodiesel', 'Free fatty acid (FFA)', 0, 'post_ffa'
 WHERE NOT EXISTS (SELECT 1 FROM test_parameter WHERE batch_field = 'post_ffa');

INSERT INTO standard_parameter (standard_id, parameter_id, limit_type, limit_value, unit, method, updated_at)
SELECT s.standard_id, p.parameter_id, 'max', 0.5, '%', 'AOCS Ca 5a-40', NOW()
  FROM test_standard s JOIN test_parameter p ON p.batch_field = 'post_ffa'
 WHERE s.standard_name = 'Custom'
   AND NOT EXISTS (SELECT 1 FROM standard_parameter x WHERE x.standard_id = s.standard_id AND x.parameter_id = p.parameter_id);
