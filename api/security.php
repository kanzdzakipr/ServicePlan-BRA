<?php
declare(strict_types=1);

/**
 * Shared authentication, session, CSRF, CORS, and API authorization helpers.
 *
 * Every public API controller includes db.php, and db.php calls these helpers
 * before controller code is allowed to run. Authorization is deny-by-default.
 */

function api_load_env(): void
{
    static $loaded = false;
    if ($loaded) return;
    $loaded = true;

    $candidates = [
        dirname(__DIR__) . '/.env',
        __DIR__ . '/.env',
        dirname(__DIR__, 2) . '/.env'
    ];

    foreach ($candidates as $path) {
        if (file_exists($path) && is_readable($path)) {
            $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines === false) continue;
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || strpos($line, '#') === 0) continue;
                if (strpos($line, '=') !== false) {
                    [$k, $v] = explode('=', $line, 2);
                    $k = trim($k);
                    $v = trim($v, " \t\n\r\0\x0B\"'");
                    $_ENV[$k] = $v;
                    $_SERVER[$k] = $v;
                    @putenv("{$k}={$v}");
                }
            }
            break;
        }
    }
}

function api_get_env(string $key, string $default = ''): string
{
    api_load_env();
    $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($val !== false && $val !== null && trim((string)$val) !== '') {
        return trim((string)$val);
    }
    return $default;
}

function app_environment(): string
{
    $env = api_get_env('APP_ENV', 'production');
    $environment = strtolower(trim($env));
    return $environment !== '' ? $environment : 'production';
}

function app_is_production(): bool
{
    return in_array(app_environment(), ['production', 'live'], true);
}

function api_json_response(int $statusCode, array $payload): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_request_origin(): string
{
    return rtrim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''), '/');
}

function api_application_origin(): string
{
    $configured = rtrim(api_get_env('APP_ORIGIN'), '/');
    if ($configured !== '') {
        return $configured;
    }

    $forwardedProto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $forwardedProto === 'https';
    $scheme = $isHttps ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $scheme . '://' . $host;
}

function api_allowed_origins(): array
{
    $allowed = [api_application_origin()];
    $configured = api_get_env('APP_ALLOWED_ORIGINS');
    foreach (explode(',', $configured) as $origin) {
        $origin = rtrim(trim($origin), '/');
        if ($origin !== '') {
            $allowed[] = $origin;
        }
    }
    return array_values(array_unique($allowed));
}

function api_enable_http_compression(): void
{
    static $started = false;
    if ($started || PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (in_array($script, ['exports.php', 'asset_files.php', 'work_order_document.php', 'asset_movement_document.php'], true)) {
        return;
    }
    $zlibActive = filter_var(ini_get('zlib.output_compression'), FILTER_VALIDATE_BOOLEAN);
    $acceptEncoding = strtolower((string) ($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''));
    if (!$zlibActive && strpos($acceptEncoding, 'gzip') !== false && extension_loaded('zlib')) {
        if (@ob_start('ob_gzhandler')) {
            $started = true;
        }
    }
}

function api_apply_security_headers(): void
{
    api_enable_http_compression();
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Content-Type: application/json; charset=UTF-8');

    $origin = api_request_origin();
    if ($origin !== '') {
        if (!in_array($origin, api_allowed_origins(), true)) {
            api_json_response(403, [
                'status' => 'error',
                'code' => 'ORIGIN_DENIED',
                'message' => 'Origin tidak diizinkan.',
            ]);
        }
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    }

    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
}

function api_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Strict');
    if (app_is_production()) {
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
    }

    $sessionSavePath = api_get_env('SESSION_SAVE_PATH');
    if ($sessionSavePath !== '' && is_dir($sessionSavePath) && is_writable($sessionSavePath)) {
        ini_set('session.save_path', $sessionSavePath);
    }

    $sessionName = api_get_env('SESSION_NAME', 'BRASESSID');
    session_name($sessionName !== '' ? $sessionName : 'BRASESSID');

    $forwardedProto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $forwardedProto === 'https';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => app_is_production() || $isHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);

    session_start();

    $now = time();
    $idleTimeout = max(300, (int) api_get_env('SESSION_IDLE_TIMEOUT', '1800'));
    $absoluteTimeout = max($idleTimeout, (int) api_get_env('SESSION_ABSOLUTE_TIMEOUT', '28800'));

    if (!empty($_SESSION['auth_user'])) {
        $createdAt = (int) ($_SESSION['created_at'] ?? $now);
        $lastActivity = (int) ($_SESSION['last_activity'] ?? $now);
        if (($now - $lastActivity) > $idleTimeout || ($now - $createdAt) > $absoluteTimeout) {
            api_destroy_session();
            session_start();
            $now = time();
        }
    }

    $_SESSION['last_activity'] = $now;
    $_SESSION['created_at'] = (int) ($_SESSION['created_at'] ?? $now);
}

