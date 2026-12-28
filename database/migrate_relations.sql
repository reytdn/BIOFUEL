-- BioLoop - final normalization and relationship fixes. Run LAST, after migrate_signup_verify.sql. Safe to re-run.
-- (Not needed if you imported bioloop_full.sql, which already includes it.)
--
--   access_requests.access_level   removed: the affiliation already says the role (3NF)
--   reward.updated_by              now a foreign key to user_credentials
--   app_setting.updated_by         now a foreign key to user_credentials
--   decided access requests        no longer keep a copy of the password hash

USE bioloop;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'access_requests' AND COLUMN_NAME = 'access_level');
SET @sql = IF(@c = 1, 'ALTER TABLE access_requests DROP COLUMN access_level', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

UPDATE reward SET updated_by = NULL WHERE updated_by IS NOT NULL AND updated_by NOT IN (SELECT credential_id FROM user_credentials);
SET @c = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_reward_updated_by');
SET @sql = IF(@c = 0, 'ALTER TABLE reward ADD CONSTRAINT fk_reward_updated_by FOREIGN KEY (updated_by) REFERENCES user_credentials (credential_id)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

UPDATE app_setting SET updated_by = NULL WHERE updated_by IS NOT NULL AND updated_by NOT IN (SELECT credential_id FROM user_credentials);
SET @c = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_setting_updated_by');
SET @sql = IF(@c = 0, 'ALTER TABLE app_setting ADD CONSTRAINT fk_setting_updated_by FOREIGN KEY (updated_by) REFERENCES user_credentials (credential_id)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

UPDATE access_requests SET password_hash = '' WHERE status <> 'pending';
