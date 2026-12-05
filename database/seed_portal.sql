-- BioLoop - sample accounts and activity for the donor and operator portals (development only).
-- Run LAST, once, on a fresh database. Delete these accounts before real use.
--
--   Donor    : donor@bioloop.test     affiliation Restaurant A   password Donor-Loop-2026
--   Donor    : donor2@bioloop.test    affiliation Restaurant B   password Donor-Loop-2026
--   Donor    : donor3@bioloop.test    affiliation NU Canteen     password Donor-Loop-2026
--   Operator : operator@bioloop.test  (no affiliation field)     password Operator-Loop-2026

SET NAMES utf8mb4;
USE bioloop;

INSERT INTO account_counters (access_level, year_code, last_number) VALUES ('donor', '26', 3), ('operator', '26', 1)
ON DUPLICATE KEY UPDATE last_number = GREATEST(last_number, VALUES(last_number));

INSERT INTO user_credentials (account_id, email, password_hash, access_level)
VALUES ('DON-JC26001', 'donor@bioloop.test', '$2y$12$vkibEFl9mw09Bwq3JfDDMOLRWFJMPbzW.oJZ9pxWKc.A1pB6i37T.', 'donor');
INSERT INTO donor_accounts (donor_id, first_name, last_name, affiliation_id)
VALUES ('DON-JC26001', 'Juan', 'Cruz', (SELECT affiliation_id FROM affiliation WHERE access_level = 'donor' AND affiliation_name = 'Restaurant A'));

INSERT INTO user_credentials (account_id, email, password_hash, access_level)
VALUES ('DON-AS26002', 'donor2@bioloop.test', '$2y$12$pQbrj.2I9vk9qNA4UgSM.eHHiKRY6DhX95DCcUpL.lcEh5kI3I4DO', 'donor');
INSERT INTO donor_accounts (donor_id, first_name, last_name, affiliation_id)
VALUES ('DON-AS26002', 'Ana', 'Santos', (SELECT affiliation_id FROM affiliation WHERE access_level = 'donor' AND affiliation_name = 'Restaurant B'));

INSERT INTO user_credentials (account_id, email, password_hash, access_level)
VALUES ('DON-LG26003', 'donor3@bioloop.test', '$2y$12$cTTAPpqsoH4ik3A4mE4kbefpYcZW2dua8GN74AuTBTNaSadzjcwmC', 'donor');
INSERT INTO donor_accounts (donor_id, first_name, last_name, affiliation_id)
VALUES ('DON-LG26003', 'Liza', 'Garcia', (SELECT affiliation_id FROM affiliation WHERE access_level = 'donor' AND affiliation_name = 'NU Canteen'));

INSERT INTO user_credentials (account_id, email, password_hash, access_level)
VALUES ('OPR-OP26001', 'operator@bioloop.test', '$2y$12$rKm7OgXO/TwpffNNzp2xAORUROU2Frme3jExSo1ghl7UNRfpLVx9y', 'operator');
INSERT INTO operator_accounts (operator_id, first_name, last_name, affiliation_id)
VALUES ('OPR-OP26001', 'Oliver', 'Perez', (SELECT affiliation_id FROM affiliation WHERE access_level = 'operator' AND affiliation_name = 'Operator'));

INSERT INTO deposit (deposited_bin_id, deposit_source, deposit_volume, deposited_at)
SELECT 'BIN-001', f.affiliation_name, 5.7, NOW() - INTERVAL 24 DAY
  FROM donor_accounts a JOIN affiliation f ON f.affiliation_id = a.affiliation_id WHERE a.donor_id = 'DON-JC26001';
INSERT INTO donor_deposit (entry_id, donor_id, bin_id, liters, status, points, deposit_id, created_at, reviewed_at, reviewed_by)
VALUES (1, 'DON-JC26001', 'BIN-001', 5.7, 'verified', 57, LAST_INSERT_ID(), NOW() - INTERVAL 24 DAY, NOW() - INTERVAL 24 DAY, 'OPR-OP26001');
INSERT INTO point_ledger (donor_id, delta, reason, reference, created_at) VALUES ('DON-JC26001', 57, 'Deposit verified', 'DEP-0001', NOW() - INTERVAL 24 DAY);

INSERT INTO deposit (deposited_bin_id, deposit_source, deposit_volume, deposited_at)
SELECT 'BIN-001', f.affiliation_name, 8.4, NOW() - INTERVAL 20 DAY
  FROM donor_accounts a JOIN affiliation f ON f.affiliation_id = a.affiliation_id WHERE a.donor_id = 'DON-AS26002';
INSERT INTO donor_deposit (entry_id, donor_id, bin_id, liters, status, points, deposit_id, created_at, reviewed_at, reviewed_by)
VALUES (2, 'DON-AS26002', 'BIN-001', 8.4, 'verified', 84, LAST_INSERT_ID(), NOW() - INTERVAL 20 DAY, NOW() - INTERVAL 20 DAY, 'OPR-OP26001');
INSERT INTO point_ledger (donor_id, delta, reason, reference, created_at) VALUES ('DON-AS26002', 84, 'Deposit verified', 'DEP-0002', NOW() - INTERVAL 20 DAY);

INSERT INTO deposit (deposited_bin_id, deposit_source, deposit_volume, deposited_at)
SELECT 'BIN-001', f.affiliation_name, 4.1, NOW() - INTERVAL 14 DAY
  FROM donor_accounts a JOIN affiliation f ON f.affiliation_id = a.affiliation_id WHERE a.donor_id = 'DON-JC26001';
