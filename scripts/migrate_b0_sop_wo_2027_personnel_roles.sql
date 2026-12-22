-- Migration B0 (Revisi SOP WO 2027 - DA.049 / EQP-BRA / XII / 2026)
-- Efektif: 1 Januari 2027
-- Idempoten & aditif: menambah role/personil baru & memperbarui label jabatan tanpa merusak relasi/permission eksisting.

-- 1. Pastikan role baru SOP 2027 tersedia
INSERT INTO `roles` (`role_name`, `description`)
SELECT 'Adm WS & Planner', 'Admin Workshop & Maintenance Planner - Terbitkan WO/JO, verifikasi LHM/RG, kelola PM & backlog'
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `role_name` = 'Adm WS & Planner');

INSERT INTO `roles` (`role_name`, `description`)
SELECT 'HE DT', 'Head of Equipment Dump Truck - Verifikator & QC unit Dump Truck (Dany Agung)'
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `role_name` = 'HE DT');

INSERT INTO `roles` (`role_name`, `description`)
SELECT 'HE A2B', 'Head of Equipment Alat-Alat Berat - Verifikator & QC unit A2B (Dheny Meilisna PS)'
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `role_name` = 'HE A2B');

INSERT INTO `roles` (`role_name`, `description`)
SELECT 'Mekanik RG', 'Mekanik Re-Greasing - Pelaksanaan pelumasan berkala 40 nipple EP2 NLGI 2 (FRM-RG)'
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `role_name` = 'Mekanik RG');

INSERT INTO `roles` (`role_name`, `description`)
SELECT 'HSE Officer', 'Health, Safety & Environment Officer - Verifikasi K3, LOTO, PTW & Hot Work'
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `role_name` = 'HSE Officer');

-- 2. Perbarui data personil eksisting (nama & jabatan sesuai Surat DA.049)
-- Dany Agung: Head of Equipment -> HE DT
UPDATE `users`
SET `full_name` = 'Dany Agung (HE DT)'
WHERE `username` = 'dany_agung';

-- Guswan Arizal -> Guswan Erizal (Logistik)
UPDATE `users`
SET `username` = 'guswan_erizal',
    `full_name` = 'Guswan Erizal (Logistik)'
WHERE `username` = 'guswan_arizal'
  AND NOT EXISTS (SELECT 1 FROM (SELECT `username` FROM `users`) AS u_chk WHERE u_chk.`username` = 'guswan_erizal');

UPDATE `users`
SET `full_name` = 'Guswan Erizal (Logistik)'
WHERE `username` = 'guswan_erizal';

-- Widya Apriani -> Widya Apriani S.T,M.T (GM Asset Management)
UPDATE `users`
SET `full_name` = 'Widya Apriani S.T,M.T (GM Asset Management)'
WHERE `username` = 'widya_apriani';

-- Samsul Bahri -> Adm WS & Planner
UPDATE `users`
SET `full_name` = 'Samsul Bahri (Adm WS & Planner)'
WHERE `username` = 'samsul_bahri';

UPDATE `users`
SET `full_name` = 'Samsul Bahri (Adm WS & Planner)'
WHERE `username` = 'maintenance_planner' AND `full_name` LIKE '%Samsul Bahri%';

-- 3. Tambahkan personil baru: Dheny Meilisna PS (HE A2B) jika belum ada
INSERT INTO `users` (`username`, `password_hash`, `full_name`, `role_id`, `assigned_location_id`, `is_active`)
SELECT
    'dheny_meilisna',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    'Dheny Meilisna PS (HE A2B)',
    (SELECT `role_id` FROM `roles` WHERE `role_name` = 'HE A2B' LIMIT 1),
    COALESCE((SELECT `assigned_location_id` FROM (SELECT `assigned_location_id`, `username` FROM `users`) AS u_loc WHERE u_loc.`username` = 'dany_agung' LIMIT 1), 4),
    1
WHERE NOT EXISTS (SELECT 1 FROM `users` WHERE `username` = 'dheny_meilisna');

-- 4. Sinkronkan relasi multi-role (user_roles) secara idempoten
INSERT INTO `user_roles` (`user_id`, `role_id`, `is_primary`)
SELECT u.`user_id`, r.`role_id`, 0
FROM `users` u
INNER JOIN `roles` r ON r.`role_name` = 'HE DT'
WHERE u.`username` = 'dany_agung'
  AND NOT EXISTS (SELECT 1 FROM `user_roles` ur WHERE ur.`user_id` = u.`user_id` AND ur.`role_id` = r.`role_id`);

INSERT INTO `user_roles` (`user_id`, `role_id`, `is_primary`)
SELECT u.`user_id`, r.`role_id`, 0
FROM `users` u
INNER JOIN `roles` r ON r.`role_name` = 'Adm WS & Planner'
WHERE u.`username` IN ('samsul_bahri', 'maintenance_planner')
  AND NOT EXISTS (SELECT 1 FROM `user_roles` ur WHERE ur.`user_id` = u.`user_id` AND ur.`role_id` = r.`role_id`);

INSERT INTO `user_roles` (`user_id`, `role_id`, `is_primary`)
SELECT u.`user_id`, r.`role_id`, 1
FROM `users` u
INNER JOIN `roles` r ON r.`role_name` = 'HE A2B'
WHERE u.`username` = 'dheny_meilisna'
  AND NOT EXISTS (SELECT 1 FROM `user_roles` ur WHERE ur.`user_id` = u.`user_id` AND ur.`role_id` = r.`role_id`);

INSERT INTO `user_roles` (`user_id`, `role_id`, `is_primary`)
SELECT u.`user_id`, r.`role_id`, 0
FROM `users` u
INNER JOIN `roles` r ON r.`role_name` = 'Equipment Manager'
WHERE u.`username` = 'dheny_meilisna'
  AND NOT EXISTS (SELECT 1 FROM `user_roles` ur WHERE ur.`user_id` = u.`user_id` AND ur.`role_id` = r.`role_id`);
