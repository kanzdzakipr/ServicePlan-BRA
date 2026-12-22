# B1 Revisi SOP WO 2027 — Tugas 3 & 4 (Penomoran WO/JO, Man-Hour, DTC/Welding, K3 Gate `RFU` & Foto)

**Status:** Selesai & tersinkron ke Laragon (`u646470441_ServicePlanBRA`) — **11/11 Gate Test PASS**, **39/39 Security Static PASS**  
**Acuan:** [INSTRUKSI_PROGRAMMER_REVISI_SOP_WO_2027.md](../INSTRUKSI_PROGRAMMER_REVISI_SOP_WO_2027.md)

## Ringkasan Implementasi

1. **Migrasi Database Aditif & Idempoten** — [migrate_b1_sop_wo_2027_wo_fields.sql](../scripts/migrate_b1_sop_wo_2027_wo_fields.sql)
   - Menambahkan 15 kolom SOP 2027 pada tabel `work_orders`:
     - `wo_doc_type`, `doc_number_formatted`, `ptw_reference_no`, `mr_gi_number`
     - `work_start_time`, `work_end_time`, `total_man_hours`, `continue_next_shift`
     - `dtc_code_before`, `dtc_cleared_after`, `welding_params_json`
     - `k3_checklist_json`, `unit_final_status` (`RFU` / `WP` / `BD`), `backlog_findings`, `lpm_photos_json`
   - Didaftarkan otomatis di [sync_to_laragon.ps1](../scripts/sync_to_laragon.ps1#L361-L376).

2. **Service & API Endpoint SOP WO 2027** — [SopWo2027Service.php](../core/SopWo2027Service.php), [sop_wo_2027.php](../api/sop_wo_2027.php), [security.php](../api/security.php#L684-L686)
   - Penomoran resmi otomatis: `<seq>/JO-PM SERVICE/BRA/<MM>/<YYYY>`, `<seq>/JO-WELDING/BRA/<MM>/<YYYY>`, `<seq>/WO-MECH-E4/BRA/<MM>/<YYYY>`.
   - Kalkulasi presisi `total_man_hours` termasuk lintas shift malam (`22:00` → `02:00` = `4.0` MH).
   - Validasi ketat **blokir tutup WO ke `RFU` (HTTP 422)** bila:
     - Checklist K3 wajib belum dicentang (`Wheel Chock & LOTO`, `Kebersihan B3`, `Uji fungsi/no DTC`, `Body Prop` bila diperlukan).
     - Khusus `JO-WELDING`: `Kabel aki (+/-) & konektor ECU/ECM dilepas` dan `APAR siaga & area bebas oli`.
     - Minimal **2 foto** (`before_photo_url` & `after_photo_url`) belum terisi.
     - Khusus `LPM-HINO`: 3 slot foto spesifik (`front_plate`, `dashboard_km_hm`, `old_new_parts`) & konfirmasi `has_timestamp_gps` belum lengkap.
   - Terproteksi izin `work_orders.read` / `work_orders.write`, CSRF, dan `api_require_work_order_access`.

3. **Integrasi ke Dokumen Cetak WO** — [work_order_document.php](../api/work_order_document.php)
   - Menampilkan `No. Dokumen Resmi`, `Tipe WO/JO`, `Ref. PTW`, `No. MR/GI`, `Jam Kerja & Man-Hour`, `DTC Euro 4`, `Parameter Welding`, `Kontrol K3`, `Status Akhir RFU/WP/BD`, dan `Temuan Backlog (BL)`.
   - Sign-off matrix otomatis menyesuaikan tipe dokumen (`k3_fabrication` untuk `JO-WELDING`, `daily_rg` untuk `FRM-RG`, `wo_pm_welding` untuk lainnya).

## Verifikasi Teknis
- `php -l` lulus untuk seluruh file PHP yang dibuat/diubah.
- Gate test [b1_sop_wo_2027_wo_k3_gate.php](../tests/b1_sop_wo_2027_wo_k3_gate.php): **11/11 PASS** (+ pembersihan data QA).
- Security static [security_static.php](../tests/security_static.php): **39/39 PASS**.

## Sisa dari `INSTRUKSI_PROGRAMMER_REVISI_SOP_WO_2027.md`
- **Tugas 1 (sisa):** File PNG `assets/logo-equipment-departement.png` & header dual-logo pada dokumen cetak selain WO/SPB.
- **Tugas 5:** Form/checklist baru **PM Hino 500 FM 280 JD (`CHK-CR` injektor 6 silinder)**, **Re-Greasing (`FRM-RG` 40 nipple)**, dan **Activity Log (`FRM-LHM`)** + pengingat harian 30 menit sebelum pulang shift.
- **Tugas 6:** Routing notifikasi eskalasi ke Samsul Bahri / Dany Agung (HE DT) / Dheny Meilisna PS (HE A2B) / Guswan Erizal (Logistik) & UAT cetak PDF.
