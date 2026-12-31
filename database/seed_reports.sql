-- Optional sample export requests. Run after migrate_reports.sql.
INSERT IGNORE INTO export_request (request_code,requester_id,type_id,file_format,scope_label,reason,requested_at)
 SELECT 'REQ-26-0001',credential_id,6,'pdf','All','Delivery records for the weekly review.',NOW()-INTERVAL 1 DAY FROM user_credentials WHERE access_level='operator' LIMIT 1;
INSERT IGNORE INTO export_request (request_code,requester_id,type_id,file_format,scope_label,reason,requested_at)
 SELECT 'REQ-26-0002',credential_id,3,'xlsx','All','Test summary for adviser meeting.',NOW() FROM user_credentials WHERE access_level='adviser' LIMIT 1;
INSERT IGNORE INTO export_request_content SELECT r.request_id,c.content_id,c.content_id<>13 FROM export_request r JOIN report_type_content c USING (type_id);
