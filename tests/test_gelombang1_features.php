<?php
declare(strict_types=1);

/**
 * Regression test suite for Gelombang 1 deliverables:
 *  - #4  Filter Project Terpusat (frontend + backend exports)
 *  - #5  Hak Akses, Parameter SLA/GPS, & Responsif Desktop/iPad/HP
 *  - #9  QR Label Massal, 3 Tombol Lapangan, & Deep-Link Auto-Open
 *  - #11 Live Map GPS Health, Filter GPS Basi, & Daftar Aset Tanpa GPS + CSV
 *  - #17 Monitoring Pengadaan SLA > 2 Hari & Follow-Up Pimpinan + CSV
 */

$root = dirname(__DIR__);
$passed = 0;
$failed = 0;

function g1_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        echo "  [PASS] {$label}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$label}\n";
        $failed++;
    }
}

$securityPhp = (string) file_get_contents($root . '/api/security.php');
$settingsPhp = (string) file_get_contents($root . '/api/settings.php');
$exportsPhp = (string) file_get_contents($root . '/api/exports.php');
$procPhp = (string) file_get_contents($root . '/api/procurement_monitoring.php');
$dashboardView = (string) file_get_contents($root . '/dashboard.view.php');
$dashboardJs = (string) file_get_contents($root . '/scripts/dashboard.js');
$unitPropsJs = (string) file_get_contents($root . '/scripts/unit-properties.js');
$unitPropsCss = (string) file_get_contents($root . '/scripts/unit-properties.css');
$dashboardCss = (string) file_get_contents($root . '/scripts/dashboard.css');
$sqlDump = (string) file_get_contents($root . '/scripts/u646470441_ServicePlanBRA.sql');
$g1Migration = (string) file_get_contents($root . '/scripts/schema_s35_qr_gps_procurement_sla.sql');
$syncPs1 = (string) file_get_contents($root . '/scripts/sync_to_laragon.ps1');

echo "=== Gelombang 1 Regression Tests ===\n";

// 1. Package #4: Filter Project Terpusat
g1_assert(str_contains($dashboardView, 'window.getActiveProjectFilter'), '#4: getActiveProjectFilter exposed in dashboard.view.php');
g1_assert(str_contains($dashboardView, 'data-project-export'), '#4: data-project-export interceptor present in dashboard.view.php');
g1_assert(str_contains($dashboardJs, 'api/exports.php?module=unfulfilled-parts" data-project-export'), '#4: Spare Logistics aging export wired to Global Project Filter');
g1_assert(str_contains($exportsPhp, "case 'no-gps-assets':"), '#4/#11: api/exports.php implements no-gps-assets export');
g1_assert(str_contains($exportsPhp, "case 'procurement-monitoring':"), '#4/#17: api/exports.php implements procurement-monitoring export');

// 2. Package #5: Hak Akses, Parameter SLA/GPS & Responsif
g1_assert(str_contains($securityPhp, "'procurement_monitoring.php'"), '#5/#17: api/security.php registers procurement_monitoring.php RBAC route');
g1_assert(str_contains($settingsPhp, "'cfg_procurement_sla_days'") && str_contains($settingsPhp, "'cfg_gps_stale_hours'"), '#5: api/settings.php whitelists cfg_procurement_sla_days & cfg_gps_stale_hours');
g1_assert(str_contains($settingsPhp, 'ON DUPLICATE KEY UPDATE'), '#5: api/settings.php upserts newly introduced operational_settings keys');
g1_assert(str_contains($dashboardView, 'id="cfg-procurement-sla-days"') && str_contains($dashboardView, 'id="cfg-gps-stale-hours"'), '#5: Settings UI exposes SLA pengadaan & GPS stale inputs');
g1_assert(str_contains($dashboardJs, 'cfg_procurement_sla_days') && str_contains($dashboardJs, 'cfg_gps_stale_hours'), '#5: dashboard.js loads & saves SLA pengadaan & GPS stale settings');
g1_assert(str_contains($unitPropsCss, '@media (max-width: 767px)') && str_contains($dashboardCss, '@media (max-width: 1024px)'), '#5: Responsive CSS breakpoints for iPad & HP added');

