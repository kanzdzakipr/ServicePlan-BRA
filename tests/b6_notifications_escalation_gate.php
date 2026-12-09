<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/core/NotificationSchedulerService.php';

$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbName = getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : (getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : '');

$pdo = new PDO("mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

NotificationSchedulerService::ensureSchema($pdo);
WarehouseProcurementService::ensureSchema($pdo);
echo "1. B6 schema & rules ensured OK\n";

$baseUrl = 'http://localhost/ServicePlan-BRA';
$cookieAdmin = tempnam(sys_get_temp_dir(), 'sp_b6_adm_');
$cookieMech = tempnam(sys_get_temp_dir(), 'sp_b6_mch_');

$qaAdminUser = 'qa_b6_admin_' . bin2hex(random_bytes(3));
$qaMechUser = 'qa_b6_mech_' . bin2hex(random_bytes(3));
$qaPass = 'QaB6Pass!2026';
$qaPassHash = password_hash($qaPass, PASSWORD_BCRYPT);

$pilotAsset = 'MG-00004';
$outScopeAsset = 'EXC-00021';
$qaPmId = null;
$qaWoId = 'WO-QA-B6-01';
$qaWoOutId = 'WO-QA-B6-849';
$qaSpbId = 'SPB-QA-B6-01';
$qaFuelId = null;
$qaWarnId = null;
$adminId = null;
$mechId = null;

// Save original legal_stnk_expiry on MG-00004
$origStnkStmt = $pdo->prepare('SELECT legal_stnk_expiry FROM assets WHERE asset_id = ?');
$origStnkStmt->execute([$pilotAsset]);
$origStnk = $origStnkStmt->fetchColumn();

function b6Http(string $method, string $url, ?array $body = null, string $cookie = '', array $headers = []): array
{
    $ch = curl_init($url);
    $hdrs = array_merge(['Accept: application/json'], $headers);
    $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 15];
    if ($cookie !== '') {
        $opts[CURLOPT_COOKIEJAR] = $cookie;
        $opts[CURLOPT_COOKIEFILE] = $cookie;
    }
    if ($body !== null) {
        $hdrs[] = 'Content-Type: application/json';
        $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE);
    }
    $opts[CURLOPT_HTTPHEADER] = $hdrs;
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'raw' => (string) $raw, 'json' => json_decode((string) $raw, true)];
}

