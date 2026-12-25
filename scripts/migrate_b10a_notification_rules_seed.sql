-- Migration B10A: Production Seed for 7-Category Notification & Reminder Rules (B6 + SOP 2027)
-- Tanggal: 24 Desember 2026
-- Idempoten: menggunakan INSERT IGNORE berdasarkan UNIQUE KEY rule_code.

INSERT IGNORE INTO `notification_rules`
(`rule_code`, `category`, `severity`, `title_template`, `target_roles_json`, `channels_json`, `escalation_role`, `escalation_after_hours`, `is_active`)
VALUES
('AVAIL_LOW_PA_90', 'AVAILABILITY', 'CRITICAL', 'Unit {asset_id} PA di bawah 90% ({pa_percent}%)', '["Administrator","Asset Manager","Equipment Manager","HE DT","HE A2B"]', '["WEB_IN_APP","DASHBOARD_ALARM"]', 'Asset Manager', 24, 1),
('AVAIL_MISSING_REPORT', 'AVAILABILITY', 'WARNING', 'Missing report status harian pagi: {asset_id}', '["Maintenance Planner","Adm WS & Planner","Equipment Manager"]', '["WEB_IN_APP"]', 'Equipment Manager', 4, 1),
('MAINT_WO_OVERDUE', 'MAINTENANCE', 'CRITICAL', 'Target selesai WO {wo_id} terlewati ({asset_id})', '["Maintenance Planner","Adm WS & Planner","Equipment Manager","Mekanik Senior"]', '["WEB_IN_APP","DASHBOARD_ALARM"]', 'Equipment Manager', 12, 1),
('PM_REMINDER_H3', 'PREVENTIVE', 'INFO', 'Reminder PM H-3: {asset_id} jadwal {due_date}', '["Maintenance Planner","Adm WS & Planner","Mekanik Senior","Equipment Manager"]', '["WEB_IN_APP"]', 'Equipment Manager', 48, 1),
('PM_REMINDER_H1_OVERDUE', 'PREVENTIVE', 'CRITICAL', 'Reminder PM H-1 / Lewat Jadwal: {asset_id} ({due_date})', '["Maintenance Planner","Adm WS & Planner","Mekanik Senior","HE DT","HE A2B"]', '["WEB_IN_APP","DASHBOARD_ALARM"]', 'Asset Manager', 24, 1),
('PROC_STAGNANT_GT_2D', 'PROCUREMENT', 'WARNING', 'Pengadaan {spb_id} stagnan > 2 hari tanpa update', '["Logistic Head","Asset Manager","Administrator"]', '["WEB_IN_APP","DASHBOARD_ALARM"]', 'Asset Manager', 24, 1),
('GPS_SIGNAL_LOST_24H', 'GPS', 'WARNING', 'GPS hilang sinyal > 24 jam: {asset_id}', '["Equipment Manager","HE DT","HE A2B","Maintenance Planner"]', '["WEB_IN_APP"]', 'Equipment Manager', 24, 1),
('FUEL_ANOMALY_LEAK', 'FUEL', 'CRITICAL', 'Indikasi kebocoran/anomali BBM pada {asset_id}', '["Equipment Manager","Asset Manager","Administrator"]', '["WEB_IN_APP","DASHBOARD_ALARM"]', 'Asset Manager', 12, 1),
('PROD_OVERWORK_IDLE', 'PRODUCTIVITY', 'WARNING', 'Warning produktivitas (Overwork / Long Standby): {asset_id}', '["Equipment Manager","Maintenance Planner","Asset Manager"]', '["WEB_IN_APP"]', 'Asset Manager', 24, 1),
('DOC_LEGAL_EXPIRY_30D', 'DOCUMENT', 'WARNING', 'Dokumen legal (STNK/KIR/SILO) {asset_id} mendekati kedaluwarsa', '["Asset Manager","Adm WS & Planner","Equipment Manager"]', '["WEB_IN_APP"]', 'Asset Manager', 72, 1),
('SOP27_LHM_DAILY_30M', 'MAINTENANCE', 'INFO', 'Pengingat LHM Harian: kirim FRM-LHM maksimal 30 menit sebelum pulang shift', '["Mekanik Senior","Mekanik Junior / Helper","Mekanik RG","Welder / Fabrikator","Adm WS & Planner"]', '["WEB_IN_APP"]', 'Adm WS & Planner', 2, 1);
