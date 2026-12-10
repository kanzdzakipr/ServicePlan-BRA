<?php
declare(strict_types=1);

require_once 'db.php';
require_once dirname(__DIR__) . '/core/AuthMiddleware.php';
require_once dirname(__DIR__) . '/core/AssetDocumentService.php';
$db = Database::getInstance();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

/**
 * Generate a deterministic sequential filename following <ASSET_ID>-photo-<angle>-<NN>.<ext>.
 */
function asset_photo_standard_filename(string $unitDir, string $cleanAssetId, string $angle, string $ext): string
{
    $angleSlug = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $angle) ?: 'other');
    $prefix = $cleanAssetId . '-photo-' . $angleSlug . '-';
    $maxSeq = 0;
    if (is_dir($unitDir)) {
        $pattern = '/^' . preg_quote($prefix, '/') . '(\d+)\.(png|jpe?g)$/i';
        foreach (@scandir($unitDir) ?: [] as $entry) {
            if (preg_match($pattern, $entry, $m)) {
                $seq = (int) $m[1];
                if ($seq > $maxSeq) {
                    $maxSeq = $seq;
                }
            }
        }
    }
    $nextSeq = $maxSeq + 1;
    do {
        $candidate = sprintf('%s%02d.%s', $prefix, $nextSeq, $ext);
        $nextSeq++;
    } while (file_exists($unitDir . DIRECTORY_SEPARATOR . $candidate));

    return $candidate;
}

if ($method === 'PATCH' || ($method === 'POST' && strtolower(trim((string) ($_POST['action'] ?? ''))) === 'update_photo')) {
    AuthMiddleware::checkAccess('asset', 'U');
    $payload = $_POST;
    if ($method === 'PATCH') {
        $raw = file_get_contents('php://input');
        $decoded = json_decode((string) $raw, true);
        if (is_array($decoded)) {
            $payload = array_merge($payload, $decoded);
        }
    }

    $photoId = (int) ($payload['photo_id'] ?? $_GET['photo_id'] ?? 0);
    if ($photoId <= 0) {
        api_json_response(422, ['status' => 'error', 'message' => 'ID foto tidak valid.']);
    }

    $stmt = $db->prepare('SELECT photo_id, asset_id, photo_title, photo_angle, photo_url FROM asset_gallery_photos WHERE photo_id = :id');
    $stmt->execute([':id' => $photoId]);
    $photo = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$photo) {
        api_json_response(404, ['status' => 'error', 'message' => 'Foto tidak ditemukan.']);
    }

    $assetId = (string) $photo['asset_id'];
    api_require_asset_access($db, $assetId);

    $allowedAngles = ['Front', 'Right', 'Left', 'Cabin', 'Engine', 'SerialPlate', 'Other'];
    $angle = trim((string) ($payload['angle'] ?? $photo['photo_angle'] ?? 'Other'));
    if (!in_array($angle, $allowedAngles, true)) {
        $angle = 'Other';
    }
    $title = trim((string) ($payload['title'] ?? $photo['photo_title'] ?? ''));
    if ($title === '') {
        api_json_response(422, ['status' => 'error', 'message' => 'Judul foto tidak boleh kosong.']);
    }
    $title = mb_substr($title, 0, 150);

    $newUrl = (string) $photo['photo_url'];
    $cleanAssetId = preg_replace('/[^A-Za-z0-9_\-]/', '', $assetId) ?: 'misc';
    $baseDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'assets';
    $oldPath = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $newUrl));
    $baseReal = realpath($baseDir);
    $angleChanged = strcasecmp((string) ($photo['photo_angle'] ?? ''), $angle) !== 0;
    $isRandomHash = (bool) preg_match('/^[0-9a-f]{32}\.(png|jpe?g)$/i', basename($newUrl));

    if ($baseReal && $oldPath && str_starts_with($oldPath, $baseReal . DIRECTORY_SEPARATOR) && is_file($oldPath) && ($angleChanged || $isRandomHash)) {
        $unitDir = $baseDir . DIRECTORY_SEPARATOR . 'units' . DIRECTORY_SEPARATOR . $cleanAssetId;
        if (!is_dir($unitDir)) {
            @mkdir($unitDir, 0750, true);
        }
        $ext = strtolower(pathinfo($oldPath, PATHINFO_EXTENSION)) ?: 'jpg';
        $newFilename = asset_photo_standard_filename($unitDir, $cleanAssetId, $angle, $ext);
        $newPath = $unitDir . DIRECTORY_SEPARATOR . $newFilename;
        if (@rename($oldPath, $newPath)) {
            $newUrl = 'uploads/assets/units/' . $cleanAssetId . '/' . $newFilename;
        }
    }

    $upd = $db->prepare('UPDATE asset_gallery_photos SET photo_title = :title, photo_angle = :angle, photo_url = :url WHERE photo_id = :id');
    $upd->execute([
        ':title' => $title,
        ':angle' => $angle,
        ':url' => $newUrl,
        ':id' => $photoId,
    ]);

    api_json_response(200, [
        'status' => 'success',
        'message' => 'Detail foto berhasil diperbarui.',
        'photo_id' => $photoId,
        'photo_title' => $title,
        'photo_angle' => $angle,
        'photo_url' => $newUrl,
    ]);
}