// 3. Package #9: QR Label Massal, 3 Tombol Lapangan, Deep-Link
g1_assert(str_contains($dashboardView, 'window.openBatchQrPrint()'), '#9: Master Asset toolbar includes Cetak QR Massal button');
g1_assert(str_contains($unitPropsJs, 'function batchPrintQrLabels(') && str_contains($unitPropsJs, 'window.openBatchQrPrint'), '#9: unit-properties.js implements batchPrintQrLabels & openBatchQrPrint');
g1_assert(str_contains($unitPropsJs, "hash.startsWith('#unit-properties')") && str_contains($unitPropsJs, "window.addEventListener('hashchange', handleHashChange)"), '#9: QR deep-link hash router handles initial load & hashchange');
g1_assert(str_contains($dashboardView, 'Lihat Identitas') && str_contains($dashboardView, 'Detail &amp; Kondisi') && str_contains($dashboardView, 'Ubah / Lapor Status'), '#9: 3 mobile field action buttons rendered in Unit Properties');

// 4. Package #11: Live Map GPS Basi & Daftar Aset Tanpa GPS
g1_assert(str_contains($dashboardView, 'id="mapGpsFilter"') && str_contains($dashboardView, 'id="mapGpsHealthStrip"'), '#11: Live Map exposes GPS health filter & summary strip');
g1_assert(str_contains($dashboardView, 'function populateMapLocationFilter(') && !str_contains($dashboardView, '<option value="perawang">'), '#11: Map location filter dynamically populated (no stale hardcoded branches)');
g1_assert(str_contains($dashboardView, 'id="modalNoGpsAssets"') && str_contains($dashboardView, 'api/exports.php?module=no-gps-assets'), '#11: Daftar Aset Tanpa GPS / GPS Basi modal & CSV export present');

// 5. Package #17: Monitoring Pengadaan SLA > 2 Hari & Follow-Up
g1_assert(str_contains($procPhp, 'api_require_permission(\'logistics.read\')') && str_contains($procPhp, 'api_require_permission(\'logistics.write\')'), '#17: procurement_monitoring.php enforces logistics.read & logistics.write RBAC');
g1_assert(str_contains($procPhp, 'api_verify_csrf()') && str_contains($procPhp, 'api_location_scope_clause(') && str_contains($procPhp, 'api_require_asset_access('), '#17: procurement_monitoring.php enforces CSRF & location/asset scoping');
g1_assert(str_contains($procPhp, 'NotificationAudience::deliverNotification'), '#17: procurement_monitoring.php dispatches follow-up/escalation notifications');
g1_assert(str_contains($dashboardView, 'id="modalProcurementMonitoring"') && str_contains($dashboardView, 'window.submitProcurementFollowup'), '#17: Procurement Monitoring modal & follow-up form present in dashboard.view.php');
g1_assert(str_contains($dashboardView, 'id="btnOpenProcMonitoringApproval"') && str_contains($dashboardJs, 'data-sl-action="procurement-monitoring"'), '#17: Monitoring Pengadaan entry buttons wired in Approval Inbox & Spare Logistics');

// 6. SQL Dump, Migration & Sync Script Integrity
g1_assert(str_contains($g1Migration, 'CREATE TABLE IF NOT EXISTS `procurement_followup_logs`') && str_contains($g1Migration, 'cfg_procurement_sla_days'), 'SQL Migration: migrate_gelombang1_20261205.sql valid');
g1_assert(str_contains($sqlDump, 'CREATE TABLE `procurement_followup_logs`') && str_contains($sqlDump, "'cfg_procurement_sla_days'") && str_contains($sqlDump, "'cfg_gps_stale_hours'"), 'SQL Dump: u646470441_ServicePlanBRA.sql includes Gelombang 1 schema & settings');
g1_assert(str_contains($syncPs1, 'migrate_b22_system_7_technical_fixes.sql') && str_contains($syncPs1, 'schema_s35_qr_gps_procurement_sla.sql'), 'Laragon Sync: sync_to_laragon.ps1 registers both Dec 5 migrations');

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
