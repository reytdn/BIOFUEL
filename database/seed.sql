-- BioLoop - sample data for the 3 test bins.
-- WARNING: this wipes location, bin, deposit and pickup_request first (dev only).
-- Coordinates are approximate placeholders: replace them with the real spots.

USE bioloop;

-- DELETE (child tables first) instead of TRUNCATE, because MySQL refuses to
-- TRUNCATE a table that foreign keys point to, even with checks switched off.
DELETE FROM pickup_request;
DELETE FROM deposit;
DELETE FROM bin;
DELETE FROM location;
ALTER TABLE pickup_request AUTO_INCREMENT = 1;
ALTER TABLE deposit        AUTO_INCREMENT = 1;
ALTER TABLE location       AUTO_INCREMENT = 1;

INSERT INTO location (location_id, location_name, address, latitude, longitude) VALUES
(1, 'NU Bacolod Collection Site', NULL, 10.676500, 122.945500),
(2, 'Bacolod City Plaza Hub',     NULL, 10.667000, 122.950000),
(3, 'Talisay Bio Refinery Drop',  NULL, 10.744000, 122.969000);

INSERT INTO bin (bin_id, location_id, bin_sensor, bin_status, bin_capacity, bin_current_volume, bin_current_moisture, bin_temperature) VALUES
('BIN-001', 1, 'ESP32', 'online',  200.00, 134.00, 1.38, 28.4),   -- 67%, 122.61 kg
('BIN-002', 2, 'ESP32', 'offline', 200.00,  80.00, 3.00, 29.3),   -- 40%,  73.20 kg
('BIN-003', 3, 'ESP32', 'online',  200.00, 178.00, 1.40, 27.9);   -- 89%, 162.87 kg (near capacity)

-- Only one sample deposit for now (real deposit data comes later).
-- Dated one minute ago so it always shows under "Today" when you import.
INSERT INTO deposit (deposited_bin_id, deposit_source, deposit_volume, deposited_at) VALUES
('BIN-001', 'Restaurant A', 2.62, NOW() - INTERVAL 1 MINUTE);   -- 2.40 kg
