-- BioLoop - UPGRADE for an existing database: 3-stage batches, batch_source, test_record and test_remark.
-- A FRESH install does not need this file: portal.sql already has the final layout.
-- Run ONCE (after portal.sql) on a database built from an earlier version. Back up first (phpMyAdmin > Export).
-- Safe to run twice: every step checks whether it is still needed.
--
-- What it does
--   batch_pickup (batch <-> pickup, with litres)  ->  batch_source (same columns): the rows are copied with their litres
--   7 batch stages (Intake ... Released)          ->  3: Intake (0), Processing (1, everything in between), Release (2)
--   batch.ffa_pct                                 ->  dropped: FFA is a test record now
--   batch.created_by                              ->  may be any operator or admin account (user_credentials)
--   test_result + feedstock_test + b100_test + blend_test + their views
--                                                 ->  dropped. They were a different testing model: their rows are NOT carried
--                                                     over (record the results again as test_record rows)
--   test_record.remarks (an earlier draft)        ->  moved into test_remark, then dropped
--   batch.feedstock_appearance / biodiesel_liters / glycerol_liters and the batch_process_step table  ->  added (batch profile)
--
-- HOW TESTING WORKS
--   batch_source  which pickups a batch was made from. The bin(s) a batch came from are never stored: they are pickup_request.pickup_bin_id.
--   test_record   one lab result on one batch. Pass or fail is NOT stored: it is worked out from test_result, test_limit and
--                 limit_type (test_status_sql() in includes/testing.php).
--   test_remark   the comments on a test record: many per record, each with the account that wrote it.

SET NAMES utf8mb4;
USE bioloop;

