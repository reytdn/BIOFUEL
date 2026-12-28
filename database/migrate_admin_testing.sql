-- BioLoop - admin Testing Records (Records, Batches, Configuration, Activity Log).
-- Run LAST: after every other file (fresh install: after migrate_map.sql; existing database: after your last upgrade).
-- Back up first. Safe to run twice: every step checks whether it is still needed.
--
-- MANY-TO-MANY business rules, each one an associative entity:
--   standard_parameter   a standard sets limits for many parameters; a parameter is limited by many standards
--   batch_reagent        a batch uses many reagents (per process step); a reagent is used by many batches
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bioloop;

/* ---------- Testing configuration ---------- */
CREATE TABLE IF NOT EXISTS test_standard (
    standard_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    standard_name VARCHAR(40)  NOT NULL,
    PRIMARY KEY (standard_id),
    UNIQUE KEY uq_standard_name (standard_name)
) ENGINE=InnoDB;

-- The category belongs to the parameter (not to each record).
CREATE TABLE IF NOT EXISTS test_parameter (
    parameter_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category       ENUM('Feedstock','Biodiesel','Engine','Emissions') NOT NULL,
    parameter_name VARCHAR(80)  NOT NULL,
    is_required    TINYINT(1)   NOT NULL DEFAULT 0,        -- counted in the adviser's "tests done"
    batch_field    ENUM('ffa','moisture') NULL,            -- which box of the batch form shows this test
    PRIMARY KEY (parameter_id),
    UNIQUE KEY uq_parameter (category, parameter_name),
    UNIQUE KEY uq_parameter_field (batch_field)
) ENGINE=InnoDB;

