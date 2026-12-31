-- Reports Generation. Import once after bioloop_full.sql (safe to re-run).
CREATE TABLE IF NOT EXISTS report_type (
  type_id TINYINT UNSIGNED PRIMARY KEY, type_key VARCHAR(20) UNIQUE, type_name VARCHAR(40), summary VARCHAR(100), module_name VARCHAR(30),
  scope_kind ENUM('none','batch','bin') DEFAULT 'none', is_available TINYINT(1) DEFAULT 1);
CREATE TABLE IF NOT EXISTS report_section (section_id TINYINT UNSIGNED PRIMARY KEY, section_key VARCHAR(20) UNIQUE, section_name VARCHAR(40));
CREATE TABLE IF NOT EXISTS content_item (content_id TINYINT UNSIGNED PRIMARY KEY, content_key VARCHAR(20) UNIQUE, content_name VARCHAR(50));
-- associative: report type <-> content
CREATE TABLE IF NOT EXISTS report_type_content (type_id TINYINT UNSIGNED, content_id TINYINT UNSIGNED, PRIMARY KEY (type_id, content_id),
  FOREIGN KEY (type_id) REFERENCES report_type(type_id), FOREIGN KEY (content_id) REFERENCES content_item(content_id));
CREATE TABLE IF NOT EXISTS export_request (
  request_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_code VARCHAR(12) UNIQUE, requester_id INT UNSIGNED NOT NULL, type_id TINYINT UNSIGNED NOT NULL,
  file_format ENUM('pdf','xlsx','csv'), date_from DATE NULL, date_to DATE NULL, scope_id INT UNSIGNED NULL, scope_label VARCHAR(40), reason VARCHAR(255),
  status ENUM('pending','approved','rejected') DEFAULT 'pending', requested_at DATETIME, decided_by INT UNSIGNED NULL, decided_at DATETIME NULL, remarks VARCHAR(255) NULL,
  FOREIGN KEY (requester_id) REFERENCES user_credentials(credential_id), FOREIGN KEY (type_id) REFERENCES report_type(type_id));
-- associative: request <-> content (what was asked for)
CREATE TABLE IF NOT EXISTS export_request_content (request_id INT UNSIGNED, content_id TINYINT UNSIGNED, is_included TINYINT(1), PRIMARY KEY (request_id, content_id),
  FOREIGN KEY (request_id) REFERENCES export_request(request_id) ON DELETE CASCADE, FOREIGN KEY (content_id) REFERENCES content_item(content_id));
CREATE TABLE IF NOT EXISTS report_run (
  run_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, type_id TINYINT UNSIGNED NOT NULL, request_id INT UNSIGNED NULL UNIQUE,
  purpose ENUM('internal','adviser','evaluator'), file_format ENUM('pdf','xlsx','csv'), scope_label VARCHAR(40), file_name VARCHAR(60),
  created_by INT UNSIGNED NOT NULL, created_at DATETIME, expires_at DATETIME,
  FOREIGN KEY (type_id) REFERENCES report_type(type_id), FOREIGN KEY (request_id) REFERENCES export_request(request_id), FOREIGN KEY (created_by) REFERENCES user_credentials(credential_id));
-- associative: generated report <-> section
CREATE TABLE IF NOT EXISTS report_run_section (run_id INT UNSIGNED, section_id TINYINT UNSIGNED, PRIMARY KEY (run_id, section_id),
  FOREIGN KEY (run_id) REFERENCES report_run(run_id) ON DELETE CASCADE, FOREIGN KEY (section_id) REFERENCES report_section(section_id));
-- associative: generated report <-> user who downloaded it
CREATE TABLE IF NOT EXISTS report_download (download_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, run_id INT UNSIGNED, downloaded_by INT UNSIGNED, downloaded_at DATETIME,
  FOREIGN KEY (run_id) REFERENCES report_run(run_id) ON DELETE CASCADE, FOREIGN KEY (downloaded_by) REFERENCES user_credentials(credential_id));

INSERT IGNORE INTO report_type VALUES
 (1,'smartbins','Smart Bins','Bin status, deposits, and production estimations','Bin Monitoring','bin',1),
 (2,'batches','Batch history','Feedstock sources and end-to-end records','Traceability','batch',1),
 (3,'tests','Test records','Batch processing results, remarks, and clearance','Testing','batch',1),
 (4,'donations','Donation data','Donor contributions and reward balances','Donor Rewards','none',1),
 (5,'accounting','Accounting','Sales, billing, payments, and expenses','Accounting','none',0),
 (6,'logistics','Logistics','Pickups, deliveries, and recipient confirmations','Logistics','none',1),
 (7,'analytics','Analytics','Overall system indicators and module summaries','Analytics','none',1);
INSERT IGNORE INTO report_section VALUES (1,'summary','Summary'),(2,'tables','Detailed tables'),(3,'charts','Charts'),(4,'remarks','Adviser remarks & sign-offs');
INSERT IGNORE INTO content_item VALUES (1,'bins','Bin status'),(2,'deposits','Bin deposits'),(3,'batches','Batch records'),(4,'sources','Feedstock sources'),(5,'results','Test results'),
 (6,'donations','Donations'),(7,'balances','Reward balances'),(8,'billing','Billing statements'),(9,'payments','Payment records'),(10,'pickups','Pickups'),(11,'deliveries','Deliveries'),
 (12,'indicators','System indicators'),(13,'personal','Personal data (names)');
INSERT IGNORE INTO report_type_content VALUES (1,1),(1,2),(2,3),(2,4),(3,5),(4,6),(4,7),(4,13),(5,8),(5,9),(5,13),(6,10),(6,11),(6,13),(7,12);
