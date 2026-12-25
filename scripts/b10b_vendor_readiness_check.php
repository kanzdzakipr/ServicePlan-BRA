<?php
declare(strict_types=1);

/**
 * Batch B10B: Generate ready-to-fill vendor/client onboarding templates & run live readiness check:
 * - panduan/cleanup_b10/TEMPLATE_MAPPING_GPS_CARTRACK_B10B.csv (active units missing GPS coordinates)
 * - panduan/cleanup_b10/TEMPLATE_DOKUMEN_LEGAL_UNIT_B10B.csv (active units missing STNK/KIR/SILO expiry)
 * - Checks CARTRACK_API_URL, CARTRACK_API_TOKEN, and assets/logo-equipment-departement.png
 */

$dbName = getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA';
$db = new PDO(
    'mysql:host=127.0.0.1;port=3306;dbname=' . $dbName . ';charset=utf8mb4',
    'root',
    '',
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

require_once dirname(__DIR__) . '/core/ExportService.php';

$outDir = dirname(__DIR__) . '/panduan/cleanup_b10';
if (!is_dir($outDir)) {
    mkdir($outDir, 0775, true);
}

// 1. Active units without GPS coordinates -> Cartrack mapping template
$noGps = $db->query("SELECT a.asset_id, a.asset_code, a.hull_number, a.license_plate, a.category, a.make_model,
        COALESCE(a.project_name, '') AS project_name,
        COALESCE(l.location_name, a.raw_location_notes, '-') AS location_name,
        'CARTRACK' AS vendor_code,
        '' AS cartrack_device_id,
        '' AS sim_imei,
        'YES' AS gps_required
    FROM assets a
    LEFT JOIN locations l ON l.location_id = a.current_location_id
    WHERE a.is_active = 1 AND (a.last_latitude IS NULL OR a.last_longitude IS NULL)
    ORDER BY a.project_name, a.asset_code")->fetchAll();

file_put_contents($outDir . '/TEMPLATE_MAPPING_GPS_CARTRACK_B10B.csv', ExportService::csv($noGps));

// 2. Active units missing STNK/KIR/SILO expiry -> Legal document onboarding template
$noLegal = $db->query("SELECT a.asset_id, a.asset_code, a.hull_number, a.license_plate, a.category,
        COALESCE(a.project_name, '') AS project_name,
        COALESCE(DATE_FORMAT(a.legal_stnk_expiry, '%Y-%m-%d'), '') AS stnk_expiry_yyyy_mm_dd,
        COALESCE(DATE_FORMAT(a.legal_kir_expiry, '%Y-%m-%d'), '') AS kir_expiry_yyyy_mm_dd,
        COALESCE(DATE_FORMAT(a.legal_silo_expiry, '%Y-%m-%d'), '') AS silo_expiry_yyyy_mm_dd,
        '' AS bpkb_physical_location,
        '' AS insurance_expiry_yyyy_mm_dd
    FROM assets a
    WHERE a.is_active = 1
      AND (a.legal_stnk_expiry IS NULL AND a.legal_kir_expiry IS NULL AND a.legal_silo_expiry IS NULL)
    ORDER BY a.project_name, a.asset_code")->fetchAll();

file_put_contents($outDir . '/TEMPLATE_DOKUMEN_LEGAL_UNIT_B10B.csv', ExportService::csv($noLegal));

// 3. Check external prerequisites
$root = dirname(__DIR__);
$hasLeftLogo = is_file($root . '/assets/logo-equipment-departement.png');
$htaccessPath = 'C:/laragon/www/ServicePlan-BRA/.htaccess';
$htContent = is_file($htaccessPath) ? (string) file_get_contents($htaccessPath) : '';
$hasCartrackUrl = str_contains($htContent, 'CARTRACK_API_URL') || getenv('CARTRACK_API_URL') !== false;
$hasCartrackToken = str_contains($htContent, 'CARTRACK_API_TOKEN') || getenv('CARTRACK_API_TOKEN') !== false;

echo "B10B Vendor & Client Readiness Report:\n";
echo " - TEMPLATE_MAPPING_GPS_CARTRACK_B10B.csv: " . count($noGps) . " active units\n";
echo " - TEMPLATE_DOKUMEN_LEGAL_UNIT_B10B.csv: " . count($noLegal) . " active units\n";
echo " - CARTRACK_API_URL configured: " . ($hasCartrackUrl ? 'YES' : 'PENDING_VENDOR') . "\n";
echo " - CARTRACK_API_TOKEN configured: " . ($hasCartrackToken ? 'YES' : 'PENDING_VENDOR') . "\n";
echo " - assets/logo-equipment-departement.png present: " . ($hasLeftLogo ? 'YES' : 'PENDING_CLIENT_ASSET') . "\n";
