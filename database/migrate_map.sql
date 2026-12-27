-- Run ONCE (import after the seed files, or on an existing database after a backup).
-- A recipient's address and coordinates live in `location`, the same table the bins use (3NF).
USE bioloop;
ALTER TABLE recipient
    ADD COLUMN location_id INT UNSIGNED NULL,
    ADD CONSTRAINT fk_recipient_location FOREIGN KEY (location_id) REFERENCES location (location_id);

-- SAMPLE coordinates: replace them with the real addresses.
INSERT INTO location (location_name, latitude, longitude) VALUES ('Barangay generator set (sample)', 10.660000, 122.962000);
UPDATE recipient SET location_id = LAST_INSERT_ID() WHERE recipient_name = 'Barangay generator set';
INSERT INTO location (location_name, latitude, longitude) VALUES ('Farm cooperative (sample)', 10.655000, 122.975000);
UPDATE recipient SET location_id = LAST_INSERT_ID() WHERE recipient_name = 'Farm cooperative';
