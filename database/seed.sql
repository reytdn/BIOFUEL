-- BioLoop - sample locations and the 3 test bins.
-- First install only (run once, before seed_portal.sql). Running it a second time stops with a
-- "duplicate entry" error on purpose, so it can never wipe live data.
-- Coordinates are approximate placeholders: replace them with the real spots.

USE bioloop;

INSERT INTO location (location_id, location_name, address, latitude, longitude) VALUES
(1, 'NU Bacolod Collection Site', NULL, 10.676500, 122.945500),
(2, 'Bacolod City Plaza Hub',     NULL, 10.667000, 122.950000),
(3, 'Talisay Bio Refinery Drop',  NULL, 10.744000, 122.969000);

INSERT INTO bin (bin_code, location_id, bin_sensor, bin_status, bin_capacity, bin_current_volume, bin_current_moisture, bin_temperature) VALUES
('BIN-001', 1, 'ESP32', 'online',  200.00, 134.00, 1.38, 28.4),   -- 67%, 122.61 kg
('BIN-002', 2, 'ESP32', 'offline', 200.00,  80.00, 3.00, 29.3),   -- 40%,  73.20 kg
('BIN-003', 3, 'ESP32', 'online',  200.00, 178.00, 1.40, 27.9);   -- 89%, 162.87 kg (near capacity)

-- One detected deposit, one minute ago. It is raw sensor data: no donor is linked, so Bin Monitoring shows it
-- as "Unverified" until an operator matches it with a donor's QR scan.
INSERT INTO deposit (bin_id, deposit_volume, deposited_at)
SELECT bin_id, 2.62, NOW() - INTERVAL 1 MINUTE FROM bin WHERE bin_code = 'BIN-001';   -- 2.40 kg