-- ASSOCIATIVE ENTITY  test_standard <-> test_parameter
CREATE TABLE IF NOT EXISTS standard_parameter (
    standard_id  INT UNSIGNED  NOT NULL,
    parameter_id INT UNSIGNED  NOT NULL,
    limit_type   ENUM('max','min') NOT NULL,
    limit_value  DECIMAL(12,4) NOT NULL,
    unit         VARCHAR(20)   NOT NULL,
    method       VARCHAR(80)   NOT NULL,
    updated_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (standard_id, parameter_id),
    KEY ix_sp_parameter (parameter_id),
    CONSTRAINT fk_sp_standard  FOREIGN KEY (standard_id)  REFERENCES test_standard (standard_id),
    CONSTRAINT fk_sp_parameter FOREIGN KEY (parameter_id) REFERENCES test_parameter (parameter_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lab_tester (
    tester_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tester_name VARCHAR(80)  NOT NULL,
    PRIMARY KEY (tester_id),
    UNIQUE KEY uq_tester_name (tester_name)
) ENGINE=InnoDB;

/* ---------- Batch production data ---------- */
CREATE TABLE IF NOT EXISTS batch_profile (                 -- 1:1 with batch
    batch_id     INT UNSIGNED NOT NULL,
    appearance   VARCHAR(80)  NULL,
    biodiesel_kg DECIMAL(8,2) NULL,                        -- FAME yield; conversion % is worked out from it
    glycerol_kg  DECIMAL(8,2) NULL,
    PRIMARY KEY (batch_id),
    CONSTRAINT fk_profile_batch FOREIGN KEY (batch_id) REFERENCES batch (batch_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS batch_step (
    batch_id      INT UNSIGNED NOT NULL,
    step          ENUM('esterification','transesterification') NOT NULL,
    temperature_c DECIMAL(5,1) NULL,
    time_min      DECIMAL(7,1) NULL,
    molar_ratio   DECIMAL(5,2) NULL,                       -- alcohol : 1
    agitation_rpm DECIMAL(7,1) NULL,
    settling_h    DECIMAL(6,1) NULL,
    resulting_ffa DECIMAL(5,2) NULL,
    PRIMARY KEY (batch_id, step),
    CONSTRAINT fk_step_batch FOREIGN KEY (batch_id) REFERENCES batch (batch_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reagent (
    reagent_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    reagent_name VARCHAR(30)  NOT NULL,
    reagent_kind ENUM('catalyst','alcohol') NOT NULL,      -- catalysts are measured in g, alcohols in L
    PRIMARY KEY (reagent_id),
    UNIQUE KEY uq_reagent_name (reagent_name)
) ENGINE=InnoDB;

INSERT IGNORE INTO reagent (reagent_name, reagent_kind) VALUES
('H2SO4','catalyst'), ('KOH','catalyst'), ('NaOH','catalyst'), ('Methanol','alcohol'), ('Ethanol','alcohol');

-- ASSOCIATIVE ENTITY  batch_step <-> reagent
CREATE TABLE IF NOT EXISTS batch_reagent (
    batch_id   INT UNSIGNED NOT NULL,
    step       ENUM('esterification','transesterification') NOT NULL,
    reagent_id INT UNSIGNED NOT NULL,
    amount     DECIMAL(8,2) NOT NULL,
    PRIMARY KEY (batch_id, step, reagent_id),
    KEY ix_br_reagent (reagent_id),
    CONSTRAINT fk_br_step    FOREIGN KEY (batch_id, step) REFERENCES batch_step (batch_id, step) ON DELETE CASCADE,
    CONSTRAINT fk_br_reagent FOREIGN KEY (reagent_id)     REFERENCES reagent (reagent_id)
) ENGINE=InnoDB;

-- Clearance: "Released" is batch.stage = Release and "Pending" is the absence of a row, so neither is stored twice.
CREATE TABLE IF NOT EXISTS batch_decision (
    batch_id   INT UNSIGNED NOT NULL,
    decision   ENUM('on_hold','rejected') NOT NULL,
    decided_by INT UNSIGNED NOT NULL,
    decided_at DATETIME     NOT NULL,
    PRIMARY KEY (batch_id),
    CONSTRAINT fk_decision_batch FOREIGN KEY (batch_id)   REFERENCES batch (batch_id) ON DELETE CASCADE,
    CONSTRAINT fk_decision_user  FOREIGN KEY (decided_by) REFERENCES user_credentials (credential_id)
) ENGINE=InnoDB;

/* ---------- One change log for version history and the Activity Log ---------- */
-- No FK to the changed row: the history must outlive a deleted one.
CREATE TABLE IF NOT EXISTS audit_log (
    log_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    area       ENUM('record','batch','config') NOT NULL,
    ref_id     INT UNSIGNED NOT NULL,
    ref_code   VARCHAR(130) NOT NULL,
    action     ENUM('create','edit','delete') NOT NULL,
    reason     VARCHAR(255) NOT NULL,
    snapshot   TEXT         NOT NULL,                      -- JSON {"before":{...},"after":{...}}
    changed_by INT UNSIGNED NOT NULL,
    changed_at DATETIME     NOT NULL,
    PRIMARY KEY (log_id),
    KEY ix_audit_ref (area, ref_id, log_id),
    KEY ix_audit_time (changed_at),
    CONSTRAINT fk_audit_user FOREIGN KEY (changed_by) REFERENCES user_credentials (credential_id)
) ENGINE=InnoDB;

/* ---------- Move test_record to keys, and the old edit history into audit_log ---------- */
DROP PROCEDURE IF EXISTS bl_migrate_admin_testing;
DELIMITER //
CREATE PROCEDURE bl_migrate_admin_testing()
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_record' AND COLUMN_NAME = 'recorded_at') THEN
        ALTER TABLE test_record ADD COLUMN recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, ADD COLUMN tester_id INT UNSIGNED NULL,
            ADD CONSTRAINT fk_trec_tester FOREIGN KEY (tester_id) REFERENCES lab_tester (tester_id);
        UPDATE test_record SET recorded_at = created_at, updated_at = updated_at;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_record' AND COLUMN_NAME = 'test_parameter') THEN
        INSERT IGNORE INTO test_standard (standard_name) SELECT DISTINCT test_standard FROM test_record;
        INSERT IGNORE INTO test_parameter (category, parameter_name) SELECT DISTINCT test_category, test_parameter FROM test_record;

        IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_record' AND COLUMN_NAME = 'parameter_id') THEN
            ALTER TABLE test_record ADD COLUMN parameter_id INT UNSIGNED NULL, ADD COLUMN standard_id INT UNSIGNED NULL;
        END IF;
        UPDATE test_record t
          JOIN test_parameter p ON p.category = t.test_category AND p.parameter_name = t.test_parameter
          JOIN test_standard s ON s.standard_name = t.test_standard
           SET t.parameter_id = p.parameter_id, t.standard_id = s.standard_id, t.updated_at = t.updated_at;

        -- the newest record of each pair gives its configured limit
        INSERT IGNORE INTO standard_parameter (standard_id, parameter_id, limit_type, limit_value, unit, method)
        SELECT standard_id, parameter_id, limit_type, test_limit, limit_unit, test_method FROM test_record ORDER BY test_id DESC;

        ALTER TABLE test_record
            MODIFY parameter_id INT UNSIGNED NOT NULL, MODIFY standard_id INT UNSIGNED NOT NULL,
            ADD CONSTRAINT fk_trec_parameter FOREIGN KEY (parameter_id) REFERENCES test_parameter (parameter_id),
            ADD CONSTRAINT fk_trec_standard  FOREIGN KEY (standard_id)  REFERENCES test_standard (standard_id);
        ALTER TABLE test_record DROP INDEX ix_test_filter, DROP COLUMN test_category, DROP COLUMN test_parameter, DROP COLUMN test_standard,
            ADD KEY ix_test_date (created_at);
    END IF;

    -- starting configuration, added once only so that deleted limits do not come back
    IF NOT EXISTS (SELECT 1 FROM test_parameter WHERE batch_field IS NOT NULL) THEN
        INSERT IGNORE INTO test_standard (standard_name) VALUES ('Custom'), ('ASTM D6751'), ('EN 14214');
        INSERT IGNORE INTO test_parameter (category, parameter_name) VALUES
            ('Feedstock','Free fatty acid (FFA)'), ('Feedstock','Moisture content'), ('Biodiesel','Methanol content'), ('Biodiesel','Acid number'),
            ('Biodiesel','Flash point'), ('Biodiesel','Total glycerin');
        UPDATE test_parameter SET batch_field = 'ffa', is_required = 1 WHERE category = 'Feedstock' AND parameter_name = 'Free fatty acid (FFA)';
        UPDATE test_parameter SET batch_field = 'moisture', is_required = 1 WHERE category = 'Feedstock' AND parameter_name = 'Moisture content';
        UPDATE test_parameter SET is_required = 1 WHERE category = 'Biodiesel' AND parameter_name IN ('Methanol content','Acid number','Flash point','Total glycerin');
        INSERT IGNORE INTO standard_parameter (standard_id, parameter_id, limit_type, limit_value, unit, method)
        SELECT s.standard_id, p.parameter_id, d.t, d.v, d.u, d.m
          FROM (SELECT 'Custom' s, 'Feedstock' c, 'Free fatty acid (FFA)' p, 'max' t, 2.0 v, '%' u, 'AOCS Ca 5a-40' m
                UNION ALL SELECT 'Custom','Feedstock','Moisture content','max',0.5,'%','AOCS Ca 2c-25'
                UNION ALL SELECT 'EN 14214','Biodiesel','Methanol content','max',0.2,'% m/m','Headspace gas chromatography'
                UNION ALL SELECT 'ASTM D6751','Biodiesel','Acid number','max',0.5,'mg KOH/g','ASTM D664'
                UNION ALL SELECT 'ASTM D6751','Biodiesel','Flash point','min',93,'°C','ASTM D93'
                UNION ALL SELECT 'ASTM D6751','Biodiesel','Total glycerin','max',0.24,'% mass','ASTM D6584') d
          JOIN test_standard s ON s.standard_name = d.s
          JOIN test_parameter p ON p.category = d.c AND p.parameter_name = d.p;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_record_history') THEN
        INSERT INTO audit_log (area, ref_id, ref_code, action, reason, snapshot, changed_by, changed_at)
        SELECT 'record', h.test_id, COALESCE(t.test_code, CONCAT('Record ', h.test_id)), IF(h.action = 'delete', 'delete', 'edit'), h.reason, '{}', h.changed_by, h.changed_at
          FROM test_record_history h LEFT JOIN test_record t ON t.test_id = h.test_id
         WHERE h.changed_by IN (SELECT credential_id FROM user_credentials);
        DROP TABLE test_record_history;
    END IF;
END //
DELIMITER ;
CALL bl_migrate_admin_testing();
DROP PROCEDURE bl_migrate_admin_testing;

/* ---------- Views ---------- */
-- The names the pages already use, put back together from the keys.
CREATE OR REPLACE VIEW v_test_record AS
SELECT t.test_id, t.test_code, t.tested_batch_id, p.category AS test_category, t.biodiesel_blend, t.parameter_id,
       p.parameter_name AS test_parameter, p.batch_field, t.test_result, t.test_unit, t.test_limit, t.limit_unit, t.limit_type, t.test_method,
       t.standard_id, s.standard_name AS test_standard, t.attached_file, t.tester_id, t.created_by, t.created_at, t.updated_at, t.recorded_at
  FROM test_record t
  JOIN test_parameter p ON p.parameter_id = t.parameter_id
  JOIN test_standard s ON s.standard_id = t.standard_id;

CREATE OR REPLACE VIEW v_user_name AS
SELECT u.credential_id,
       COALESCE(CONCAT(a.first_name, ' ', a.last_name), CONCAT(o.first_name, ' ', o.last_name), CONCAT(v.first_name, ' ', v.last_name), u.email) AS full_name
  FROM user_credentials u
  LEFT JOIN admin_accounts a    ON a.credential_id = u.credential_id
  LEFT JOIN operator_accounts o ON o.credential_id = u.credential_id
  LEFT JOIN adviser_accounts v  ON v.credential_id = u.credential_id;
