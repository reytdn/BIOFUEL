-- BioLoop - sample accounts and activity for the donor and operator portals (development only).
-- Run once, on a fresh database, after seed_admin.sql and seed.sql (then run seed_testing.sql). Delete these accounts before real use.
--
--   Donor    : donor@bioloop.test     affiliation Restaurant A   password Donor-Loop-2026
--   Donor    : donor2@bioloop.test    affiliation Restaurant B   password Donor-Loop-2026
--   Donor    : donor3@bioloop.test    affiliation NU Canteen     password Donor-Loop-2026
--   Operator : operator@bioloop.test  (no affiliation field)     password Operator-Loop-2026
--   Operator : operator2@bioloop.test (Carlo Ramos)               password Operator-Loop-2026
--   Operator : operator3@bioloop.test (Joy Villanueva)            password Operator-Loop-2026
--
-- The sample history shows the whole flow: sensor detections (deposit) matched to donors' QR scans
-- (donor_deposit), points in the ledger, and one scan still waiting for an operator.

SET NAMES utf8mb4;
USE bioloop;

SET @yy = DATE_FORMAT(CURDATE(), '%y');
SET @t_dep = (SELECT type_id FROM ledger_entry_type WHERE type_name = 'deposit');

INSERT INTO code_counters (counter_key, year_code, last_number) VALUES
('DON', @yy, 3), ('OPR', @yy, 3), ('DEP', @yy, 8), ('UCO', @yy, 3), ('DEL', @yy, 0), ('PU', @yy, 1)
ON DUPLICATE KEY UPDATE last_number = GREATEST(last_number, VALUES(last_number));

INSERT INTO user_credentials (email, password_hash, access_level)
VALUES ('donor@bioloop.test', '$2y$12$vkibEFl9mw09Bwq3JfDDMOLRWFJMPbzW.oJZ9pxWKc.A1pB6i37T.', 'donor');
SET @don1 = LAST_INSERT_ID();
INSERT INTO donor_accounts (credential_id, account_code, first_name, last_name, affiliation_id)
VALUES (@don1, CONCAT('DON-JC', @yy, '001'), 'Juan', 'Cruz', (SELECT affiliation_id FROM affiliation WHERE access_level = 'donor' AND affiliation_name = 'Restaurant A'));

INSERT INTO user_credentials (email, password_hash, access_level)
VALUES ('donor2@bioloop.test', '$2y$12$pQbrj.2I9vk9qNA4UgSM.eHHiKRY6DhX95DCcUpL.lcEh5kI3I4DO', 'donor');
SET @don2 = LAST_INSERT_ID();
INSERT INTO donor_accounts (credential_id, account_code, first_name, last_name, affiliation_id)
VALUES (@don2, CONCAT('DON-AS', @yy, '002'), 'Ana', 'Santos', (SELECT affiliation_id FROM affiliation WHERE access_level = 'donor' AND affiliation_name = 'Restaurant B'));

INSERT INTO user_credentials (email, password_hash, access_level)
VALUES ('donor3@bioloop.test', '$2y$12$cTTAPpqsoH4ik3A4mE4kbefpYcZW2dua8GN74AuTBTNaSadzjcwmC', 'donor');
SET @don3 = LAST_INSERT_ID();
INSERT INTO donor_accounts (credential_id, account_code, first_name, last_name, affiliation_id)
VALUES (@don3, CONCAT('DON-LG', @yy, '003'), 'Liza', 'Garcia', (SELECT affiliation_id FROM affiliation WHERE access_level = 'donor' AND affiliation_name = 'NU Canteen'));

INSERT INTO user_credentials (email, password_hash, access_level)
VALUES ('operator@bioloop.test', '$2y$12$rKm7OgXO/TwpffNNzp2xAORUROU2Frme3jExSo1ghl7UNRfpLVx9y', 'operator');
SET @op = LAST_INSERT_ID();
INSERT INTO operator_accounts (credential_id, account_code, first_name, last_name, affiliation_id)
VALUES (@op, CONCAT('OPR-OP', @yy, '001'), 'Oliver', 'Perez', (SELECT affiliation_id FROM affiliation WHERE access_level = 'operator' AND affiliation_name = 'Operator'));

INSERT INTO user_credentials (email, password_hash, access_level)
VALUES ('operator2@bioloop.test', '$2y$10$XE2n5SECqIkHM4OeKw4db.GCmhLCgJfWz4q741IX1pxYb.Hw0DPGm', 'operator');
INSERT INTO operator_accounts (credential_id, account_code, first_name, last_name, affiliation_id)
VALUES (LAST_INSERT_ID(), CONCAT('OPR-CR', @yy, '002'), 'Carlo', 'Ramos', (SELECT affiliation_id FROM affiliation WHERE access_level = 'operator' AND affiliation_name = 'Operator'));