if ($method === 'POST') {
    AuthMiddleware::checkAccess('asset', 'U');
    $assetId = trim((string) ($_POST['asset_id'] ?? ''));
    api_require_asset_access($db, $assetId);
    $kind = strtolower(trim((string) ($_POST['kind'] ?? '')));
    $isPdfDoc = $kind !== 'photo';
    $documentType = null;
    if ($isPdfDoc) {
        try {
            $documentType = AssetDocumentService::normalizeType($kind);
            $issuedDate = AssetDocumentService::nullableDate($_POST['issued_date'] ?? null, 'Tanggal terbit');
            $expiryDate = AssetDocumentService::nullableDate($_POST['expiry_date'] ?? null, 'Tanggal kedaluwarsa');
            if ($issuedDate !== null && $expiryDate !== null && $expiryDate < $issuedDate) {
                throw new InvalidArgumentException('Tanggal kedaluwarsa tidak boleh sebelum tanggal terbit.');
            }
        } catch (InvalidArgumentException $e) {
            api_json_response(422, ['status' => 'error', 'message' => $e->getMessage()]);
        }
    }
    if ($kind !== 'photo' && !$isPdfDoc) api_json_response(422, ['status' => 'error', 'message' => 'Jenis berkas tidak valid.']);
    $file = $_FILES['file'] ?? null;
    if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) api_json_response(422, ['status' => 'error', 'message' => 'Berkas tidak berhasil diunggah.']);
    $size = (int) ($file['size'] ?? 0);
    $limit = $isPdfDoc ? 25 * 1024 * 1024 : 5 * 1024 * 1024;
    if ($size <= 0 || $size > $limit) api_json_response(422, ['status' => 'error', 'message' => 'Ukuran berkas tidak valid atau melebihi batas.']);
    $tmp = (string) ($file['tmp_name'] ?? '');
    if (!is_uploaded_file($tmp)) api_json_response(422, ['status' => 'error', 'message' => 'Sumber berkas tidak valid.']);

    // Validasi ekstensi dan tipe file khusus foto (hanya PNG, JPG, JPEG)
    if ($kind === 'photo') {
        $origExt = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($origExt, ['png', 'jpg', 'jpeg'], true)) {
            api_json_response(422, ['status' => 'error', 'message' => 'Format file tidak didukung. Hanya file PNG, JPG, dan JPEG yang diperbolehkan.']);
        }
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $allowed = $isPdfDoc ? ['application/pdf' => 'pdf'] : ['image/jpeg' => 'jpg', 'image/png' => 'png'];
    if (!isset($allowed[$mime]) || ($kind === 'photo' && @getimagesize($tmp) === false)) {
        api_json_response(422, ['status' => 'error', 'message' => $isPdfDoc ? 'Dokumen harus berupa file PDF yang valid.' : 'Hanya file format PNG, JPG, atau JPEG yang diterima.']);
    }
    if ($isPdfDoc && file_get_contents($tmp, false, null, 0, 5) !== '%PDF-') api_json_response(422, ['status' => 'error', 'message' => 'Isi PDF tidak valid.']);
    $cleanAssetId = preg_replace('/[^A-Za-z0-9_\-]/', '', $assetId);
    if ($cleanAssetId === '') {
        $cleanAssetId = 'misc';
    }

    $baseDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'assets';
    $unitDir = $baseDir . DIRECTORY_SEPARATOR . 'units' . DIRECTORY_SEPARATOR . $cleanAssetId;
    if (!is_dir($unitDir) && !mkdir($unitDir, 0750, true) && !is_dir($unitDir)) {
        api_json_response(500, ['status' => 'error', 'message' => 'Folder unit aset tidak tersedia.']);
    }
    $deny = $baseDir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!file_exists($deny)) file_put_contents($deny, 'Require all denied' . PHP_EOL);

    $title = trim((string) ($_POST['title'] ?? pathinfo((string) ($file['name'] ?? ''), PATHINFO_FILENAME)));
    $angle = (string) ($_POST['angle'] ?? 'Other');
    if (!in_array($angle, ['Front', 'Right', 'Left', 'Cabin', 'Engine', 'SerialPlate', 'Other'], true)) {
        $angle = 'Other';
    }

    $filename = ($kind === 'photo')
        ? asset_photo_standard_filename($unitDir, $cleanAssetId, $angle, $allowed[$mime])
        : (bin2hex(random_bytes(16)) . '.' . $allowed[$mime]);
    $fullPath = $unitDir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($tmp, $fullPath)) api_json_response(500, ['status' => 'error', 'message' => 'Berkas gagal disimpan.']);
    $relative = 'uploads/assets/units/' . $cleanAssetId . '/' . $filename;
    $photoId = null;
    $documentId = null;
    try {
        $db->beginTransaction();
        if ($kind === 'photo') {
            $stmt = $db->prepare('INSERT INTO asset_gallery_photos (asset_id, photo_title, photo_angle, photo_url) VALUES (:id, :title, :angle, :url)');
            $stmt->execute([':id' => $assetId, ':title' => mb_substr($title ?: 'Foto aset', 0, 150), ':angle' => $angle, ':url' => $relative]);
            $photoId = (int) $db->lastInsertId();
        } elseif ($kind === 'silo') {
            $stmt = $db->prepare('UPDATE assets SET silo_pdf_url = :url WHERE asset_id = :id');
            $stmt->execute([':url' => $relative, ':id' => $assetId]);
        } elseif ($kind === 'stnk') {
            $stmt = $db->prepare('UPDATE assets SET stnk_pdf_url = :url WHERE asset_id = :id');
            $stmt->execute([':url' => $relative, ':id' => $assetId]);
        } elseif ($kind === 'kir') {
            $stmt = $db->prepare('UPDATE assets SET kir_pdf_url = :url WHERE asset_id = :id');
            $stmt->execute([':url' => $relative, ':id' => $assetId]);
        } elseif ($kind === 'pdf' || $kind === 'manual') {
            $stmt = $db->prepare('UPDATE assets SET service_manual_pdf_url = :url WHERE asset_id = :id');
            $stmt->execute([':url' => $relative, ':id' => $assetId]);
        }
        if ($documentType !== null) {
            $user = api_current_user();
            $documentId = AssetDocumentService::replaceActive($db, [
                'asset_id' => $assetId,
                'document_type' => $documentType,
                'document_title' => $_POST['title'] ?? AssetDocumentService::label($documentType),
                'document_number' => $_POST['document_number'] ?? null,
                'issued_date' => $issuedDate ?? null,
                'expiry_date' => $expiryDate ?? null,
                'file_url' => $relative,
                'notes' => $_POST['notes'] ?? null,
                'uploaded_by' => $user['id'] ?? $user['user_id'] ?? null,
            ]);
            $legacyExpiryColumns = [
                'stnk' => 'legal_stnk_expiry',
                'kir' => 'legal_kir_expiry',
                'silo' => 'legal_silo_expiry',
            ];
            if (isset($legacyExpiryColumns[$documentType]) && ($expiryDate ?? null) !== null) {
                $column = $legacyExpiryColumns[$documentType];
                $expiryStmt = $db->prepare("UPDATE assets SET `$column` = :expiry WHERE asset_id = :id");
                $expiryStmt->execute([':expiry' => $expiryDate, ':id' => $assetId]);
            }
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        @unlink($fullPath);
        error_log('Asset document DB update failed: ' . $e->getMessage());
        api_json_response(500, ['status' => 'error', 'message' => 'Metadata berkas gagal disimpan.']);
    }
    api_json_response(201, [
        'status' => 'success',
        'message' => 'Berkas berhasil diunggah dan disimpan ke database.',
        'photo_id' => $photoId,
        'document_id' => $documentId,
        'file_url' => $relative,
        'photo_url' => $kind === 'photo' ? $relative : null,
    ]);
}

