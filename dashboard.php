<?php
declare(strict_types=1);

define('API_AUTH_OPTIONAL', true);
require_once __DIR__ . '/api/db.php';

if (!api_is_authenticated()) {
    header('Content-Type: text/html; charset=UTF-8');
    header('Location: index.html?reason=session', true, 302);
    exit;
}

$db = Database::getInstance();
$context = api_load_user_context($db, (int) api_current_user()['id']);
if ($context === null) {
    api_destroy_session();
    header('Location: index.html?reason=account', true, 302);
    exit;
}

$_SESSION['auth_user'] = $context;
$_SESSION['auth_user_refreshed_at'] = time();
if (!api_has_permission('dashboard.read')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Akses dashboard ditolak.');
}

// Warm CSRF token in session and release session file lock immediately so
// streaming the HTML view never blocks parallel initial API requests on Hostinger.
api_csrf_token();
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

// Valuasi aset adalah data keuangan terbatas. Nilai ini dipakai oleh view
// untuk tidak merender markup maupun data JavaScript sensitif bagi non-admin.
$canViewAssetValuation = in_array('Administrator', (array) ($context['roles'] ?? []), true);

api_enable_http_compression();
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

define('DASHBOARD_RENDER_ALLOWED', true);
require __DIR__ . '/dashboard.view.php';