INSERT INTO donor_deposit (entry_id, donor_id, bin_id, liters, status, points, deposit_id, created_at, reviewed_at, reviewed_by)
VALUES (3, 'DON-JC26001', 'BIN-001', 4.1, 'verified', 41, LAST_INSERT_ID(), NOW() - INTERVAL 14 DAY, NOW() - INTERVAL 14 DAY, 'OPR-OP26001');
INSERT INTO point_ledger (donor_id, delta, reason, reference, created_at) VALUES ('DON-JC26001', 41, 'Deposit verified', 'DEP-0003', NOW() - INTERVAL 14 DAY);

INSERT INTO deposit (deposited_bin_id, deposit_source, deposit_volume, deposited_at)
SELECT 'BIN-003', f.affiliation_name, 6.2, NOW() - INTERVAL 9 DAY
  FROM donor_accounts a JOIN affiliation f ON f.affiliation_id = a.affiliation_id WHERE a.donor_id = 'DON-LG26003';
INSERT INTO donor_deposit (entry_id, donor_id, bin_id, liters, status, points, deposit_id, created_at, reviewed_at, reviewed_by)
VALUES (4, 'DON-LG26003', 'BIN-003', 6.2, 'verified', 62, LAST_INSERT_ID(), NOW() - INTERVAL 9 DAY, NOW() - INTERVAL 9 DAY, 'OPR-OP26001');
INSERT INTO point_ledger (donor_id, delta, reason, reference, created_at) VALUES ('DON-LG26003', 62, 'Deposit verified', 'DEP-0004', NOW() - INTERVAL 9 DAY);

INSERT INTO deposit (deposited_bin_id, deposit_source, deposit_volume, deposited_at)
SELECT 'BIN-001', f.affiliation_name, 4.9, NOW() - INTERVAL 6 DAY
  FROM donor_accounts a JOIN affiliation f ON f.affiliation_id = a.affiliation_id WHERE a.donor_id = 'DON-JC26001';
INSERT INTO donor_deposit (entry_id, donor_id, bin_id, liters, status, points, deposit_id, created_at, reviewed_at, reviewed_by)
VALUES (5, 'DON-JC26001', 'BIN-001', 4.9, 'verified', 49, LAST_INSERT_ID(), NOW() - INTERVAL 6 DAY, NOW() - INTERVAL 6 DAY, 'OPR-OP26001');
INSERT INTO point_ledger (donor_id, delta, reason, reference, created_at) VALUES ('DON-JC26001', 49, 'Deposit verified', 'DEP-0005', NOW() - INTERVAL 6 DAY);

INSERT INTO deposit (deposited_bin_id, deposit_source, deposit_volume, deposited_at)
SELECT 'BIN-003', f.affiliation_name, 7.5, NOW() - INTERVAL 3 DAY
  FROM donor_accounts a JOIN affiliation f ON f.affiliation_id = a.affiliation_id WHERE a.donor_id = 'DON-AS26002';
INSERT INTO donor_deposit (entry_id, donor_id, bin_id, liters, status, points, deposit_id, created_at, reviewed_at, reviewed_by)
VALUES (6, 'DON-AS26002', 'BIN-003', 7.5, 'verified', 75, LAST_INSERT_ID(), NOW() - INTERVAL 3 DAY, NOW() - INTERVAL 3 DAY, 'OPR-OP26001');
INSERT INTO point_ledger (donor_id, delta, reason, reference, created_at) VALUES ('DON-AS26002', 75, 'Deposit verified', 'DEP-0006', NOW() - INTERVAL 3 DAY);

INSERT INTO deposit (deposited_bin_id, deposit_source, deposit_volume, deposited_at)
SELECT 'BIN-001', f.affiliation_name, 13.2, NOW() - INTERVAL 1 DAY
  FROM donor_accounts a JOIN affiliation f ON f.affiliation_id = a.affiliation_id WHERE a.donor_id = 'DON-JC26001';
INSERT INTO donor_deposit (entry_id, donor_id, bin_id, liters, status, points, deposit_id, created_at, reviewed_at, reviewed_by)
VALUES (7, 'DON-JC26001', 'BIN-001', 13.2, 'verified', 132, LAST_INSERT_ID(), NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 1 DAY, 'OPR-OP26001');
INSERT INTO point_ledger (donor_id, delta, reason, reference, created_at) VALUES ('DON-JC26001', 132, 'Deposit verified', 'DEP-0007', NOW() - INTERVAL 1 DAY);

INSERT INTO donor_deposit (entry_id, donor_id, bin_id, liters, status, created_at)
VALUES (8, 'DON-JC26001', 'BIN-001', 3.4, 'pending', NOW() - INTERVAL 20 MINUTE);

INSERT INTO notification (donor_id, kind, title, body, created_at) VALUES
('DON-JC26001', 'points',   '+132 BioPoints credited', 'Your deposit DEP-0007 (13.2 L) was verified.', NOW() - INTERVAL 1 DAY),
('DON-JC26001', 'deposits', 'Deposit recorded', 'DEP-0008 (3.4 L) is waiting for verification.', NOW() - INTERVAL 20 MINUTE);

INSERT INTO batch (liters, stage, ffa_pct, created_by, created_at, updated_at) VALUES
(40.00, 0, NULL, 'OPR-OP26001', NOW(), NOW()),
(55.00, 2, NULL, 'OPR-OP26001', NOW() - INTERVAL 2 DAY, NOW()),
(60.00, 5, 1.90, 'OPR-OP26001', NOW() - INTERVAL 6 DAY, NOW());

INSERT INTO delivery_order (destination, liters, status, scheduled_date, created_by) VALUES
('Talisay Bio Refinery Drop', 55.00, 'in_transit', CURDATE(), 'OPR-OP26001');