INSERT INTO user_credentials (email, password_hash, access_level)
VALUES ('operator3@bioloop.test', '$2y$10$OV6H6Kwt5j9OLdWJ5SNH8OS8o6zyxlnAz7.vS/F0ka630PuJ9k8S.', 'operator');
INSERT INTO operator_accounts (credential_id, account_code, first_name, last_name, affiliation_id)
VALUES (LAST_INSERT_ID(), CONCAT('OPR-JV', @yy, '003'), 'Joy', 'Villanueva', (SELECT affiliation_id FROM affiliation WHERE access_level = 'operator' AND affiliation_name = 'Operator'));

SET @b1 = (SELECT bin_id FROM bin WHERE bin_code = 'BIN-001');
SET @b3 = (SELECT bin_id FROM bin WHERE bin_code = 'BIN-003');

-- Verified deposits: the sensor detected the volume, the donor's scan was matched to it by the operator.
INSERT INTO deposit (bin_id, deposit_volume, deposited_at) VALUES (@b1, 5.7, NOW() - INTERVAL 24 DAY);
SET @dep = LAST_INSERT_ID();
INSERT INTO donor_deposit (entry_code, donor_id, bin_id, scanned_at, status, deposit_id, reviewed_at, reviewed_by)
VALUES (CONCAT('DEP-', @yy, '-000001'), @don1, @b1, NOW() - INTERVAL 24 DAY - INTERVAL 2 MINUTE, 'verified', @dep, NOW() - INTERVAL 24 DAY, @op);
INSERT INTO point_ledger (donor_id, type_id, delta, reason, reference, created_at) VALUES (@don1, @t_dep, 57, 'Deposit verified', CONCAT('DEP-', @yy, '-000001'), NOW() - INTERVAL 24 DAY);

INSERT INTO deposit (bin_id, deposit_volume, deposited_at) VALUES (@b1, 8.4, NOW() - INTERVAL 20 DAY);
SET @dep = LAST_INSERT_ID();
INSERT INTO donor_deposit (entry_code, donor_id, bin_id, scanned_at, status, deposit_id, reviewed_at, reviewed_by)
VALUES (CONCAT('DEP-', @yy, '-000002'), @don2, @b1, NOW() - INTERVAL 20 DAY - INTERVAL 2 MINUTE, 'verified', @dep, NOW() - INTERVAL 20 DAY, @op);
INSERT INTO point_ledger (donor_id, type_id, delta, reason, reference, created_at) VALUES (@don2, @t_dep, 84, 'Deposit verified', CONCAT('DEP-', @yy, '-000002'), NOW() - INTERVAL 20 DAY);

INSERT INTO deposit (bin_id, deposit_volume, deposited_at) VALUES (@b1, 4.1, NOW() - INTERVAL 14 DAY);
SET @dep = LAST_INSERT_ID();
INSERT INTO donor_deposit (entry_code, donor_id, bin_id, scanned_at, status, deposit_id, reviewed_at, reviewed_by)
VALUES (CONCAT('DEP-', @yy, '-000003'), @don1, @b1, NOW() - INTERVAL 14 DAY - INTERVAL 2 MINUTE, 'verified', @dep, NOW() - INTERVAL 14 DAY, @op);
INSERT INTO point_ledger (donor_id, type_id, delta, reason, reference, created_at) VALUES (@don1, @t_dep, 41, 'Deposit verified', CONCAT('DEP-', @yy, '-000003'), NOW() - INTERVAL 14 DAY);

INSERT INTO deposit (bin_id, deposit_volume, deposited_at) VALUES (@b3, 6.2, NOW() - INTERVAL 9 DAY);
SET @dep = LAST_INSERT_ID();
INSERT INTO donor_deposit (entry_code, donor_id, bin_id, scanned_at, status, deposit_id, reviewed_at, reviewed_by)
VALUES (CONCAT('DEP-', @yy, '-000004'), @don3, @b3, NOW() - INTERVAL 9 DAY - INTERVAL 2 MINUTE, 'verified', @dep, NOW() - INTERVAL 9 DAY, @op);
INSERT INTO point_ledger (donor_id, type_id, delta, reason, reference, created_at) VALUES (@don3, @t_dep, 62, 'Deposit verified', CONCAT('DEP-', @yy, '-000004'), NOW() - INTERVAL 9 DAY);

