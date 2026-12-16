<?php
declare(strict_types=1);

require_once 'db.php';

$db = Database::getInstance();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    api_json_response(405, [
        'status' => 'error',
        'code' => 'METHOD_NOT_ALLOWED',
        'message' => 'Endpoint arsip material hanya mendukung GET.',
    ]);
}

$isPayrollDoc = static function (string $docPath): bool {
    $decoded = rawurldecode($docPath);
    return (bool) preg_match('/(PERHITUNGAN.*GAJI|PAYROLL|SLIP.*GAJI|TANDA.*TERIMA)/i', $decoded)
        || (bool) preg_match('/(PERHITUNGAN.*GAJI|PAYROLL|SLIP.*GAJI|TANDA.*TERIMA)/i', $docPath);
};
$canReadPayrollDocs = function_exists('api_current_user_can')
    ? (api_current_user_can('payroll.read') || in_array(api_current_role_name(), ['Administrator', 'HRD Manager'], true))
    : false;

$path = trim((string) ($_GET['path'] ?? ''));
$category = trim((string) ($_GET['category'] ?? ''));
if ($path !== '') {
    if ($isPayrollDoc($path) && !$canReadPayrollDocs) {
        api_json_response(403, [
            'status' => 'error',
            'code' => 'FORBIDDEN_PAYROLL_DOCUMENT',
            'message' => 'Akses ke dokumen payroll dibatasi hanya untuk Administrator / HRD Manager.',
        ]);
    }
    $statement = $db->prepare(
        'SELECT relative_path, category, file_name, title, content_markdown, content_sha256,
                content_bytes, source_modified_at, mapping_target, synced_at
         FROM material_documents
         WHERE relative_path = :path AND source_exists = 1
         LIMIT 1'
    );
    $statement->execute([':path' => str_replace('\\', '/', $path)]);
    $document = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$document) {
        api_json_response(404, [
            'status' => 'error',
            'code' => 'DOCUMENT_NOT_FOUND',
            'message' => 'Dokumen material tidak ditemukan.',
        ]);
    }
    api_json_response(200, ['status' => 'success', 'data' => $document]);
}

$params = [];
$where = 'WHERE source_exists = 1';
if ($category !== '') {
    $where .= ' AND category = :category';
    $params[':category'] = $category;
}
$statement = $db->prepare(
    "SELECT relative_path, category, file_name, title, content_sha256, content_bytes,
            source_modified_at, mapping_target, synced_at
     FROM material_documents {$where}
     ORDER BY category, relative_path"
);
$statement->execute($params);
$rows = $statement->fetchAll(PDO::FETCH_ASSOC);
if (!$canReadPayrollDocs) {
    $rows = array_values(array_filter($rows, static function (array $row) use ($isPayrollDoc): bool {
        return !$isPayrollDoc((string) ($row['relative_path'] ?? ''))
            && !$isPayrollDoc((string) ($row['file_name'] ?? ''));
    }));
}
api_json_response(200, [
    'status' => 'success',
    'data' => $rows,
]);