try {
    $roleAdmin = (int) $pdo->query("SELECT role_id FROM roles WHERE LOWER(role_name) LIKE '%admin%' ORDER BY role_id ASC LIMIT 1")->fetchColumn();
    $roleMech = (int) $pdo->query("SELECT role_id FROM roles WHERE LOWER(role_name) LIKE '%mekanik%' OR LOWER(role_name) LIKE '%mechanic%' ORDER BY role_id ASC LIMIT 1")->fetchColumn();

    $insUser = $pdo->prepare("INSERT INTO users (username, password_hash, full_name, role_id, assigned_location_id, is_active) VALUES (?, ?, ?, ?, ?, 1)");
    $insUser->execute([$qaAdminUser, $qaPassHash, 'QA B6 Admin', $roleAdmin, 15]);
    $adminId = (int) $pdo->lastInsertId();
    $insUser->execute([$qaMechUser, $qaPassHash, 'QA B6 Mekanik', $roleMech, 15]);
    $mechId = (int) $pdo->lastInsertId();

    // Seed QA records for all B6 categories
    // 1. PM due 2026-12-10
    $pdo->prepare("INSERT INTO pm_plans (asset_id, interval_hm, target_due_hm, original_estimated_date, status) VALUES (?, 500, 5500, '2026-12-10', 'PLANNED')")
        ->execute([$pilotAsset]);
    $qaPmId = (int) $pdo->lastInsertId();

    // 2. WO target missed + Testing pending verification
    $pdo->prepare("INSERT INTO work_orders (wo_id, asset_id, issue_description, status, estimated_completion_at) VALUES (?, ?, 'QA B6 WO target & verif', 'Testing', '2026-12-06 10:00:00')")
        ->execute([$qaWoId, $pilotAsset]);
    $pdo->prepare("INSERT INTO work_orders (wo_id, asset_id, issue_description, status, estimated_completion_at) VALUES (?, ?, 'QA B6 WO out scope', 'Open', '2026-12-06 10:00:00')")
        ->execute([$qaWoOutId, $outScopeAsset]);

    // 3. Stagnant procurement (> 2 days)
    $pdo->prepare("INSERT INTO procurement_tracking (spb_id, wo_id, asset_id, current_status, status_updated_at, sla_threshold_days) VALUES (?, ?, ?, 'Submitted', '2026-12-01 08:00:00', 2)")
        ->execute([$qaSpbId, $qaWoId, $pilotAsset]);

    // 4. Expiring STNK (2026-12-20)
    $pdo->prepare("UPDATE assets SET legal_stnk_expiry = '2026-12-20' WHERE asset_id = ?")->execute([$pilotAsset]);

    // 5. Upstream fleet_warning LOW_PA
    $pdo->prepare("INSERT INTO fleet_warnings (warning_date, asset_id, warning_type, severity, title, detail, status) VALUES ('2026-12-07', ?, 'LOW_PA', 'CRITICAL', 'QA B6 PA < 90%', 'PA 88.5%', 'OPEN')")
        ->execute([$pilotAsset]);
    $qaWarnId = (int) $pdo->lastInsertId();

    // 6. Fuel anomaly
    $pdo->prepare("INSERT INTO fuel_logs (asset_id, flowmeter_start, flowmeter_end, liters_issued, current_hm_km, calculated_lph, baseline_lph, is_anomaly) VALUES (?, 100, 450, 350, 5200, 42.5, 22.0, 1)")
        ->execute([$pilotAsset]);
    $qaFuelId = (int) $pdo->lastInsertId();

    // Unauthenticated check
    $unauth = b6Http('GET', "$baseUrl/api/notification_scheduler.php?action=summary");
    assert($unauth['code'] === 401, "Expected 401 unauth, got {$unauth['code']}");

    // Login Admin & Mekanik
    $pre1 = b6Http('GET', "$baseUrl/api/auth.php", null, $cookieAdmin);
    b6Http('POST', "$baseUrl/api/auth.php?action=login", ['username' => $qaAdminUser, 'password' => $qaPass], $cookieAdmin, ['X-CSRF-Token: ' . ($pre1['json']['csrf_token'] ?? '')]);
    $me1 = b6Http('GET', "$baseUrl/api/auth.php", null, $cookieAdmin);
    $csrfAdmin = (string) ($me1['json']['csrf_token'] ?? '');

    $pre2 = b6Http('GET', "$baseUrl/api/auth.php", null, $cookieMech);
    b6Http('POST', "$baseUrl/api/auth.php?action=login", ['username' => $qaMechUser, 'password' => $qaPass], $cookieMech, ['X-CSRF-Token: ' . ($pre2['json']['csrf_token'] ?? '')]);

    // Controlled clock H-3 (2026-12-07 08:00:00 for PM due 2026-12-10)
    $runH3 = b6Http('POST', "$baseUrl/api/notification_scheduler.php", ['action' => 'run_scheduler', 'now' => '2026-12-07 08:00:00'], $cookieAdmin, ["X-CSRF-Token: $csrfAdmin"]);
    assert($runH3['code'] === 200 && ($runH3['json']['scheduler']['created'] ?? 0) >= 6, "H-3 run failed: {$runH3['raw']}");

    // Repeat exact same clock -> MUST produce 0 new events (idempotent)
    $runH3Dup = b6Http('POST', "$baseUrl/api/notification_scheduler.php", ['action' => 'run_scheduler', 'now' => '2026-12-07 08:00:00'], $cookieAdmin, ["X-CSRF-Token: $csrfAdmin"]);
    assert($runH3Dup['code'] === 200 && ($runH3Dup['json']['scheduler']['created'] ?? -1) === 0 && ($runH3Dup['json']['scheduler']['deduplicated'] ?? 0) >= 6, "Idempotency failed: {$runH3Dup['raw']}");
    echo "2. Controlled clock H-3 & repeat idempotency (0 duplicates) OK\n";

    // Controlled clock H-1 (2026-12-09 08:00:00) + H (2026-12-10 08:00:00) + OVERDUE (2026-12-11 08:00:00)
    $runH1 = b6Http('POST', "$baseUrl/api/notification_scheduler.php", ['action' => 'run_scheduler', 'now' => '2026-12-09 08:00:00'], $cookieAdmin, ["X-CSRF-Token: $csrfAdmin"]);
    $runH0 = b6Http('POST', "$baseUrl/api/notification_scheduler.php", ['action' => 'run_scheduler', 'now' => '2026-12-10 08:00:00'], $cookieAdmin, ["X-CSRF-Token: $csrfAdmin"]);
    $runOv = b6Http('POST', "$baseUrl/api/notification_scheduler.php", ['action' => 'run_scheduler', 'now' => '2026-12-11 08:00:00'], $cookieAdmin, ["X-CSRF-Token: $csrfAdmin"]);
    assert(($runH1['json']['scheduler']['created'] ?? 0) >= 1 && ($runH0['json']['scheduler']['created'] ?? 0) >= 1 && ($runOv['json']['scheduler']['created'] ?? 0) >= 1, 'H-1/H/OVERDUE windows failed');
    assert(($runH1['json']['scheduler']['escalated'] ?? 0) >= 1, 'Escalation failed on clock advance');
    echo "3. Controlled clock H-1, H, OVERDUE & escalation OK\n";

    // Check open_target authorization: in-scope vs out-of-scope
    $evIn = $pdo->query("SELECT event_id FROM notification_events WHERE source_table = 'work_orders' AND source_id = '{$qaWoId}' LIMIT 1")->fetchColumn();
    $evOut = $pdo->query("SELECT event_id FROM notification_events WHERE source_table = 'work_orders' AND source_id = '{$qaWoOutId}' LIMIT 1")->fetchColumn();
    assert($evIn && $evOut, 'WO events not created');

    $openAllowed = b6Http('GET', "$baseUrl/api/notification_scheduler.php?action=open_target&event_id={$evIn}", null, $cookieMech);
    $openDenied = b6Http('GET', "$baseUrl/api/notification_scheduler.php?action=open_target&event_id={$evOut}", null, $cookieMech);
    assert($openAllowed['code'] === 200 && str_contains($openAllowed['json']['target_url'] ?? '', $qaWoId), "Authorized open_target failed: {$openAllowed['raw']}");
    assert($openDenied['code'] === 404, "Out-of-scope open_target must return 404, got {$openDenied['code']}");
    echo "4. Authorized open_target (200) & out-of-scope denial (404) OK\n";

    // Clear source conditions and verify auto-resolve
    $pdo->prepare("UPDATE pm_plans SET status = 'COMPLETED' WHERE pm_plan_id = ?")->execute([$qaPmId]);
    $pdo->prepare("UPDATE work_orders SET status = 'Closed', supervisor_verified_at = NOW() WHERE wo_id = ?")->execute([$qaWoId]);
    $pdo->prepare("UPDATE procurement_tracking SET current_status = 'Received' WHERE spb_id = ?")->execute([$qaSpbId]);
    $pdo->prepare("UPDATE fleet_warnings SET status = 'CLOSED' WHERE warning_id = ?")->execute([$qaWarnId]);
    $pdo->prepare("UPDATE assets SET legal_stnk_expiry = '2027-06-30' WHERE asset_id = ?")->execute([$pilotAsset]);

    $runResolve = b6Http('POST', "$baseUrl/api/notification_scheduler.php", ['action' => 'run_scheduler', 'now' => '2026-12-11 09:00:00'], $cookieAdmin, ["X-CSRF-Token: $csrfAdmin"]);
    assert(($runResolve['json']['scheduler']['resolved'] ?? 0) >= 6, "Auto-resolve count too low: {$runResolve['raw']}");

    $stAfter = $pdo->query("SELECT status FROM notification_events WHERE source_table = 'work_orders' AND source_id = '{$qaWoId}' LIMIT 1")->fetchColumn();
    assert($stAfter === 'RESOLVED', "WO event should be RESOLVED, got {$stAfter}");
    echo "5. Auto-resolve following source condition clearance OK ({$runResolve['json']['scheduler']['resolved']} resolved)\n";
    echo "ALL B6 GATE TESTS PASSED!\n";
} finally {
    @unlink($cookieAdmin);
    @unlink($cookieMech);

    $sysIds = $pdo->query("SELECT system_notification_id FROM notification_events WHERE source_id IN ('{$qaWoId}', '{$qaWoOutId}', '{$qaSpbId}', '{$qaPmId}', '{$qaWarnId}', '{$qaFuelId}', '{$pilotAsset}:STNK')")->fetchAll(PDO::FETCH_COLUMN);
    $pdo->exec("DELETE d FROM notification_delivery_log d INNER JOIN notification_events e ON e.event_id = d.event_id WHERE e.source_id IN ('{$qaWoId}', '{$qaWoOutId}', '{$qaSpbId}', '{$qaPmId}', '{$qaWarnId}', '{$qaFuelId}', '{$pilotAsset}:STNK')");
    $pdo->exec("DELETE FROM notification_events WHERE source_id IN ('{$qaWoId}', '{$qaWoOutId}', '{$qaSpbId}', '{$qaPmId}', '{$qaWarnId}', '{$qaFuelId}', '{$pilotAsset}:STNK')");
    if ($sysIds) {
        $in = implode(',', array_map('intval', $sysIds));
        $pdo->exec("DELETE FROM notification_recipients WHERE notification_id IN ({$in})");
        $pdo->exec("DELETE FROM system_notifications WHERE notification_id IN ({$in})");
    }
    if ($qaPmId) $pdo->prepare("DELETE FROM pm_plans WHERE pm_plan_id = ?")->execute([$qaPmId]);
    if ($qaFuelId) $pdo->prepare("DELETE FROM fuel_logs WHERE fuel_log_id = ?")->execute([$qaFuelId]);
    if ($qaWarnId) $pdo->prepare("DELETE FROM fleet_warnings WHERE warning_id = ?")->execute([$qaWarnId]);
    $pdo->prepare("DELETE FROM procurement_tracking WHERE spb_id = ?")->execute([$qaSpbId]);
    $pdo->prepare("DELETE FROM work_orders WHERE wo_id IN (?, ?)")->execute([$qaWoId, $qaWoOutId]);
    $pdo->prepare("UPDATE assets SET legal_stnk_expiry = ? WHERE asset_id = ?")->execute([$origStnk ?: null, $pilotAsset]);
    if ($adminId) $pdo->prepare("DELETE FROM users WHERE user_id = ?")->execute([$adminId]);
    if ($mechId) $pdo->prepare("DELETE FROM users WHERE user_id = ?")->execute([$mechId]);
    echo "6. Cleanup OK\n";
}
