-- Keeps the old values whenever an admin edits or deletes a test record. Safe to re-run.
-- No foreign key to test_record: the history must outlive a deleted record.
USE bioloop;
CREATE TABLE IF NOT EXISTS test_record_history (
    history_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    test_id    INT UNSIGNED NOT NULL,
    action     VARCHAR(10)  NOT NULL,
    reason     VARCHAR(255) NOT NULL,
    snapshot   TEXT         NOT NULL,
    changed_by INT UNSIGNED NOT NULL,
    changed_at DATETIME     NOT NULL,
    KEY ix_history_test (test_id, history_id)
) ENGINE=InnoDB;