if ($method === 'DELETE') {
    AuthMiddleware::checkAccess('asset', 'U');
    $documentId = (int) ($_GET['document_id'] ?? 0);
    if ($documentId > 0) {
        $document = AssetDocumentService::findActive($db, $documentId);
        if (!$document) api_json_response(404, ['status' => 'error', 'message' => 'Dokumen tidak ditemukan.']);
        api_require_asset_access($db, (string) $document['asset_id']);
        $db->beginTransaction();
        try {
            AssetDocumentService::deactivate($db, $documentId);
            $legacyColumns = ['manual' => 'service_manual_pdf_url', 'silo' => 'silo_pdf_url', 'stnk' => 'stnk_pdf_url', 'kir' => 'kir_pdf_url'];
            if (isset($legacyColumns[$document['document_type']])) {
                $column = $legacyColumns[$document['document_type']];
                $clear = $db->prepare("UPDATE assets SET `$column` = NULL WHERE asset_id = :id AND `$column` = :url");
                $clear->execute([':id' => $document['asset_id'], ':url' => $document['file_url']]);
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            api_json_response(500, ['status' => 'error', 'message' => 'Dokumen gagal dinonaktifkan.']);
        }
        $base = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'assets');
        $path = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $document['file_url']));
        if ($base && $path && str_starts_with($path, $base . DIRECTORY_SEPARATOR) && is_file($path)) @unlink($path);
        api_json_response(200, ['status' => 'success', 'message' => 'Dokumen berhasil dinonaktifkan.']);
    }
    $photoId = (int) ($_GET['photo_id'] ?? 0);
    if ($photoId <= 0) {
        api_json_response(422, ['status' => 'error', 'message' => 'ID foto tidak valid.']);
    }
    $stmt = $db->prepare('SELECT photo_id, asset_id, photo_url FROM asset_gallery_photos WHERE photo_id = :id');
    $stmt->execute([':id' => $photoId]);
    $photo = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$photo) {
        api_json_response(404, ['status' => 'error', 'message' => 'Foto tidak ditemukan.']);
    }
    api_require_asset_access($db, (string) $photo['asset_id']);
    $delStmt = $db->prepare('DELETE FROM asset_gallery_photos WHERE photo_id = :id');
    $delStmt->execute([':id' => $photoId]);
    $base = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'assets');
    $path = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $photo['photo_url']));
    if ($base && $path && str_starts_with($path, $base . DIRECTORY_SEPARATOR) && is_file($path)) {
        @unlink($path);
    }
    api_json_response(200, ['status' => 'success', 'message' => 'Foto berhasil dihapus dari database.']);
}