INSERT INTO deposit (bin_id, deposit_volume, deposited_at) VALUES (@b1, 4.9, NOW() - INTERVAL 6 DAY);
SET @dep = LAST_INSERT_ID();
INSERT INTO donor_deposit (entry_code, donor_id, bin_id, scanned_at, status, deposit_id, reviewed_at, reviewed_by)
VALUES (CONCAT('DEP-', @yy, '-000005'), @don1, @b1, NOW() - INTERVAL 6 DAY - INTERVAL 2 MINUTE, 'verified', @dep, NOW() - INTERVAL 6 DAY, @op);
INSERT INTO point_ledger (donor_id, type_id, delta, reason, reference, created_at) VALUES (@don1, @t_dep, 49, 'Deposit verified', CONCAT('DEP-', @yy, '-000005'), NOW() - INTERVAL 6 DAY);

INSERT INTO deposit (bin_id, deposit_volume, deposited_at) VALUES (@b3, 7.5, NOW() - INTERVAL 3 DAY);
SET @dep = LAST_INSERT_ID();
INSERT INTO donor_deposit (entry_code, donor_id, bin_id, scanned_at, status, deposit_id, reviewed_at, reviewed_by)
VALUES (CONCAT('DEP-', @yy, '-000006'), @don2, @b3, NOW() - INTERVAL 3 DAY - INTERVAL 2 MINUTE, 'verified', @dep, NOW() - INTERVAL 3 DAY, @op);
INSERT INTO point_ledger (donor_id, type_id, delta, reason, reference, created_at) VALUES (@don2, @t_dep, 75, 'Deposit verified', CONCAT('DEP-', @yy, '-000006'), NOW() - INTERVAL 3 DAY);

INSERT INTO deposit (bin_id, deposit_volume, deposited_at) VALUES (@b1, 13.2, NOW() - INTERVAL 1 DAY);
SET @dep = LAST_INSERT_ID();
INSERT INTO donor_deposit (entry_code, donor_id, bin_id, scanned_at, status, deposit_id, reviewed_at, reviewed_by)
VALUES (CONCAT('DEP-', @yy, '-000007'), @don1, @b1, NOW() - INTERVAL 1 DAY - INTERVAL 2 MINUTE, 'verified', @dep, NOW() - INTERVAL 1 DAY, @op);
INSERT INTO point_ledger (donor_id, type_id, delta, reason, reference, created_at) VALUES (@don1, @t_dep, 132, 'Deposit verified', CONCAT('DEP-', @yy, '-000007'), NOW() - INTERVAL 1 DAY);

-- One scan still waiting (20 minutes ago). Two detections at BIN-001 could match it: the operator picks the right one.
INSERT INTO deposit (bin_id, deposit_volume, deposited_at) VALUES (@b1, 4.80, NOW() - INTERVAL 45 MINUTE);
INSERT INTO deposit (bin_id, deposit_volume, deposited_at) VALUES (@b1, 3.40, NOW() - INTERVAL 18 MINUTE);
INSERT INTO donor_deposit (entry_code, donor_id, bin_id, scanned_at, status)
VALUES (CONCAT('DEP-', @yy, '-000008'), @don1, @b1, NOW() - INTERVAL 20 MINUTE, 'pending');

INSERT INTO notification (donor_id, kind, title, body, created_at) VALUES
(@don1, 'points',   '+132 BioPoints credited', CONCAT('Your deposit DEP-', @yy, '-000007 (13.2 L) was verified.'), NOW() - INTERVAL 1 DAY),
(@don1, 'deposits', 'Scan recorded',           CONCAT('DEP-', @yy, '-000008 at BIN-001 is waiting for verification.'), NOW() - INTERVAL 20 MINUTE);

-- Three sample batches, all created at Intake (stage 0). Their pickups come from seed_operator.sql and their lab results from seed_testing.sql.
INSERT INTO batch (batch_code, liters, stage, created_by, created_at, updated_at) VALUES
(CONCAT('UCO-', @yy, '-0001'), 60.00, 0, @op, NOW() - INTERVAL 4 DAY, NOW() - INTERVAL 4 DAY),
(CONCAT('UCO-', @yy, '-0002'), 55.00, 0, @op, NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 2 DAY),
(CONCAT('UCO-', @yy, '-0003'), 40.00, 0, @op, NOW() - INTERVAL 2 HOUR, NOW() - INTERVAL 2 HOUR);

-- No sample delivery order (seed_batch_profile.sql releases UCO-0001 later, so one can be created by hand).

-- A collection an operator logged: the bin was emptied five days ago.
INSERT INTO pickup_request (pickup_code, pickup_bin_id, pickup_requester_id, pickup_status, pickup_load_volume,
                            pickup_requested_at, pickup_scheduled_time, pickup_collected_time, pickup_collected_by, pickup_collected_volume)
VALUES (CONCAT('PU-', @yy, '-0001'), @b1, @op, 'collected', 120.00,
        NOW() - INTERVAL 5 DAY, NOW() - INTERVAL 5 DAY, NOW() - INTERVAL 5 DAY, @op, 120.00);
