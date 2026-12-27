-- BioLoop - upgrade an EXISTING database after the merge. A fresh install does not need this.
--   batch.liters      -> dropped, summed from batch_source (view v_batch)
--   batch_source.id   -> dropped, the key is (batch_id, pickup_id) like every other associative table
-- Order: coming from the older branch, run migrate_testing.sql first, then this file.
-- Back up first. Safe to run twice. It stops without changing anything if a batch's litres disagree with its sources.

SET NAMES utf8mb4;
USE bioloop;

DROP PROCEDURE IF EXISTS bioloop_normalize;
DELIMITER //
CREATE PROCEDURE bioloop_normalize()
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'batch' AND COLUMN_NAME = 'liters') THEN
        IF EXISTS (SELECT 1 FROM batch b
                    WHERE ABS(b.liters - COALESCE((SELECT SUM(s.liters) FROM batch_source s WHERE s.batch_id = b.batch_id), 0)) > 0.01) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Some batch.liters do not match batch_source. Fix those rows, then run again.';
        END IF;
        ALTER TABLE batch DROP COLUMN liters;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'batch_source' AND COLUMN_NAME = 'id') THEN
        ALTER TABLE batch_source DROP COLUMN id, ADD PRIMARY KEY (batch_id, pickup_id), DROP INDEX uq_batch_pickup;
    END IF;
END//
DELIMITER ;
CALL bioloop_normalize();
DROP PROCEDURE bioloop_normalize;

CREATE OR REPLACE VIEW v_batch AS
SELECT b.batch_id, b.batch_code, b.stage, b.created_by, b.created_at, b.updated_at,
       COALESCE((SELECT SUM(s.liters) FROM batch_source s WHERE s.batch_id = b.batch_id), 0) AS liters
  FROM batch b;
