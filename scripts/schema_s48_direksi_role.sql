-- Schema S48: Add Direksi role (Executive Dashboard Read-Only)
-- Idempotent additive migration

INSERT INTO roles (role_name, description)
SELECT 'Direksi', 'Executive Dashboard Read-Only - Ringkasan KPI dan status armada lintas lokasi'
WHERE NOT EXISTS (
    SELECT 1 FROM roles WHERE role_name = 'Direksi'
);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r
INNER JOIN permissions p
    ON p.permission_key IN ('dashboard.read', 'assets.read', 'scope.all_locations')
WHERE r.role_name = 'Direksi';
