<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/core/AuthMiddleware.php';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    api_json_response(405, ['status' => 'error', 'message' => 'Dokumen hanya dapat dibaca (GET).']);
}

AuthMiddleware::checkAccess('asset', 'R');

$db = Database::getInstance();
$movementId = (int) ($_GET['movement_id'] ?? $_GET['id'] ?? 0);
$assetIdParam = trim((string) ($_GET['asset_id'] ?? ''));

$sql = "
    SELECT am.*,
           a.asset_code, a.hull_number, a.alias_name, a.make_model, a.category,
           a.serial_number, a.license_plate, a.chassis_number, a.last_hm_km, a.year_manufacture,
           a.capacity, a.warranty, a.legal_stnk_expiry, a.legal_kir_expiry, a.legal_silo_expiry,
           origin.location_name AS from_location_name, origin.location_type AS from_location_type, origin.region AS from_region,
           destination.location_name AS to_location_name, destination.location_type AS to_location_type, destination.region AS to_region,
           requester.full_name AS requester_name, requester.username AS requester_username,
           approver.full_name AS approver_name
    FROM asset_movements am
    INNER JOIN assets a ON a.asset_id = am.asset_id
    LEFT JOIN locations origin ON origin.location_id = am.from_location_id
    INNER JOIN locations destination ON destination.location_id = am.to_location_id
    LEFT JOIN users requester ON requester.user_id = am.requested_by
    LEFT JOIN users approver ON approver.user_id = am.approved_by
";

if ($movementId > 0) {
    $stmt = $db->prepare($sql . " WHERE am.movement_id = :mid LIMIT 1");
    $stmt->execute([':mid' => $movementId]);
    $doc = $stmt->fetch(PDO::FETCH_ASSOC);
} elseif ($assetIdParam !== '') {
    $stmt = $db->prepare($sql . " WHERE am.asset_id = :aid ORDER BY am.movement_date DESC, am.movement_id DESC LIMIT 1");
    $stmt->execute([':aid' => $assetIdParam]);
    $doc = $stmt->fetch(PDO::FETCH_ASSOC);
} else {
    api_json_response(422, ['status' => 'error', 'message' => 'Parameter movement_id atau asset_id wajib disertakan.']);
}

if (!$doc) {
    api_json_response(404, ['status' => 'error', 'message' => 'Dokumen mutasi/perpindahan lokasi tidak ditemukan.']);
}