if ($method !== 'GET') api_json_response(405, ['status' => 'error', 'message' => 'Metode tidak didukung.']);
AuthMiddleware::checkAccess('asset', 'R');
$kind = (string) ($_GET['kind'] ?? '');
if (($_GET['action'] ?? '') === 'list') {
    $assetId = trim((string) ($_GET['asset_id'] ?? ''));
    api_require_asset_access($db, $assetId);
    api_json_response(200, [
        'status' => 'success',
        'types' => AssetDocumentService::types(),
        'documents' => AssetDocumentService::listActive($db, $assetId),
    ]);
}
if ($kind === 'photo') {
    $stmt = $db->prepare('SELECT asset_id, photo_url AS path FROM asset_gallery_photos WHERE photo_id = :id');
    $stmt->execute([':id' => (int) ($_GET['photo_id'] ?? 0)]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
} elseif ($kind === 'document') {
    $item = AssetDocumentService::findActive($db, (int) ($_GET['document_id'] ?? 0));
    if ($item) $item['path'] = $item['file_url'];
} elseif ($kind === 'pdf' || $kind === 'manual') {
    $stmt = $db->prepare('SELECT asset_id, service_manual_pdf_url AS path FROM assets WHERE asset_id = :id');
    $stmt->execute([':id' => (string) ($_GET['asset_id'] ?? '')]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
} elseif ($kind === 'silo') {
    $stmt = $db->prepare('SELECT asset_id, silo_pdf_url AS path FROM assets WHERE asset_id = :id');
    $stmt->execute([':id' => (string) ($_GET['asset_id'] ?? '')]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
} elseif ($kind === 'stnk') {
    $stmt = $db->prepare('SELECT asset_id, stnk_pdf_url AS path FROM assets WHERE asset_id = :id');
    $stmt->execute([':id' => (string) ($_GET['asset_id'] ?? '')]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
} elseif ($kind === 'kir') {
    $stmt = $db->prepare('SELECT asset_id, kir_pdf_url AS path FROM assets WHERE asset_id = :id');
    $stmt->execute([':id' => (string) ($_GET['asset_id'] ?? '')]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
} else {
    api_json_response(422, ['status' => 'error', 'message' => 'Jenis berkas tidak valid.']);
}
if (!$item || empty($item['path'])) api_json_response(404, ['status' => 'error', 'message' => 'Berkas tidak ditemukan.']);
api_require_asset_access($db, (string) $item['asset_id']);
$base = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'assets');
$path = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $item['path']));
if (!$base || !$path || !str_starts_with($path, $base . DIRECTORY_SEPARATOR) || !is_file($path)) api_json_response(404, ['status' => 'error', 'message' => 'Berkas tidak ditemukan.']);
$isPdf = $kind !== 'photo';
header('Content-Type: ' . ($isPdf ? 'application/pdf' : ((new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream')));
header('Content-Disposition: inline; filename="' . basename($path) . '"');
header('Content-Length: ' . filesize($path));
readfile($path);
exit;