CREATE TABLE IF NOT EXISTS batch_source (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    batch_id  INT UNSIGNED NOT NULL,
    pickup_id INT UNSIGNED NOT NULL,
    liters    DECIMAL(8,2) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_batch_pickup (batch_id, pickup_id),
    KEY ix_source_pickup (pickup_id),
    CONSTRAINT ck_source_liters CHECK (liters > 0),
    CONSTRAINT fk_source_batch  FOREIGN KEY (batch_id)  REFERENCES batch (batch_id) ON DELETE CASCADE,
    CONSTRAINT fk_source_pickup FOREIGN KEY (pickup_id) REFERENCES pickup_request (pickup_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS test_record (
    test_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    test_code       VARCHAR(11)  NOT NULL,
    tested_batch_id INT UNSIGNED NOT NULL,
    test_category   ENUM('Feedstock','Biodiesel','Engine','Emissions') NOT NULL,
    biodiesel_blend ENUM('B5','B10','B20','B100') NULL,
    test_parameter  VARCHAR(80)  NOT NULL,
    test_result     DECIMAL(12,4) NOT NULL,
    test_unit       VARCHAR(20)  NOT NULL,
    test_limit      DECIMAL(12,4) NOT NULL,
    limit_unit      VARCHAR(20)  NOT NULL,
    limit_type      ENUM('max','min') NOT NULL,
    test_method     VARCHAR(80)  NOT NULL,
    test_standard   VARCHAR(40)  NOT NULL,
    attached_file   VARCHAR(255) NULL,
    created_by      INT UNSIGNED NOT NULL,
    created_at      DATETIME     NOT NULL,
    updated_at      DATETIME     NOT NULL,
    PRIMARY KEY (test_id),
    UNIQUE KEY uq_test_code (test_code),
    KEY ix_test_batch (tested_batch_id),
    KEY ix_test_filter (test_category, created_at),
    CONSTRAINT fk_trec_batch   FOREIGN KEY (tested_batch_id) REFERENCES batch (batch_id),
    CONSTRAINT fk_trec_creator FOREIGN KEY (created_by)      REFERENCES user_credentials (credential_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS test_remark (
    remark_id  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    test_id    INT UNSIGNED  NOT NULL,
    author_id  INT UNSIGNED  NOT NULL,
    body       VARCHAR(1000) NOT NULL,
    created_at DATETIME      NOT NULL,
    PRIMARY KEY (remark_id),
    KEY ix_remark_test (test_id, created_at),
    CONSTRAINT fk_remark_test   FOREIGN KEY (test_id)   REFERENCES test_record (test_id),
    CONSTRAINT fk_remark_author FOREIGN KEY (author_id) REFERENCES user_credentials (credential_id)
) ENGINE=InnoDB;

-- Batch profile: what was done to a batch (see the batch profile note in portal.sql)
CREATE TABLE IF NOT EXISTS batch_process_step (
    step_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    batch_id     INT UNSIGNED NOT NULL,
    step         ENUM('esterification','transesterification') NOT NULL,
    catalyst     VARCHAR(40)  NOT NULL,                    -- e.g. 'H2SO4', 'KOH'
    catalyst_g   DECIMAL(8,2) NOT NULL,                    -- grams
    alcohol      VARCHAR(40)  NOT NULL,                    -- e.g. 'Methanol'
    alcohol_l    DECIMAL(8,2) NOT NULL,                    -- litres
    ffa_after    DECIMAL(6,3) NULL,                        -- esterification only: FFA % after pre-treatment
    molar_ratio  DECIMAL(5,2) NULL,                        -- transesterification only: alcohol to oil, 6.00 = 6:1
    temperature_c DECIMAL(5,1) NULL,                       -- transesterification only
    duration_min SMALLINT UNSIGNED NULL,                   -- transesterification only: reaction time
    agitation_rpm SMALLINT UNSIGNED NULL,                  -- transesterification only
    settling_h   DECIMAL(4,1) NULL,                        -- transesterification only
    recorded_by  INT UNSIGNED NOT NULL,                    -- the operator or admin (user_credentials)
    recorded_at  DATETIME     NOT NULL,
    PRIMARY KEY (step_id),
    UNIQUE KEY uq_batch_step (batch_id, step),
    CONSTRAINT ck_step_amounts CHECK (catalyst_g >= 0 AND alcohol_l >= 0),
    CONSTRAINT ck_step_ester   CHECK (step = 'esterification' OR ffa_after IS NULL),
    CONSTRAINT ck_step_trans   CHECK (step = 'transesterification' OR (molar_ratio IS NULL AND temperature_c IS NULL AND duration_min IS NULL AND agitation_rpm IS NULL AND settling_h IS NULL)),
    CONSTRAINT fk_step_batch FOREIGN KEY (batch_id)    REFERENCES batch (batch_id) ON DELETE CASCADE,
    CONSTRAINT fk_step_user  FOREIGN KEY (recorded_by) REFERENCES user_credentials (credential_id)
) ENGINE=InnoDB;

DROP PROCEDURE IF EXISTS bl_migrate_testing;
DELIMITER //
CREATE PROCEDURE bl_migrate_testing()
BEGIN
    DECLARE stages INT DEFAULT 0;
    DECLARE has_ffa INT DEFAULT 0;

    -- a batch_source from the previous draft had no litres: add the column (a batch's litres, split equally between its pickups)
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'batch_source' AND COLUMN_NAME = 'liters') THEN
        ALTER TABLE batch_source ADD COLUMN liters DECIMAL(8,2) NOT NULL DEFAULT 0;
        UPDATE batch_source bs JOIN batch b ON b.batch_id = bs.batch_id
           SET bs.liters = ROUND(b.liters / (SELECT COUNT(*) FROM (SELECT batch_id FROM batch_source) x WHERE x.batch_id = bs.batch_id), 2);
        ALTER TABLE batch_source MODIFY liters DECIMAL(8,2) NOT NULL;
    END IF;

    -- batch <-> pickup: keep the link and its litres
    IF EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'batch_pickup') THEN
        INSERT IGNORE INTO batch_source (batch_id, pickup_id, liters) SELECT batch_id, pickup_id, liters FROM batch_pickup;
        DROP TABLE batch_pickup;
    END IF;

    -- 7 stages -> 3
    IF EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'batch_stage') THEN
        SELECT COUNT(*) INTO stages FROM batch_stage;
    END IF;
    SELECT COUNT(*) INTO has_ffa FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'batch' AND COLUMN_NAME = 'ffa_pct';
    IF stages > 3 OR has_ffa > 0 THEN
        UPDATE batch SET stage = CASE WHEN stage = 0 THEN 0 WHEN stage >= 6 THEN 2 ELSE 1 END;
    END IF;
    IF has_ffa > 0 THEN
        ALTER TABLE batch DROP COLUMN ffa_pct;
    END IF;
    IF stages > 3 THEN
        IF EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'batch_stage_log') THEN
            DELETE FROM batch_stage_log WHERE stage_no IN (2, 3, 4, 5);
            UPDATE batch_stage_log SET stage_no = 2 WHERE stage_no = 6;
        END IF;
        DELETE FROM batch_stage WHERE stage_no > 2;
        UPDATE batch_stage SET stage_name = 'Processing' WHERE stage_no = 1;
        UPDATE batch_stage SET stage_name = 'Release'    WHERE stage_no = 2;
    END IF;

    -- batch.created_by: operator accounts -> any account
    IF EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'batch' AND CONSTRAINT_NAME = 'fk_batch_operator') THEN
        ALTER TABLE batch DROP FOREIGN KEY fk_batch_operator;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'batch' AND CONSTRAINT_NAME = 'fk_batch_creator') THEN
        ALTER TABLE batch ADD CONSTRAINT fk_batch_creator FOREIGN KEY (created_by) REFERENCES user_credentials (credential_id);
    END IF;

    -- the earlier testing model
    DROP VIEW IF EXISTS v_test_detail;
    DROP VIEW IF EXISTS v_batch_ffa;
    DROP TABLE IF EXISTS feedstock_test;
    DROP TABLE IF EXISTS b100_test;
    DROP TABLE IF EXISTS blend_test;
    DROP TABLE IF EXISTS test_result;

    -- an earlier draft kept one `remarks` text on the record
    IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_record' AND COLUMN_NAME = 'remarks') THEN
        INSERT INTO test_remark (test_id, author_id, body, created_at)
        SELECT test_id, created_by, remarks, created_at FROM test_record WHERE remarks IS NOT NULL AND remarks <> '';
        ALTER TABLE test_record DROP COLUMN remarks;
    END IF;

    -- Delivery orders are for released batches going to pilot recipients only. Bin collections are pickups,
    -- so any inbound (bin -> hub) order, its lines, and the hub "recipient" are removed.
    IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'delivery_order' AND COLUMN_NAME = 'order_type') THEN
        DELETE FROM delivery_order WHERE order_type = 'inbound';
        ALTER TABLE delivery_order DROP COLUMN order_type;
    END IF;
    DROP VIEW IF EXISTS v_delivery_total;
    DROP TABLE IF EXISTS delivery_bin;
    IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'recipient' AND COLUMN_NAME = 'recipient_type') THEN
        DELETE FROM recipient WHERE recipient_type = 'hub' AND recipient_id NOT IN (SELECT recipient_id FROM delivery_order);
        ALTER TABLE recipient DROP COLUMN recipient_type;
    END IF;

    -- 'missed' is replaced by "late" (an open pickup past its planned time, worked out from the dates) and 'cancelled' (closed by an admin or operator).
    IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pickup_request' AND COLUMN_NAME = 'pickup_status' AND COLUMN_TYPE LIKE '%missed%') THEN
        ALTER TABLE pickup_request MODIFY pickup_status ENUM('scheduled','en_route','collected','missed','cancelled') NOT NULL DEFAULT 'scheduled';
        UPDATE pickup_request SET pickup_status = 'cancelled' WHERE pickup_status = 'missed';
        ALTER TABLE pickup_request MODIFY pickup_status ENUM('scheduled','en_route','collected','cancelled') NOT NULL DEFAULT 'scheduled';
    END IF;

    -- A pickup ends when it is collected; this column was never filled and read like a delivery timestamp.
    IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pickup_request' AND COLUMN_NAME = 'pickup_delivered_time') THEN
        ALTER TABLE pickup_request DROP COLUMN pickup_delivered_time;
    END IF;
    -- Batch profile: appearance and yields on the batch (all NULL until an operator records them).
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'batch' AND COLUMN_NAME = 'feedstock_appearance') THEN
        ALTER TABLE batch ADD COLUMN feedstock_appearance VARCHAR(40) NULL AFTER stage,
                          ADD COLUMN biodiesel_liters DECIMAL(8,2) NULL AFTER feedstock_appearance,
                          ADD COLUMN glycerol_liters DECIMAL(8,2) NULL AFTER biodiesel_liters;
        ALTER TABLE batch ADD CONSTRAINT ck_batch_yield CHECK ((biodiesel_liters IS NULL OR biodiesel_liters >= 0) AND (glycerol_liters IS NULL OR glycerol_liters >= 0));
    END IF;
END //
DELIMITER ;
CALL bl_migrate_testing();
DROP PROCEDURE bl_migrate_testing;

-- Source bins of a batch: the bins of the pickups it was made from.
CREATE OR REPLACE VIEW v_batch_source AS
SELECT DISTINCT bs.batch_id, pr.pickup_bin_id AS bin_id
  FROM batch_source bs JOIN pickup_request pr ON pr.pickup_id = bs.pickup_id;

CREATE OR REPLACE VIEW v_pickup_remaining AS
SELECT p.pickup_id, p.pickup_collected_volume AS collected,
       COALESCE(SUM(bs.liters), 0) AS used,
       p.pickup_collected_volume - COALESCE(SUM(bs.liters), 0) AS remaining
  FROM pickup_request p LEFT JOIN batch_source bs ON bs.pickup_id = p.pickup_id
 WHERE p.pickup_status = 'collected' AND p.pickup_collected_volume IS NOT NULL
 GROUP BY p.pickup_id, p.pickup_collected_volume;

CREATE OR REPLACE VIEW v_delivery_total AS
SELECT d.delivery_id,
       COALESCE((SELECT SUM(liters) FROM delivery_batch WHERE delivery_id = d.delivery_id), 0) AS liters
  FROM delivery_order d;
