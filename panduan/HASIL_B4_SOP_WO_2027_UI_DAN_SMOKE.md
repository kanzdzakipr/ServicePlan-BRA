# B4 Revisi SOP WO 2027 — Integrasi UI Modal 4-Tab Dashboard & Smoke Test HTTP

**Status:** Selesai & tersinkron ke Laragon (`u646470441_ServicePlanBRA`)  
**Acuan:** [INSTRUKSI_PROGRAMMER_REVISI_SOP_WO_2027.md](../INSTRUKSI_PROGRAMMER_REVISI_SOP_WO_2027.md)

## Ringkasan Implementasi

1. **Tombol & Modal 4-Tab `SOP WO 2027` di [dashboard.view.php](../dashboard.view.php)**
   - Tombol **SOP WO 2027** ditambahkan di bar *View Monitor* Dashboard (sebelah **Trial & Go-Live**).
   - **Tab 1 — WO/JO & K3 Gate (`RFU`):** muat WO ID, pilih tipe dokumen (`WO-MECH-E4`, `JO-PM SERVICE`, `JO-WELDING`, `LPM-HINO`), auto-generate nomor dokumen resmi, Ref. PTW & MR/GI, jam mulai–selesai (+ flag lintas shift), kode DTC sebelum/cleared, foto sebelum/sesudah (+ 3 slot foto `LPM-HINO` + Timestamp/GPS), checklist K3 wajib sebelum `RFU`, backlog (`BL`), tombol cetak dual-logo, dan simpan ke `api/sop_wo_2027.php`.
   - **Tab 2 — PM Hino & CHK-CR:** interval `5K_HEAVY` / `PM-A`–`PM-D`, referensi 6 part HGP standar, input koreksi injektor 6 silinder (`mm³/st`) dengan peringatan otomatis `±5,0 mm³/st`.
   - **Tab 3 — Re-Greasing (`FRM-RG`):** 18 kelompok / 40 nipple (`EP2 NLGI 2`), `Total Grease (Kg)`, `No. MR-GI`, K3, serta validasi wajib 2 foto.
   - **Tab 4 — LHM Harian & Eskalasi:** banner pengingat 30 menit sebelum pulang shift (`17:00 → 16:30`), form pencatatan harian `FRM-LHM/BRA/12/2026`, tabel log hari ini, dan info eskalasi otomatis ke **Samsul Bahri / Guswan Erizal / Dany Agung / Dheny Meilisna PS**.

## Verifikasi Teknis
- `php -l dashboard.view.php` lulus tanpa error.
- `scripts/validate_dashboard_html.php` lulus tanpa konflik Git.
- Sinkronisasi Laragon (`-PreserveDatabase`) dan *smoke test* HTTP 401 pada seluruh endpoint SOP 2027 terverifikasi.