function api_destroy_session(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE && ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?: '/',
            'domain' => $params['domain'] ?? '',
            'secure' => (bool) ($params['secure'] ?? false),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function api_csrf_token(): string
{
    if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function api_verify_csrf(): void
{
    $provided = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = (string) ($_SESSION['_csrf'] ?? '');
    if ($provided === '' || $expected === '' || !hash_equals($expected, $provided)) {
        api_json_response(403, [
            'status' => 'error',
            'code' => 'CSRF_INVALID',
            'message' => 'Token keamanan tidak valid atau telah kedaluwarsa.',
        ]);
    }
}

function api_is_authenticated(): bool
{
    return !empty($_SESSION['auth_user']['id']);
}

function api_current_user(): array
{
    return is_array($_SESSION['auth_user'] ?? null) ? $_SESSION['auth_user'] : [];
}

function api_require_authenticated(): void
{
    if (!api_is_authenticated()) {
        api_json_response(401, [
            'status' => 'error',
            'code' => 'AUTH_REQUIRED',
            'message' => 'Sesi tidak tersedia atau telah berakhir.',
        ]);
    }
}

function api_builtin_permissions_for_roles(array $roleNames): array
{
    $all = ['*'];
    // Operational managers are not system administrators. Keep their existing
    // operational scope, but never inherit account-management/seed privileges.
    $manager = [
        'dashboard.read', 'assets.read', 'assets.write', 'work_orders.read', 'work_orders.write',
        'accidents.read', 'accidents.write', 'fuel.read', 'fuel.write', 'inspections.read',
        'inspections.write', 'logistics.read', 'logistics.write', 'pm.read', 'pm.write',
        'tires.read', 'tires.write', 'reports.read', 'reports.write', 'reports.approve',
        'archive.read', 'archive.write', 'sync.write', 'cost.read', 'cost.write',
        'scope.all_locations', 'reports.read_all',
    ];
    $roleMap = [
        'Administrator' => $all,
        'General Manager' => $manager,
        'Asset Manager' => $manager,
        'Equipment Manager' => $manager,
        'Maintenance Planner' => [
            'dashboard.read', 'assets.read', 'assets.write', 'work_orders.read', 'work_orders.write',
            'accidents.read', 'fuel.read', 'inspections.read', 'inspections.write', 'logistics.read',
            'logistics.write', 'pm.read', 'pm.write', 'tires.read', 'reports.read', 'reports.write',
            'archive.read', 'archive.write', 'sync.write', 'cost.read', 'cost.write',
            'scope.all_locations',
        ],
        'Mekanik Senior' => [
            'dashboard.read', 'assets.read', 'work_orders.read', 'work_orders.write', 'inspections.read',
            'inspections.write', 'pm.read', 'tires.read', 'tires.write', 'reports.read', 'archive.read',
        ],
        'Mekanik Junior / Helper' => [
            'dashboard.read', 'assets.read', 'work_orders.read', 'work_orders.write', 'inspections.read',
            'inspections.write', 'pm.read', 'tires.read', 'reports.read',
        ],
        'Welder / Fabrikator' => [
            'dashboard.read', 'assets.read', 'work_orders.read', 'work_orders.write', 'inspections.read',
            'pm.read', 'reports.read',
        ],
        'Inspector K3L / Safety' => [
            'dashboard.read', 'assets.read', 'work_orders.read', 'accidents.read', 'accidents.write',
            'inspections.read', 'inspections.write', 'reports.read', 'reports.write', 'archive.read',
            'archive.write',
            'scope.all_locations',
        ],
        'Logistic Head' => [
            'dashboard.read', 'assets.read', 'work_orders.read', 'logistics.read', 'logistics.write',
            'reports.read', 'reports.write', 'archive.read', 'archive.write', 'cost.read',
            'scope.all_locations',
        ],
        'HRD Manager' => [
            'dashboard.read', 'assets.read', 'reports.read', 'reports.write', 'archive.read',
            'scope.all_locations',
        ],
        'Direksi' => [
            'dashboard.read', 'assets.read', 'scope.all_locations',
        ],
    ];

    $roleMap['Inspector K3L'] = $roleMap['Inspector K3L / Safety'];
    $roleMap['Safety'] = $roleMap['Inspector K3L / Safety'];
    $roleMap['HRD'] = $roleMap['HRD Manager'];
    $roleMap['Logistic'] = $roleMap['Logistic Head'];

    $permissions = [];
    foreach ($roleNames as $roleName) {
        $permissions = array_merge($permissions, $roleMap[$roleName] ?? []);
    }
    return array_values(array_unique($permissions));
}

function api_load_user_context(PDO $db, int $userId): ?array
{
    $stmt = $db->prepare(
        'SELECT u.user_id, u.username, u.full_name, u.role_id, u.assigned_location_id, u.is_active,
                r.role_name AS primary_role
         FROM users u
         INNER JOIN roles r ON r.role_id = u.role_id
         WHERE u.user_id = :user_id
         LIMIT 1'
    );
    $stmt->execute([':user_id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user || !(bool) $user['is_active']) {
        return null;
    }

    $roleIds = [(int) $user['role_id']];
    $roleNames = [(string) $user['primary_role']];

    try {
        $rolesStmt = $db->prepare(
            'SELECT r.role_id, r.role_name
             FROM user_roles ur
             INNER JOIN roles r ON r.role_id = ur.role_id
             WHERE ur.user_id = :user_id'
        );
        $rolesStmt->execute([':user_id' => $userId]);
        foreach ($rolesStmt->fetchAll(PDO::FETCH_ASSOC) as $role) {
            $roleIds[] = (int) $role['role_id'];
            $roleNames[] = (string) $role['role_name'];
        }
    } catch (PDOException $e) {
        // The primary role remains authoritative on installations without user_roles.
    }

    $roleIds = array_values(array_unique($roleIds));
    $roleNames = array_values(array_unique($roleNames));
    $permissions = [];

    if (in_array('Administrator', $roleNames, true)) {
        $permissions = ['*'];
    } else {
        try {
            $placeholders = implode(',', array_fill(0, count($roleIds), '?'));
            $permissionStmt = $db->prepare(
                "SELECT DISTINCT p.permission_key
                 FROM role_permissions rp
                 INNER JOIN permissions p ON p.permission_id = rp.permission_id
                 WHERE rp.role_id IN ($placeholders)"
            );
            $permissionStmt->execute($roleIds);
            $permissions = array_values(array_filter(array_map('strval', $permissionStmt->fetchAll(PDO::FETCH_COLUMN))));
        } catch (PDOException $e) {
            $permissions = [];
        }

        // Always guarantee baseline built-in permissions for roles are present,
        // merged with any permissions granted in the database.
        $builtin = api_builtin_permissions_for_roles($roleNames);
        $permissions = array_values(array_unique(array_merge($builtin, $permissions)));
    }

    return [
        'id' => (int) $user['user_id'],
        'username' => (string) $user['username'],
        'full_name' => (string) $user['full_name'],
        'primary_role' => (string) $user['primary_role'],
        'roles' => $roleNames,
        'permissions' => $permissions,
        'assigned_location_id' => $user['assigned_location_id'] !== null ? (int) $user['assigned_location_id'] : null,
    ];
}

function api_refresh_authenticated_user(PDO $db): void
{
    if (!api_is_authenticated()) {
        return;
    }

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $now = time();
    $lastRefresh = (int) ($_SESSION['auth_user_refreshed_at'] ?? 0);

    // On read-only GET requests (except auth/users/settings), reuse fresh session
    // RBAC context for up to 120 seconds to avoid redundant DB queries across parallel API calls.
    if (
        $method === 'GET'
        && !in_array($script, ['auth.php', 'users.php', 'settings.php'], true)
        && !empty($_SESSION['auth_user']['permissions'])
        && ($now - $lastRefresh) < 120
    ) {
        return;
    }

    $context = api_load_user_context($db, (int) $_SESSION['auth_user']['id']);
    if ($context === null) {
        api_destroy_session();
        api_json_response(401, [
            'status' => 'error',
            'code' => 'ACCOUNT_DISABLED',
            'message' => 'Akun tidak aktif atau tidak ditemukan.',
        ]);
    }
    $_SESSION['auth_user'] = $context;
    $_SESSION['auth_user_refreshed_at'] = $now;
}

function api_get_saved_rbac_matrix(PDO $db): ?array
{
    try {
        $stmt = $db->prepare("SELECT setting_value FROM operational_settings WHERE setting_key = 'cfg_rbac_matrix' LIMIT 1");
        $stmt->execute();
        $val = $stmt->fetchColumn();
        if ($val && is_string($val)) {
            $decoded = json_decode($val, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
    } catch (Throwable $e) {}
    return null;
}

function api_is_admin(): bool
{
    $roles = api_current_user()['roles'] ?? [];
    return is_array($roles) && in_array('Administrator', $roles, true);
}

function api_can_read_valuation(): bool
{
    return api_is_admin() || api_has_permission('asset_valuation.read');
}

function api_require_valuation_access(): void
{
    if (!api_can_read_valuation()) {
        api_json_response(403, [
            'status' => 'error',
            'code' => 'FORBIDDEN',
            'message' => 'Hanya Administrator yang memiliki akses ke valuasi aset dan data penjualan.',
        ]);
    }
}

function api_has_permission(string $permission): bool
{
    $permissions = api_current_user()['permissions'] ?? [];
    return is_array($permissions)
        && (in_array('*', $permissions, true) || in_array($permission, $permissions, true));
}

function api_can_manage_users(array $user): bool
{
    $roles = $user['roles'] ?? [];
    $permissions = $user['permissions'] ?? [];
    return is_array($roles) && in_array('Administrator', $roles, true)
        && is_array($permissions)
        && (in_array('*', $permissions, true) || in_array('users.manage', $permissions, true));
}

function api_can_perform_user_action(array $user, string $action, int $targetUserId = 0): bool
{
    if ($action === 'change_password' && $targetUserId > 0
        && $targetUserId === (int) ($user['id'] ?? 0)) {
        return true; // Current password is verified by users.php before updating.
    }
    return api_can_manage_users($user);
}

function api_require_permission(string $permission): void
{
    if (!api_has_permission($permission)) {
        api_json_response(403, [
            'status' => 'error',
            'code' => 'FORBIDDEN',
            'message' => 'Anda tidak memiliki izin untuk tindakan ini.',
        ]);
    }
}

/**
 * Object-level authorization helpers.
 *
 * Route permissions answer "may this user use this API?". These helpers answer
 * "may this user access this specific row?". Non-global users are restricted
 * to their assigned location and to reports they created themselves.
 */
function api_has_global_location_scope(): bool
{
    return api_has_permission('scope.all_locations');
}

function api_has_global_report_scope(): bool
{
    return api_has_permission('reports.read_all');
}

function api_current_location_id(): ?int
{
    $locationId = api_current_user()['assigned_location_id'] ?? null;
    return $locationId !== null ? (int) $locationId : null;
}

function api_can_access_location(?int $locationId): bool
{
    if (api_has_global_location_scope()) {
        return true;
    }

    $assignedLocationId = api_current_location_id();
    return $assignedLocationId !== null
        && $locationId !== null
        && $assignedLocationId === $locationId;
}

function api_can_access_owner(?int $ownerId): bool
{
    if (api_has_global_report_scope()) {
        return true;
    }

    $currentUserId = api_current_user()['id'] ?? null;
    return $currentUserId !== null
        && $ownerId !== null
        && (int) $currentUserId === $ownerId;
}

function api_scope_alias(string $alias): string
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
        throw new InvalidArgumentException('Invalid SQL scope alias.');
    }
    return $alias;
}

function api_location_scope_clause(string $assetAlias = 'a', string $parameter = 'scope_location_id'): array
{
    if (api_has_global_location_scope()) {
        return ['sql' => '', 'params' => []];
    }

    $assetAlias = api_scope_alias($assetAlias);
    $parameter = api_scope_alias($parameter);
    $locationId = api_current_location_id();

    // A missing assignment is intentionally deny-all, never an implicit global scope.
    if ($locationId === null) {
        return ['sql' => '1 = 0', 'params' => []];
    }

    return [
        'sql' => $assetAlias . '.current_location_id = :' . $parameter,
        'params' => [':' . $parameter => $locationId],
    ];
}

function api_report_owner_scope_clause(string $reportAlias = 'r', string $parameter = 'scope_owner_id'): array
{
    if (api_has_global_report_scope()) {
        return ['sql' => '', 'params' => []];
    }

    $reportAlias = api_scope_alias($reportAlias);
    $parameter = api_scope_alias($parameter);
    $userId = api_current_user()['id'] ?? null;
    if ($userId === null) {
        return ['sql' => '1 = 0', 'params' => []];
    }

    return [
        'sql' => $reportAlias . '.created_by = :' . $parameter,
        'params' => [':' . $parameter => (int) $userId],
    ];
}

function api_require_asset_access(PDO $db, string $assetId): array
{
    $assetId = trim($assetId);
    if ($assetId === '') {
        api_json_response(404, [
            'status' => 'error',
            'code' => 'OBJECT_NOT_FOUND',
            'message' => 'Objek tidak ditemukan atau tidak dapat diakses.',
        ]);
    }

    $scope = api_location_scope_clause('a', 'asset_scope_location_id');
    $sql = 'SELECT a.asset_id, a.current_location_id FROM assets a WHERE a.asset_id = :asset_id';
    if ($scope['sql'] !== '') {
        $sql .= ' AND ' . $scope['sql'];
    }
    $stmt = $db->prepare($sql . ' LIMIT 1');
    $stmt->execute(array_merge([':asset_id' => $assetId], $scope['params']));
    $asset = $stmt->fetch(PDO::FETCH_ASSOC);

    // Return the same response for a missing and a cross-scope object to avoid enumeration.
    if (!$asset) {
        api_json_response(404, [
            'status' => 'error',
            'code' => 'OBJECT_NOT_FOUND',
            'message' => 'Objek tidak ditemukan atau tidak dapat diakses.',
        ]);
    }

    return $asset;
}

function api_require_work_order_access(PDO $db, string $workOrderId): array
{
    $scope = api_location_scope_clause('a', 'wo_scope_location_id');
    $sql = 'SELECT w.wo_id, w.asset_id, a.current_location_id
            FROM work_orders w
            INNER JOIN assets a ON a.asset_id = w.asset_id
            WHERE w.wo_id = :wo_id';
    if ($scope['sql'] !== '') {
        $sql .= ' AND ' . $scope['sql'];
    }
    $stmt = $db->prepare($sql . ' LIMIT 1');
    $stmt->execute(array_merge([':wo_id' => trim($workOrderId)], $scope['params']));
    $workOrder = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$workOrder) {
        api_json_response(404, [
            'status' => 'error',
            'code' => 'OBJECT_NOT_FOUND',
            'message' => 'Objek tidak ditemukan atau tidak dapat diakses.',
        ]);
    }
    return $workOrder;
}

function api_route_permission(): ?string
{
    $route = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $readWrite = static fn(string $read, string $write): string => $method === 'GET' ? $read : $write;

    $routes = [
        'init.php' => 'dashboard.read',
        'assets.php' => $readWrite('assets.read', 'assets.write'),
        'gps.php' => $readWrite('assets.read', 'assets.write'),
        'daily_monitor.php' => $readWrite('dashboard.read', 'assets.write'),
        'unit_properties.php' => 'assets.read',
        'asset_files.php' => $readWrite('assets.read', 'assets.write'),
        'asset_movement_document.php' => 'assets.read',
        'locations.php' => $readWrite('dashboard.read', 'assets.write'),
        'work_orders.php' => $readWrite('work_orders.read', 'work_orders.write'),
        'sop_wo_2027.php' => $readWrite('work_orders.read', 'work_orders.write'),
        'sop_2027_forms.php' => $readWrite('work_orders.read', 'work_orders.write'),
        'mechanic_tasks.php' => $readWrite('work_orders.read', 'work_orders.write'),
        'work_order_document.php' => 'work_orders.read',
        'work_order_support.php' => $readWrite('work_orders.read', 'work_orders.write'),
        'accidents.php' => $readWrite('accidents.read', 'accidents.write'),
        'fuel_logs.php' => $readWrite('fuel.read', 'fuel.write'),
        'inspections.php' => $readWrite('inspections.read', 'inspections.write'),
        'logistics.php' => $readWrite('logistics.read', 'logistics.write'),
        'procurement_monitoring.php' => $readWrite('logistics.read', 'logistics.write'),
        'warehouse_procurement.php' => $readWrite('logistics.read', 'logistics.write'),
        'spb_workflow.php' => $readWrite('reports.read', 'logistics.write'),
        'purchase_order_approval.php' => $readWrite('reports.read', 'logistics.write'),
        'pm_plans.php' => $readWrite('pm.read', 'pm.write'),
        'pm.php' => $readWrite('pm.read', 'pm.write'),
        'calibrations.php' => 'pm.read',
        'tire_inspections.php' => $readWrite('tires.read', 'tires.write'),
        'condition_monitoring.php' => $readWrite('tires.read', 'tires.write'),
        'productivity.php' => 'dashboard.read',
        'costs.php' => $readWrite('cost.read', 'cost.write'),
        'finance_fuel.php' => 'dashboard.read',
        'exports.php' => 'dashboard.read',
        'executive_reports.php' => 'dashboard.read',
        'trial_readiness.php' => $readWrite('dashboard.read', 'assets.write'),
        'kpi.php' => 'dashboard.read',
        'people_kpi.php' => $readWrite('dashboard.read', 'reports.write'),
        'contracts.php' => $readWrite('dashboard.read', 'assets.write'),
        'notifications.php' => 'dashboard.read',
        'notification_scheduler.php' => $readWrite('dashboard.read', 'assets.write'),
        'reports.php' => $readWrite('reports.read', 'reports.write'),
        'report_references.php' => 'reports.read',
        'administration_recap.php' => 'reports.read',
        'material_documents.php' => 'reports.read',
        'archive.php' => $readWrite('archive.read', 'archive.write'),
        'settings.php' => $readWrite('dashboard.read', 'dashboard.read'),
        // POST also supports self-service password changes. Action-level checks
        // in users.php restrict every other operation to administrators.
        'users.php' => $readWrite('users.manage', 'dashboard.read'),
        'sync.php' => 'sync.write',
        'seed_dummy.php' => 'admin.seed',
    ];

    return $routes[$route] ?? null;
}

function api_authorize_current_route(): void
{
    $permission = api_route_permission();
    if ($permission === null) {
        api_json_response(403, [
            'status' => 'error',
            'code' => 'ROUTE_NOT_AUTHORIZED',
            'message' => 'Route belum memiliki kebijakan akses.',
        ]);
    }
    api_require_permission($permission);
}

function api_bootstrap_request(bool $authenticationOptional = false): void
{
    api_load_env();
    api_apply_security_headers();
    api_start_session();

    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'OPTIONS') {
        http_response_code(204);
        exit;
    }

    api_csrf_token();
    if (!$authenticationOptional) {
        api_require_authenticated();
    }

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        api_verify_csrf();
    }
}
