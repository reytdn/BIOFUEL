-- BioLoop - UPGRADE for an existing database: many-to-many links become associative entities.
-- Run ONCE on a database that was built with the earlier portal.sql (the one with batch_source, pickup_batch_id and
-- delivery_order.bin_id / batch_id / liters). A fresh install does not need it: portal.sql already has the new layout.
-- Back up first (phpMyAdmin > Export). Safe to run twice: the second run finds nothing to change and stops.
--
--   batch_source + pickup_request.pickup_batch_id  ->  batch_pickup      (batch <-> pickup)
--   (new)                                          ->  batch_stage_log   (batch <-> stage, with when and who)
--   delivery_order.bin_id                          ->  delivery_bin      (delivery <-> bin)
--   delivery_order.batch_id                        ->  delivery_batch    (delivery <-> batch)
--   delivery_order.liters                          ->  summed from the lines (view v_delivery_total)
SET NAMES utf8mb4;
USE bioloop;

CREATE TABLE IF NOT EXISTS batch_pickup (
    batch_id  INT UNSIGNED NOT NULL,
    pickup_id INT UNSIGNED NOT NULL,
    liters    DECIMAL(8,2) NOT NULL,
    PRIMARY KEY (batch_id, pickup_id),
    KEY ix_batch_pickup_pickup (pickup_id),
    CONSTRAINT fk_bp_batch  FOREIGN KEY (batch_id)  REFERENCES batch (batch_id) ON DELETE CASCADE,
    CONSTRAINT fk_bp_pickup FOREIGN KEY (pickup_id) REFERENCES pickup_request (pickup_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS batch_stage_log (
    batch_id   INT UNSIGNED     NOT NULL,
    stage_no   TINYINT UNSIGNED NOT NULL,
    entered_at DATETIME         NOT NULL,
    entered_by INT UNSIGNED     NULL,                      -- user_credentials: operator or admin
    PRIMARY KEY (batch_id, stage_no),
    KEY ix_stage_log_stage (stage_no),
    CONSTRAINT fk_bsl_batch FOREIGN KEY (batch_id) REFERENCES batch (batch_id) ON DELETE CASCADE,
    CONSTRAINT fk_bsl_stage FOREIGN KEY (stage_no) REFERENCES batch_stage (stage_no),
    CONSTRAINT fk_bsl_user  FOREIGN KEY (entered_by) REFERENCES user_credentials (credential_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS delivery_bin (
    delivery_id INT UNSIGNED NOT NULL,
    bin_id      INT UNSIGNED NOT NULL,
    liters      DECIMAL(8,2) NOT NULL,                     -- the oil to move from this bin on this order
    PRIMARY KEY (delivery_id, bin_id),
    KEY ix_delivery_bin_bin (bin_id),
    CONSTRAINT fk_dbin_delivery FOREIGN KEY (delivery_id) REFERENCES delivery_order (delivery_id) ON DELETE CASCADE,
    CONSTRAINT fk_dbin_bin      FOREIGN KEY (bin_id)      REFERENCES bin (bin_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS delivery_batch (
    delivery_id INT UNSIGNED NOT NULL,
    batch_id    INT UNSIGNED NOT NULL,
    liters      DECIMAL(8,2) NOT NULL,                     -- the volume of this batch on this order
    PRIMARY KEY (delivery_id, batch_id),
    KEY ix_delivery_batch_batch (batch_id),
    CONSTRAINT fk_dbat_delivery FOREIGN KEY (delivery_id) REFERENCES delivery_order (delivery_id) ON DELETE CASCADE,
    CONSTRAINT fk_dbat_batch    FOREIGN KEY (batch_id)    REFERENCES batch (batch_id)
) ENGINE=InnoDB;

DROP PROCEDURE IF EXISTS bl_migrate_associative;
DELIMITER //
CREATE PROCEDURE bl_migrate_associative()
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pickup_request' AND COLUMN_NAME = 'pickup_batch_id') THEN
        -- batch <-> pickup: each pickup that went into a batch goes in with the litres it collected
        INSERT IGNORE INTO batch_pickup (batch_id, pickup_id, liters)
        SELECT pickup_batch_id, pickup_id, pickup_collected_volume FROM pickup_request WHERE pickup_batch_id IS NOT NULL AND pickup_collected_volume IS NOT NULL;
        ALTER TABLE pickup_request DROP INDEX idx_pickup_batch;
        ALTER TABLE pickup_request DROP COLUMN pickup_batch_id;
    END IF;

    -- batch <-> stage: only what is known is filled in (the intake, and the stage the batch is in now)
    INSERT IGNORE INTO batch_stage_log (batch_id, stage_no, entered_at, entered_by) SELECT batch_id, 0, created_at, created_by FROM batch;
    INSERT IGNORE INTO batch_stage_log (batch_id, stage_no, entered_at, entered_by) SELECT batch_id, stage, updated_at, NULL FROM batch WHERE stage > 0;

    IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'delivery_order' AND COLUMN_NAME = 'bin_id') THEN
        INSERT IGNORE INTO delivery_bin (delivery_id, bin_id, liters) SELECT delivery_id, bin_id, liters FROM delivery_order WHERE bin_id IS NOT NULL;
        INSERT IGNORE INTO delivery_batch (delivery_id, batch_id, liters) SELECT delivery_id, batch_id, liters FROM delivery_order WHERE batch_id IS NOT NULL;
        ALTER TABLE delivery_order DROP FOREIGN KEY fk_delivery_bin;
        ALTER TABLE delivery_order DROP FOREIGN KEY fk_delivery_batch;
        ALTER TABLE delivery_order DROP COLUMN bin_id, DROP COLUMN batch_id, DROP COLUMN liters;
    END IF;

    DROP TABLE IF EXISTS batch_source;
END//
DELIMITER ;
CALL bl_migrate_associative();
DROP PROCEDURE bl_migrate_associative;

-- Source bins of a batch: its pickups added up per bin.
CREATE OR REPLACE VIEW v_batch_source AS
SELECT bp.batch_id, pr.pickup_bin_id AS bin_id, SUM(bp.liters) AS liters
  FROM batch_pickup bp JOIN pickup_request pr ON pr.pickup_id = bp.pickup_id
 GROUP BY bp.batch_id, pr.pickup_bin_id;

-- Litres of a delivery order: the sum of what it carries.
CREATE OR REPLACE VIEW v_delivery_total AS
SELECT d.delivery_id,
       COALESCE((SELECT SUM(liters) FROM delivery_bin   WHERE delivery_id = d.delivery_id), 0) +
       COALESCE((SELECT SUM(liters) FROM delivery_batch WHERE delivery_id = d.delivery_id), 0) AS liters
  FROM delivery_order d;
