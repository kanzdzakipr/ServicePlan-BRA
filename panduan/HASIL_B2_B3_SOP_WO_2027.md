# B2 & B3 Revisi SOP WO 2027 — Tugas 5, 6 & Sisa Tugas 1 (Form PM Hino/CHK-CR, FRM-RG, FRM-LHM, Escalation Routing & Dual-Logo BAST)

**Status:** Selesai & tersinkron ke Laragon (`u646470441_ServicePlanBRA`) — **B0 20/20**, **B1 11/11**, **B2/B3 13/13**, **Security 39/39 PASS**  
**Acuan:** [INSTRUKSI_PROGRAMMER_REVISI_SOP_WO_2027.md](../INSTRUKSI_PROGRAMMER_REVISI_SOP_WO_2027.md)

## Ringkasan Implementasi

### Batch 2 (Tugas 5 — Form & Checklist Baru)
1. **Migrasi Database Aditif & Idempoten** — [migrate_b2_b3_sop_wo_2027_forms.sql](../scripts/migrate_b2_b3_sop_wo_2027_forms.sql)
   - Menambahkan 3 tabel baru: `sop_2027_pm_checklists`, `sop_2027_regreasing_logs`, dan `sop_2027_lhm_entries`.
   - Didaftarkan otomatis di [sync_to_laragon.ps1](../scripts/sync_to_laragon.ps1#L369-L384).
2. **Service & API Endpoint** — [SopWo2027FormsService.php](../core/SopWo2027FormsService.php), [sop_2027_forms.php](../api/sop_2027_forms.php), [security.php](../api/security.php#L685-L687)
   - **Checklist PM Hino 500 FM 280 JD (`SOP-ASSET-PM-FM280JD-025`):** matriks interval (`5K_HEAVY`, `PM_A`, `PM_B`, `PM_C`, `PM_D`), 6 part number standar HGP (`15607-2190L`, `23304-JAE51`, `23401-LBH30/JAF40`, `17801-JAB60/JAB70`, `32915-LVA10`, `15607-2060L`), **Checklist Common Rail (`CHK-CR`) 10 poin**, serta **tabel koreksi injektor 6 silinder (`mm³/st`)** dengan peringatan otomatis saat nilai `>= 4,0` atau melewati `±5,0 mm³/st`.
   - **Formulir Re-Greasing (`FRM-RG`):** 18 kelompok titik pelumasan (total **40 nipple**, grease `EP2 NLGI 2`), status `SUDAH_RG`/`BELUM_TUNDA`, kondisi `BAIK`/`GANTI`, `No. MR-GI`, K3, serta validasi wajib **minimal 2 foto (Sebelum & Sesudah)** (HTTP 422 bila kosong).
   - **Laporan Pekerjaan Harian Mekanik (`FRM-LHM/BRA/12/2026`):** rekap harian dengan jam kerja/man-hour, kategori `PM`/`CM`/`RG`/`BL`, DTC, status akhir `RFU`/`WP`/`BD`, backlog, dan helper pengingat **30 menit sebelum pulang shift** (`17:00 → 16:30`).

### Batch 3 (Tugas 6 & Sisa Tugas 1)
1. **Routing Notifikasi Eskalasi 2027** (`SopWo2027FormsService::resolveEscalationRecipients()`):
   - `WO_ISSUANCE` & `LHM_DAILY` → **Samsul Bahri (`samsul_bahri`, Adm WS & Planner)**.
   - `QC_VERIFY` **Dump Truck** → **Dany Agung (`dany_agung`, HE DT)**.
   - `QC_VERIFY` **A2B / Alat Berat** → **Dheny Meilisna PS (`dheny_meilisna`, HE A2B)**.
   - `PARTS_WP` / `MR_GI` → **Guswan Erizal (`guswan_erizal`, Logistik)**.
2. **Header Dual-Logo Revisi 01 pada BAST Mutasi** — [asset_movement_document.php](../api/asset_movement_document.php)
   - Menggunakan `DocumentPrintHeader2027::renderHeader()` & CSS standar 2027.

## Verifikasi Teknis
- `php -l` lulus untuk seluruh file PHP B2/B3.
- [tests/b2_b3_sop_wo_2027_gate.php](../tests/b2_b3_sop_wo_2027_gate.php): **13/13 PASS** (+ cleanup otomatis data QA).
- Regresi: [tests/b0_sop_wo_2027_gate.php](../tests/b0_sop_wo_2027_gate.php) **20/20 PASS**, [tests/b1_sop_wo_2027_wo_k3_gate.php](../tests/b1_sop_wo_2027_wo_k3_gate.php) **11/11 PASS**, [tests/security_static.php](../tests/security_static.php) **39/39 PASS**.

## Catatan Akhir
- Seluruh tugas teknis **B0–B3 (Tugas 1–6)** pada `INSTRUKSI_PROGRAMMER_REVISI_SOP_WO_2027.md` sudah selesai dan terverifikasi.
- Satu-satunya aset yang menunggu dari klien adalah file gambar **`assets/logo-equipment-departement.png`** (diletakkan langsung ke folder `assets/` tanpa perlu mengubah kode).
