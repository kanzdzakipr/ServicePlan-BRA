<?php
declare(strict_types=1);

/**
 * Automated Pre-Go-Live Readiness Gate Test for Batch B10A / B10B / B10C.
 */

$root = dirname(__DIR__);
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

function assertTrue(bool $cond, string $label): void
{
    if (!$cond) {
        throw new RuntimeException("[FAIL] {$label}");
    }
    echo "[PASS] {$label}\n";
}

// 1. PWA Offline Shell checks (B10A)
$manifestRaw = is_file($root . '/manifest.json') ? (string) file_get_contents($root . '/manifest.json') : '';
$manifest = json_decode($manifestRaw, true);
assertTrue(is_array($manifest) && !empty($manifest['name']) && !empty($manifest['icons']), 'manifest.json exists and is valid PWA manifest');
$swSrc = is_file($root . '/sw.js') ? (string) file_get_contents($root . '/sw.js') : '';
assertTrue(str_contains($swSrc, "addEventListener('fetch'") && str_contains($swSrc, 'caches.open'), 'sw.js exists with offline shell fetch handler');
$dashSrc = (string) file_get_contents($root . '/dashboard.view.php');
assertTrue(str_contains($dashSrc, 'rel="manifest"') && str_contains($dashSrc, "serviceWorker.register('./sw.js')"), 'dashboard.view.php links manifest.json and registers sw.js');

// 2. Notification Rules Seed checks (B10A)
$ruleCount = (int) $db->query('SELECT COUNT(*) FROM notification_rules WHERE is_active = 1')->fetchColumn();
assertTrue($ruleCount >= 10, "Active notification_rules seeded ({$ruleCount} rules)");
$cats = $db->query('SELECT DISTINCT category FROM notification_rules WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN);
foreach (['AVAILABILITY', 'MAINTENANCE', 'PREVENTIVE', 'PROCUREMENT', 'GPS', 'FUEL', 'PRODUCTIVITY'] as $cat) {
    assertTrue(in_array($cat, $cats, true), "Notification category '{$cat}' active in notification_rules");
}

// 3. B10A & B10B Cleanup & Onboarding CSV Packs
$expectedCsvs = [
    'panduan/cleanup_b10/cleanup_22_plat_duplikat.csv',
    'panduan/cleanup_b10/cleanup_59_aset_tanpa_proyek.csv',
    'panduan/cleanup_b10/cleanup_95_duplikat_nama_part.csv',
    'panduan/cleanup_b10/cleanup_spb_unlinked_items.csv',
    'panduan/cleanup_b10/TEMPLATE_MAPPING_GPS_CARTRACK_B10B.csv',
    'panduan/cleanup_b10/TEMPLATE_DOKUMEN_LEGAL_UNIT_B10B.csv',
];
foreach ($expectedCsvs as $rel) {
    assertTrue(is_file($root . '/' . $rel) && filesize($root . '/' . $rel) > 0, "CSV pack generated: {$rel}");
}

// 4. B10C Go-Live Artifacts present
assertTrue(is_file($root . '/scripts/b9_backup_restore_drill.ps1'), 'Backup/restore drill script present');
assertTrue(is_file($root . '/panduan/SOP_RINGKAS_PER_ROLE_DAN_GOLIVE_B9.md'), 'SOP per role & Go-Live runbook present');

echo "ALL_B10_PRE_GOLIVE_GATE_TESTS_PASSED\n";