$esc = static fn($v): string => htmlspecialchars((string) ($v ?? '-'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$bastNum = trim((string) ($doc['bast_number'] ?? ''));
if ($bastNum === '') {
    $bastNum = 'BAST-MUT/' . date('Y/m/', strtotime((string) $doc['movement_date'])) . str_pad((string) $doc['movement_id'], 4, '0', STR_PAD_LEFT);
}

$effectiveDate = !empty($doc['movement_date'])
    ? date('d F Y', strtotime((string) $doc['movement_date']))
    : date('d F Y');

$createdTime = !empty($doc['movement_date'])
    ? date('H:i \W\I\B', strtotime((string) $doc['movement_date']))
    : '-';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BAST Mutasi Unit - <?= $esc($doc['asset_id']) ?> (<?= $esc($bastNum) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: Arial, "Helvetica Neue", Helvetica, sans-serif;
            color: #0f172a;
            background: #f8fafc;
            margin: 0;
            padding: 24px;
            font-size: 13px;
            line-height: 1.5;
        }
        .page-container {
            max-width: 860px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 36px 42px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        }
        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 860px;
            margin: 0 auto 16px auto;
        }
        .btn-print {
            background: #0284c7;
            color: #fff;
            border: none;
            padding: 8px 16px;
            font-size: 13px;
            font-weight: 700;
            border-radius: 6px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn-print:hover { background: #0369a1; }
        .btn-back {
            background: #e2e8f0;
            color: #334155;
            border: none;
            padding: 8px 14px;
            font-size: 13px;
            font-weight: 600;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
        }
        .doc-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 16px;
            margin-bottom: 20px;
        }
        .company-title h2 { margin: 0; font-size: 18px; color: #0f172a; font-weight: 800; letter-spacing: 0.5px; }
        .company-title p { margin: 2px 0 0 0; color: #64748b; font-size: 11px; }
        .doc-badge {
            text-align: right;
            border-left: 2px solid #e2e8f0;
            padding-left: 16px;
        }
        .doc-badge .doc-name { font-size: 14px; font-weight: 800; color: #0284c7; text-transform: uppercase; }
        .doc-badge .doc-num { font-size: 12px; font-family: monospace; font-weight: 700; color: #334155; margin-top: 3px; }
        
        .section-box {
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            margin-bottom: 20px;
            overflow: hidden;
        }
        .section-header {
            background: #f1f5f9;
            padding: 8px 14px;
            font-weight: 700;
            font-size: 12px;
            color: #1e293b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .table-data {
            width: 100%;
            border-collapse: collapse;
        }
        .table-data td, .table-data th {
            padding: 8px 14px;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: top;
        }
        .table-data tr:last-child td { border-bottom: none; }
        .table-data th {
            width: 25%;
            background: #fafafa;
            color: #475569;
            font-weight: 600;
            font-size: 12px;
            border-right: 1px solid #e2e8f0;
        }
        .table-data td { width: 75%; color: #0f172a; font-weight: 500; }
        .route-badge {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 6px 12px;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 6px;
            font-weight: 700;
            color: #0284c7;
            font-size: 13px;
        }

        .signatures-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-top: 36px;
            text-align: center;
        }
        .signature-box {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 12px 8px;
            background: #ffffff;
        }
        .sig-role {
            font-size: 11px;
            font-weight: 700;
            color: #475569;
            text-transform: uppercase;
            border-bottom: 1px dashed #cbd5e1;
            padding-bottom: 6px;
            margin-bottom: 54px;
        }
        .sig-name {
            font-size: 12px;
            font-weight: 700;
            color: #0f172a;
            border-bottom: 1px solid #94a3b8;
            padding-bottom: 2px;
            margin: 0 10px;
        }
        .sig-note { font-size: 10px; color: #64748b; margin-top: 4px; }

        .doc-footer {
            margin-top: 30px;
            padding-top: 12px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            color: #94a3b8;
            font-size: 10px;
        }

        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .page-container {
                border: none;
                box-shadow: none;
                padding: 10mm 12mm;
                max-width: 100%;
            }
            .section-box { page-break-inside: avoid; }
            .signatures-grid { page-break-inside: avoid; }
        }
    </style>
</head>
<body>

    <div class="toolbar">
        <a href="javascript:window.close()" class="btn-back"><i class="fa-solid fa-arrow-left"></i> Tutup</a>
        <button onclick="window.print()" class="btn-print"><i class="fa-solid fa-print"></i> Cetak / Simpan PDF</button>
    </div>

    <div class="page-container">
        <!-- Header Dokumen -->
        <div class="doc-header">
            <div class="company-title">
                <h2>PT BINA REKAYASA ANUGRAH</h2>
                <p>Heavy Equipment, Fleet Management &amp; Operational Engineering</p>
            </div>
            <div class="doc-badge">
                <div class="doc-name">SURAT JALAN &amp; BAST MUTASI</div>
                <div class="doc-num"><?= $esc($bastNum) ?></div>
            </div>
        </div>

        <div style="margin-bottom: 18px; color:#334155; font-size: 12.5px;">
            Pada hari ini, tanggal <strong><?= $esc($effectiveDate) ?></strong>, telah disepakati dan dicatatkan perpindahan / mutasi operasional alat berat sebagai berikut:
        </div>

        <!-- Bagian 1: Rute & Keperluan Mutasi -->
        <div class="section-box">
            <div class="section-header">
                <i class="fa-solid fa-route"></i> RUTE &amp; INFORMASI MUTASI OPERASIONAL
            </div>
            <table class="table-data">
                <tr>
                    <th>Rute Perpindahan</th>
                    <td>
                        <div class="route-badge">
                            <span><i class="fa-solid fa-map-pin"></i> <?= $esc($doc['from_location_name'] ?: 'Lokasi Awal') ?></span>
                            <i class="fa-solid fa-arrow-right-long" style="color:#0284c7;"></i>
                            <span><i class="fa-solid fa-location-dot" style="color:#ef4444;"></i> <?= $esc($doc['to_location_name']) ?></span>
                        </div>
                    </td>
                </tr>
                <tr>
                    <th>Nomor Referensi BAST</th>
                    <td><strong><?= $esc($bastNum) ?></strong></td>
                </tr>
                <tr>
                    <th>Tanggal &amp; Waktu Efektif</th>
                    <td><?= $esc($effectiveDate) ?> &bull; <?= $esc($createdTime) ?></td>
                </tr>
                <tr>
                    <th>Keperluan / Alasan Mutasi</th>
                    <td><strong><?= $esc($doc['notes'] ?: 'Mobilisasi unit untuk operasional proyek') ?></strong></td>
                </tr>
            </table>
        </div>

        <!-- Bagian 2: Spesifikasi & Identitas Alat Berat -->
        <div class="section-box">
            <div class="section-header">
                <i class="fa-solid fa-truck-monster"></i> IDENTITAS ALAT BERAT (HEAVY EQUIPMENT)
            </div>
            <table class="table-data">
                <tr>
                    <th>Kode Aset / Unit ID</th>
                    <td><strong style="font-size:14px; font-family:monospace; color:#0284c7;"><?= $esc($doc['asset_id']) ?></strong> (Kode: <?= $esc($doc['asset_code'] ?: '-') ?>)</td>
                </tr>
                <tr>
                    <th>Nomor Lambung / Panggilan</th>
                    <td><strong><?= $esc($doc['hull_number'] ?: $doc['alias_name'] ?: '-') ?></strong></td>
                </tr>
                <tr>
                    <th>Model / Kategori Unit</th>
                    <td><?= $esc($doc['make_model']) ?> &mdash; <span style="background:#f1f5f9; padding:2px 6px; border-radius:4px;"><?= $esc($doc['category']) ?></span></td>
                </tr>
                <tr>
                    <th>Serial Number (S/N)</th>
                    <td style="font-family:monospace;"><?= $esc($doc['serial_number'] ?: 'Belum terdaftar') ?></td>
                </tr>
                <tr>
                    <th>Pelat Kendaraan / Rangka</th>
                    <td style="font-family:monospace;">Pelat: <?= $esc($doc['license_plate'] ?: '-') ?> | Rangka: <?= $esc($doc['chassis_number'] ?: '-') ?></td>
                </tr>
                <tr>
                    <th>Tahun / Kapasitas</th>
                    <td><?= $esc($doc['year_manufacture'] ?: '-') ?> | Kapasitas: <?= $esc($doc['capacity'] ?: '-') ?></td>
                </tr>
                <tr>
                    <th>Hour Meter (HM) / KM Terakhir</th>
                    <td><strong><?= $doc['last_hm_km'] !== null ? number_format((float) $doc['last_hm_km'], 1, ',', '.') . ' HM' : 'Belum tercatat' ?></strong></td>
                </tr>
            </table>
        </div>

        <!-- Bagian 3: Legalitas & Catatan Verifikasi Fisik -->
        <div class="section-box">
            <div class="section-header">
                <i class="fa-solid fa-clipboard-check"></i> LEGALITAS &amp; STATUS DOKUMEN FISIK
            </div>
            <table class="table-data">
                <tr>
                    <th>Masa Berlaku STNK</th>
                    <td><?= $esc($doc['legal_stnk_expiry'] ?: 'Tidak ada / Sesuai fisik') ?></td>
                </tr>
                <tr>
                    <th>Masa Berlaku Uji KIR</th>
                    <td><?= $esc($doc['legal_kir_expiry'] ?: 'Tidak ada / Sesuai fisik') ?></td>
                </tr>
                <tr>
                    <th>Sertifikat SILO K3</th>
                    <td><?= $esc($doc['legal_silo_expiry'] ?: 'Tidak ada / Sesuai fisik') ?></td>
                </tr>
                <tr>
                    <th>Pernyataan Serah Terima</th>
                    <td style="font-size:12px; color:#475569;">
                        Unit alat berat diserahkan dalam kondisi operasional dan telah diverifikasi kelengkapan komponen utamanya saat serah terima di lokasi.
                    </td>
                </tr>
            </table>
        </div>

        <!-- Kolom Tanda Tangan 3 Pihak -->
        <div class="signatures-grid">
            <div class="signature-box">
                <div class="sig-role">Yang Menyerahkan<br><small style="color:#64748b;"><?= $esc($doc['from_location_name'] ?: 'Lokasi Asal') ?></small></div>
                <div class="sig-name"><?= $esc($doc['requester_name'] ?: 'Petugas Asal') ?></div>
                <div class="sig-note">Tanda Tangan &amp; Tanggal</div>
            </div>
            <div class="signature-box">
                <div class="sig-role">Yang Menerima<br><small style="color:#64748b;"><?= $esc($doc['to_location_name']) ?></small></div>
                <div class="sig-name">( &hellip;&hellip;&hellip;&hellip;&hellip;&hellip;&hellip;&hellip;&hellip;&hellip;&hellip;&hellip;&hellip;&hellip; )</div>
                <div class="sig-note">PIC Site / Yard Penerima</div>
            </div>
            <div class="signature-box">
                <div class="sig-role">Mengetahui &amp; Menyetujui<br><small style="color:#64748b;">Equipment Management</small></div>
                <div class="sig-name"><?= $esc($doc['approver_name'] ?: 'Maintenance Planner / Head') ?></div>
                <div class="sig-note">Equipment &amp; Asset Management</div>
            </div>
        </div>

        <!-- Footer -->
        <div class="doc-footer">
            <span>Dicetak secara digital oleh sistem ServicePlan-BRA pada: <?= date('d M Y, H:i') ?> WIB</span>
            <span>Dokumen sah mutasi internal PT Bina Rekayasa Anugrah</span>
        </div>
    </div>

</body>
</html>
