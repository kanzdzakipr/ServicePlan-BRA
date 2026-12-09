<?php
declare(strict_types=1);

final class AssetDocumentService
{
    private const TYPES = [
        'manual' => 'Manual / PDF JO Servis',
        'stnk' => 'STNK',
        'kir' => 'KIR',
        'silo' => 'SILO K3',
        'bpkb' => 'BPKB',
        'invoice' => 'Faktur Pembelian',
        'insurance' => 'Polis Asuransi',
        'certificate' => 'Sertifikat / Perizinan',
        'permit' => 'Izin Operasional',
        'feasibility' => 'Uji Kelayakan',
    ];

    public static function types(): array
    {
        return self::TYPES;
    }

    public static function normalizeType(string $type): string
    {
        $normalized = strtolower(trim($type));
        if ($normalized === 'pdf') {
            $normalized = 'manual';
        }
        if (!array_key_exists($normalized, self::TYPES)) {
            throw new InvalidArgumentException('Jenis dokumen aset tidak valid.');
        }
        return $normalized;
    }

    public static function label(string $type): string
    {
        return self::TYPES[self::normalizeType($type)];
    }

    public static function nullableDate(mixed $value, string $fieldLabel): ?string
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return null;
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        $errors = DateTimeImmutable::getLastErrors();
        if ($parsed === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $parsed->format('Y-m-d') !== $raw) {
            throw new InvalidArgumentException($fieldLabel . ' harus berformat YYYY-MM-DD.');
        }
        return $raw;
    }

    public static function expiryStatus(?string $expiryDate, ?string $today = null): string
    {
        if ($expiryDate === null || $expiryDate === '') {
            return 'NO_EXPIRY';
        }
        $base = new DateTimeImmutable($today ?: 'today');
        $expiry = new DateTimeImmutable($expiryDate);
        $days = (int) $base->diff($expiry)->format('%r%a');
        if ($days < 0) return 'EXPIRED';
        if ($days <= 30) return 'EXPIRING_SOON';
        return 'VALID';
    }

    public static function listActive(PDO $db, string $assetId): array
    {
        $stmt = $db->prepare(
            'SELECT document_id, asset_id, document_type, document_title, document_number,
                    issued_date, expiry_date, file_url, notes, uploaded_by, created_at, updated_at
             FROM asset_documents
             WHERE asset_id = :asset_id AND is_active = 1
             ORDER BY document_type, created_at DESC, document_id DESC'
        );
        $stmt->execute([':asset_id' => $assetId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['type_label'] = self::TYPES[$row['document_type']] ?? strtoupper((string) $row['document_type']);
            $row['expiry_status'] = self::expiryStatus($row['expiry_date'] ?: null);
        }
        unset($row);
        return $rows;
    }

    public static function replaceActive(PDO $db, array $data): int
    {
        $assetId = trim((string) ($data['asset_id'] ?? ''));
        if ($assetId === '' || mb_strlen($assetId, 'UTF-8') > 100) {
            throw new InvalidArgumentException('ID aset dokumen wajib diisi.');
        }
        $assetCheck = $db->prepare('SELECT 1 FROM assets WHERE asset_id = :asset_id LIMIT 1');
        $assetCheck->execute([':asset_id' => $assetId]);
        if (!$assetCheck->fetchColumn()) {
            throw new InvalidArgumentException('Aset untuk dokumen tidak ditemukan.');
        }
        $type = self::normalizeType((string) ($data['document_type'] ?? ''));
        $title = trim((string) ($data['document_title'] ?? '')) ?: self::TYPES[$type];
        $fileUrl = trim((string) ($data['file_url'] ?? ''));
        if ($fileUrl === '' || mb_strlen($fileUrl, 'UTF-8') > 255) {
            throw new InvalidArgumentException('Lokasi berkas dokumen tidak valid.');
        }
        $issuedDate = self::nullableDate($data['issued_date'] ?? null, 'Tanggal terbit');
        $expiryDate = self::nullableDate($data['expiry_date'] ?? null, 'Tanggal kedaluwarsa');
        if ($issuedDate !== null && $expiryDate !== null && $expiryDate < $issuedDate) {
            throw new InvalidArgumentException('Tanggal kedaluwarsa tidak boleh sebelum tanggal terbit.');
        }

        $deactivate = $db->prepare(
            'UPDATE asset_documents SET is_active = 0, updated_at = CURRENT_TIMESTAMP
             WHERE asset_id = :asset_id AND document_type = :document_type AND is_active = 1'
        );
        $deactivate->execute([':asset_id' => $assetId, ':document_type' => $type]);

        $insert = $db->prepare(
            'INSERT INTO asset_documents
                (asset_id, document_type, document_title, document_number, issued_date,
                 expiry_date, file_url, notes, is_active, uploaded_by)
             VALUES
                (:asset_id, :document_type, :document_title, :document_number, :issued_date,
                 :expiry_date, :file_url, :notes, 1, :uploaded_by)'
        );
        $insert->execute([
            ':asset_id' => $assetId,
            ':document_type' => $type,
            ':document_title' => mb_substr($title, 0, 150),
            ':document_number' => self::nullableText($data['document_number'] ?? null, 100),
            ':issued_date' => $issuedDate,
            ':expiry_date' => $expiryDate,
            ':file_url' => $fileUrl,
            ':notes' => self::nullableText($data['notes'] ?? null, 500),
            ':uploaded_by' => isset($data['uploaded_by']) && (int) $data['uploaded_by'] > 0 ? (int) $data['uploaded_by'] : null,
        ]);
        return (int) $db->lastInsertId();
    }

    public static function findActive(PDO $db, int $documentId): ?array
    {
        $stmt = $db->prepare('SELECT * FROM asset_documents WHERE document_id = :id AND is_active = 1');
        $stmt->execute([':id' => $documentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function deactivate(PDO $db, int $documentId): ?array
    {
        $row = self::findActive($db, $documentId);
        if (!$row) return null;
        $stmt = $db->prepare('UPDATE asset_documents SET is_active = 0, updated_at = CURRENT_TIMESTAMP WHERE document_id = :id');
        $stmt->execute([':id' => $documentId]);
        return $row;
    }

    private static function nullableText(mixed $value, int $maxLength): ?string
    {
        $text = trim((string) ($value ?? ''));
        return $text === '' ? null : mb_substr($text, 0, $maxLength);
    }
}

