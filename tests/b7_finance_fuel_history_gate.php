<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/core/FinanceFuelService.php';

$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbName = getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : (getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : '');

$pdo = new PDO("mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

FinanceFuelService::ensureSchema($pdo);
echo "1. B7 schema & fuel baselines ensured OK\n";

$baseUrl = 'http://localhost/ServicePlan-BRA';
$cookieAdmin = tempnam(sys_get_temp_dir(), 'sp_b7_adm_');
$cookieMech = tempnam(sys_get_temp_dir(), 'sp_b7_mch_');

$qaAdminUser = 'qa_b7_admin_' . bin2hex(random_bytes(3));
$qaMechUser = 'qa_b7_mech_' . bin2hex(random_bytes(3));
$qaPass = 'QaB7Pass!2026';
$qaPassHash = password_hash($qaPass, PASSWORD_BCRYPT);

$pilotAsset = 'MG-00004';
$origHmStmt = $pdo->prepare('SELECT last_hm_km FROM assets WHERE asset_id = ?');
$origHmStmt->execute([$pilotAsset]);
$origHm = $origHmStmt->fetchColumn();

$adminId = null;
$mechId = null;
$batchId = null;
$revDirectId = null;
$fuelNormalId = null;
$fuelAnomId = null;

function b7Http(string $method, string $url, ?array $body = null, string $cookie = '', array $headers = []): array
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
    $insUser->execute([$qaAdminUser, $qaPassHash, 'QA B7 Admin', $roleAdmin, 15]);
    $adminId = (int) $pdo->lastInsertId();
    $insUser->execute([$qaMechUser, $qaPassHash, 'QA B7 Mekanik', $roleMech, 15]);
    $mechId = (int) $pdo->lastInsertId();

    $unauth = b7Http('GET', "$baseUrl/api/finance_fuel.php?action=cost_vs_revenue");
    assert($unauth['code'] === 401, "Expected 401 unauth, got {$unauth['code']}");

    $pre1 = b7Http('GET', "$baseUrl/api/auth.php", null, $cookieAdmin);
    b7Http('POST', "$baseUrl/api/auth.php?action=login", ['username' => $qaAdminUser, 'password' => $qaPass], $cookieAdmin, ['X-CSRF-Token: ' . ($pre1['json']['csrf_token'] ?? '')]);
    $me1 = b7Http('GET', "$baseUrl/api/auth.php", null, $cookieAdmin);
    $csrfAdmin = (string) ($me1['json']['csrf_token'] ?? '');

    $pre2 = b7Http('GET', "$baseUrl/api/auth.php", null, $cookieMech);
    b7Http('POST', "$baseUrl/api/auth.php?action=login", ['username' => $qaMechUser, 'password' => $qaPass], $cookieMech, ['X-CSRF-Token: ' . ($pre2['json']['csrf_token'] ?? '')]);
    $me2 = b7Http('GET', "$baseUrl/api/auth.php", null, $cookieMech);
    $csrfMech = (string) ($me2['json']['csrf_token'] ?? '');

    // 2. Stage ledger import with valid Cost + valid Revenue + invalid Exception row
    $stg = b7Http('POST', "$baseUrl/api/finance_fuel.php", [
        'action' => 'stage_ledger',
        'batch_label' => 'QA B7 Ledger Reconciliation',
        'rows' => [
            ['entry_type' => 'COST', 'asset_id' => $pilotAsset, 'category' => 'Maintenance', 'description' => 'QA B7 Biaya Service', 'amount' => 2500000, 'transaction_date' => '2026-12-05', 'source_ref' => 'QA-B7-C1'],
            ['entry_type' => 'REVENUE', 'asset_id' => $pilotAsset, 'category' => 'RENTAL', 'description' => 'QA B7 Sewa Desember', 'amount' => 18000000, 'transaction_date' => '2026-12-05', 'source_ref' => 'QA-B7-R1'],
            ['entry_type' => 'COST', 'asset_id' => 'UNIT-TIDAK-ADA', 'category' => 'Sparepart', 'description' => 'QA B7 Baris Exception', 'amount' => 750000, 'transaction_date' => '2026-12-05', 'source_ref' => 'QA-B7-E1'],
        ],
    ], $cookieAdmin, ["X-CSRF-Token: $csrfAdmin"]);
    assert($stg['code'] === 201, "Staging failed: {$stg['raw']}");
    $batch = $stg['json']['batch'];
    $batchId = $batch['batch_id'];
    assert(abs($batch['source_total_amount'] - ($batch['valid_total_amount'] + $batch['exception_total_amount'])) < 0.01, 'Source total != valid + exception');
    assert($batch['valid_rows'] === 2 && $batch['exception_rows'] === 1, 'Staging row split mismatch');

    // Sign-off & commit batch
    $com = b7Http('POST', "$baseUrl/api/finance_fuel.php", [
        'action' => 'signoff_ledger',
        'batch_id' => $batchId,
        'notes' => 'Sign-off QA Keuangan',
    ], $cookieAdmin, ["X-CSRF-Token: $csrfAdmin"]);
    assert($com['code'] === 200 && ($com['json']['commit']['committed_rows'] ?? 0) === 2, "Commit failed: {$com['raw']}");
    $cData = $com['json']['commit'];
    assert(abs(($cData['committed_cost_total'] + $cData['committed_revenue_total'] + $cData['exception_total_amount']) - $cData['source_total_amount']) < 0.01, 'Committed + exception != source total');
    echo "2. Ledger staging, exception reconciliation & Finance sign-off OK\n";

    // 3. Direct revenue + reversal check
    $revAdd = b7Http('POST', "$baseUrl/api/finance_fuel.php", [
        'action' => 'record_revenue',
        'asset_id' => $pilotAsset,
        'revenue_category' => 'HOUR_METER',
        'description' => 'QA B7 Pendapatan Reversal',
        'amount' => 3000000,
        'transaction_date' => '2026-12-05',
    ], $cookieAdmin, ["X-CSRF-Token: $csrfAdmin"]);
    assert($revAdd['code'] === 201, "Record revenue failed: {$revAdd['raw']}");
    $revDirectId = (int) $revAdd['json']['revenue']['revenue_id'];

    $revRev = b7Http('POST', "$baseUrl/api/finance_fuel.php", [
        'action' => 'reverse_revenue',
        'revenue_id' => $revDirectId,
        'reason' => 'Koreksi input QA',
    ], $cookieAdmin, ["X-CSRF-Token: $csrfAdmin"]);
    assert($revRev['code'] === 200, "Reverse revenue failed: {$revRev['raw']}");
    echo "3. Revenue record & reversal OK\n";

    // 4. Fuel log: 1 normal case & 1 anomaly case -> PIC investigation
    $baseHm = max(1000.0, (float) ($origHm ?: 5000.0));
    $fNorm = b7Http('POST', "$baseUrl/api/finance_fuel.php", [
        'action' => 'record_fuel',
        'asset_id' => $pilotAsset,
        'liters_issued' => 120,
        'current_hm_km' => $baseHm + 10,
        'meter_delta' => 10,
        'meter_unit' => 'HM',
        'driver_name' => 'Operator Normal',
    ], $cookieAdmin, ["X-CSRF-Token: $csrfAdmin"]);
    assert($fNorm['code'] === 201 && !($fNorm['json']['fuel_log']['is_anomaly'] ?? true), "Normal fuel failed: {$fNorm['raw']}");
    $fuelNormalId = (int) $fNorm['json']['fuel_log']['fuel_log_id'];

    $fAnom = b7Http('POST', "$baseUrl/api/finance_fuel.php", [
        'action' => 'record_fuel',
        'asset_id' => $pilotAsset,
        'liters_issued' => 450,
        'current_hm_km' => $baseHm + 20,
        'meter_delta' => 10,
        'meter_unit' => 'HM',
        'driver_name' => 'Operator Anomali',
    ], $cookieAdmin, ["X-CSRF-Token: $csrfAdmin"]);
    assert($fAnom['code'] === 201 && ($fAnom['json']['fuel_log']['is_anomaly'] ?? false) === true && !empty($fAnom['json']['fuel_log']['investigation_id']), "Anomaly fuel failed: {$fAnom['raw']}");
    $fuelAnomId = (int) $fAnom['json']['fuel_log']['fuel_log_id'];

    $inv = b7Http('POST', "$baseUrl/api/finance_fuel.php", [
        'action' => 'save_fuel_investigation',
        'fuel_log_id' => $fuelAnomId,
        'inspection_result' => 'LEAK_CONFIRMED',
        'action_taken' => 'Kebocoran selang return solar diperbaiki',
    ], $cookieAdmin, ["X-CSRF-Token: $csrfAdmin"]);
    assert($inv['code'] === 200 && ($inv['json']['investigation']['investigation_status'] ?? '') === 'CONFIRMED_LEAK', "Fuel investigation failed: {$inv['raw']}");
    echo "4. Fuel normal & anomaly -> PIC investigation OK\n";

    // 5. Finance / Valuation permission enforcement
    $mechCost = b7Http('GET', "$baseUrl/api/finance_fuel.php?action=cost_vs_revenue", null, $cookieMech);
    assert($mechCost['code'] === 403, "Non-Finance user must get 403 on cost_vs_revenue, got {$mechCost['code']}");

    $upAdmin = b7Http('GET', "$baseUrl/api/unit_properties.php?asset_id={$pilotAsset}", null, $cookieAdmin);
    $upMech = b7Http('GET', "$baseUrl/api/unit_properties.php?asset_id={$pilotAsset}", null, $cookieMech);
    assert(array_key_exists('cost_transactions', $upAdmin['json']['data']['asset'] ?? []), 'Admin missing cost_transactions');
    assert(!array_key_exists('cost_transactions', $upMech['json']['data']['asset'] ?? []), 'Non-Finance leaked cost_transactions');
    assert(!array_key_exists('revenue_transactions', $upMech['json']['data']['asset'] ?? []), 'Non-Finance leaked revenue_transactions');
    assert(!array_key_exists('valuation', $upMech['json']['data']['asset'] ?? []), 'Non-Admin leaked valuation');
    echo "5. Finance/valuation permission isolation OK\n";

    echo "ALL B7 GATE TESTS PASSED!\n";
} finally {
    @unlink($cookieAdmin);
    @unlink($cookieMech);

    if ($batchId) {
        $pdo->prepare("DELETE FROM asset_cost_transactions WHERE source_id LIKE ?")->execute([$batchId . ':%']);
        $pdo->prepare("DELETE FROM asset_revenue_transactions WHERE source_id LIKE ?")->execute([$batchId . ':%']);
        $pdo->prepare("DELETE FROM finance_ledger_staging WHERE batch_id = ?")->execute([$batchId]);
        $pdo->prepare("DELETE FROM finance_ledger_batches WHERE batch_id = ?")->execute([$batchId]);
    }
    if ($revDirectId) {
        $pdo->prepare("DELETE FROM asset_revenue_transactions WHERE revenue_id = ?")->execute([$revDirectId]);
    }
    foreach (array_filter([$fuelNormalId, $fuelAnomId]) as $fid) {
        $pdo->prepare("DELETE FROM fuel_leak_investigations WHERE fuel_log_id = ?")->execute([$fid]);
        $pdo->prepare("DELETE FROM fuel_logs WHERE fuel_log_id = ?")->execute([$fid]);
    }
    $pdo->prepare("UPDATE assets SET last_hm_km = ? WHERE asset_id = ?")->execute([$origHm ?: null, $pilotAsset]);
    if ($adminId) $pdo->prepare("DELETE FROM users WHERE user_id = ?")->execute([$adminId]);
    if ($mechId) $pdo->prepare("DELETE FROM users WHERE user_id = ?")->execute([$mechId]);
    echo "6. Cleanup OK\n";
}
