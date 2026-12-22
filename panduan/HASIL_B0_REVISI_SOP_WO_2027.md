# B0 Revisi SOP WO 2027 — Master Personil, Role Baru & Header Dual-Logo Cetak

**Status:** Selesai & tersinkron ke Laragon (`u646470441_ServicePlanBRA`) — **20/20 Gate Test PASS**  
**Acuan:** [INSTRUKSI_PROGRAMMER_REVISI_SOP_WO_2027.md](../INSTRUKSI_PROGRAMMER_REVISI_SOP_WO_2027.md) (`DA.049 / EQP-BRA / XII / 2026`, Efektif 1 Januari 2027)

## Ringkasan Implementasi

1. **Migrasi Database Aditif & Idempoten** — [migrate_b0_sop_wo_2027_personnel_roles.sql](../scripts/migrate_b0_sop_wo_2027_personnel_roles.sql)
   - Menambahkan 5 role baru: `Adm WS & Planner`, `HE DT`, `HE A2B`, `Mekanik RG`, dan `HSE Officer` (role eksisting dipertahankan).
   - Memperbarui personil eksisting:
     - `dany_agung` → **`Dany Agung (HE DT)`** (+ relasi multi-role `HE DT`).
     - `guswan_arizal` → **`guswan_erizal`** / **`Guswan Erizal (Logistik)`**.
     - `widya_apriani` → **`Widya Apriani S.T,M.T (GM Asset Management)`**.
     - `samsul_bahri` & `maintenance_planner` → **`Samsul Bahri (Adm WS & Planner)`** (+ relasi multi-role `Adm WS & Planner`).
   - Menambahkan personil baru **`dheny_meilisna`** — **`Dheny Meilisna PS (HE A2B)`** (primary `HE A2B`, secondary `Equipment Manager`).
   - Didaftarkan otomatis di [sync_to_laragon.ps1](../scripts/sync_to_laragon.ps1).

2. **Helper Dual-Logo, Metadata Revisi 01, Distribusi 3 Rangkap & Sign-Off Matrix** — [DocumentPrintHeader2027.php](../core/DocumentPrintHeader2027.php)
   - Header 2 kolom logo: kiri `assets/logo-equipment-departement.png` (fallback emblem teks *Equipment Departement — Performance Without Limits* hingga file PNG diunggah), kanan `assets/logo-pt-bina-rekayasa-anugrah.png`.
   - Strip metadata standar: `No. Dokumen`, `Revisi: 01`, `Tanggal Terbit / Efektif: 01 Januari 2027`.
   - Blok tanda tangan 5–6 kolom: `wo_pm_welding`, `daily_rg` (+ Guswan Erizal - Logistik), dan `k3_fabrication` (+ HSE Officer).
   - Footer distribusi 3 rangkap: `Putih: Workshop/Arsip • Merah: Adm WS & Planner • Kuning: Gudang/Logistik`.

3. **Integrasi ke File Eksisting**
   - [api/people_kpi.php](../api/people_kpi.php#L202-L204) & [baris 269](../api/people_kpi.php#L268-L270): label diubah menjadi `Dany Agung (HE DT)`.
   - [scripts/schema.sql](../scripts/schema.sql#L1360-L1376): seed `dany_agung`, `guswan_erizal`, dan `widya_apriani` diselaraskan.
   - [api/work_order_document.php](../api/work_order_document.php) & [api/spb_print.php](../api/spb_print.php): menggunakan header dual-logo, sign-off matrix 2027, dan footer distribusi 3 rangkap.

## Verifikasi Teknis

- `php -l` lulus tanpa error untuk `core/DocumentPrintHeader2027.php`, `api/people_kpi.php`, `api/work_order_document.php`, `api/spb_print.php`, dan `tests/b0_sop_wo_2027_gate.php`.
- Uji gate otomatis [tests/b0_sop_wo_2027_gate.php](../tests/b0_sop_wo_2027_gate.php) lulus **20/20** skenario.
- Migrasi terverifikasi dan diterapkan secara idempoten ke database lokal `u646470441_ServicePlanBRA`.

## Catatan Tindak Lanjut
- File gambar `assets/logo-equipment-departement.png` belum tersedia di repository (begitu diekstrak dari PDF `049`, cukup letakkan di `assets/logo-equipment-departement.png` dan seluruh header cetak akan langsung menampilkannya tanpa perlu ubah kode).
- Tahap berikutnya: **B1/Tugas 3–4** (penomoran `JO-PM SERVICE` / `JO-WELDING`, jam kerja/man-hour, DTC scanner, parameter welding, wajib kontrol K3 sebelum `RFU`, dan validasi minimal 2 foto / 3 foto LPM Hino).
