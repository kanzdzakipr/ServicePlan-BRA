# Batch Detail Pekerjaan & Checklist Progres (Sudah / Belum Selesai)

**Tanggal Pembaruan:** Jumat, 25 Desember 2026 *(B10A tuntas penuh: Cashout 22.312 baris ter-staging + B6 scheduler aktif pada data live)*
**Proyek:** ServicePlan-BRA / FleetMonitor  
**Dokumen Induk & Lintas Rencana:**
- [NOTULENSI_TERINTEGRASI_DAN_DETAIL_PEKERJAAN_2026-12-05.md](NOTULENSI_TERINTEGRASI_DAN_DETAIL_PEKERJAAN_2026-12-05.md)
- [IMPLEMENTATION_PLAN_NOTULENSI_2026-12-04.md](IMPLEMENTATION_PLAN_NOTULENSI_2026-12-04.md)
- [implementation plan 7-12-2026.md](implementation%20plan%207-12-2026.md) *(Batch 1–2 Selesai 17 Des 2026)*
- [IMPLEMENTATION_PLAN_LAPORAN_EQUIPMENT_NOVEMBER_2026.md](IMPLEMENTATION_PLAN_LAPORAN_EQUIPMENT_NOVEMBER_2026.md) *(B0, B7 & B8 Selesai 17 Des 2026)*
- [panduan/PEMETAAN_GAP_SOP_BRA_CEM_039.md](panduan/PEMETAAN_GAP_SOP_BRA_CEM_039.md) *(Matriks SOP & 8 Gap)*
- [panduan/HASIL_BATCH_0_NOTULENSI_2026-12-04.md](panduan/HASIL_BATCH_0_NOTULENSI_2026-12-04.md)
- [material/ASESMEN_STATUS_20_PEKERJAAN_2026-12-07.md](material/ASESMEN_STATUS_20_PEKERJAAN_2026-12-07.md)
- [Detail Pekerjaan & Gantt Chart (Google Sheets)](https://docs.google.com/spreadsheets/d/1EN9_-Q41bwkYlWmUwKUhMLNXMAe6PwnAkJJgQyBSb64/edit?usp=sharing)

**Legenda Status:**
- `[x]` = **Implementasi/bukti yang disebut pada butir tersebut sudah terverifikasi** pada kode aktif, automated test, atau database lokal per 17 Desember 2026. Tanda ini tidak otomatis berarti seluruh batch selesai.
- `[ ]` = **Belum selesai** atau belum mempunyai bukti transaksi nyata, rekonsiliasi data, validasi klien/PIC, UAT, atau sign-off.
- Status Batch/Paket: `✅ SELESAI` · `🟡 SEBAGIAN` · `⬜ BELUM` · `⏸️ MENUNGGU VALIDASI/UAT`

---

## 1. Hasil Audit 20 Paket Pekerjaan per 17 Desember 2026

Audit ulang dilakukan terhadap kode aktif (`S01–S50`), automated test yang relevan, dan database lokal `u646470441_ServicePlanBRA` per **17 Desember 2026** (`437` total aset / `370` aktif, `1.247` WO, `113` PM plans, `1.681` parts, `5` batch staging `source_import_batches`). Seluruh 20 paket sudah memiliki implementasi teknis; dua paket selesai pada lingkup utama, sedangkan 18 paket masih membutuhkan feed GPS/data operasional lapangan, UAT pengguna, atau sign-off.

| No. | Paket Pekerjaan | Batch | Status Audit | Bukti / Gap Utama (17 Des 2026) |
|---:|---|---|---|---|
| 1 | Finalisasi Master Data Aset | B0 | `✅ SELESAI`* | 437 total aset (`370` aktif), 0 aset aktif tanpa nomor lambung, rekonsiliasi Dump Truck 19/19 PASS, B0 manifest 197/197 hlm. (31/31 PASS) & audit workbook 7 Des (15/15 PASS). Tindak lanjut kualitas data: 58 aset aktif tanpa proyek, 188 tanpa operator, 370 tanpa GPS device. |
| 2 | QR dan Detail Identitas Aset | B1 | `🟡 SEBAGIAN` | QR tunggal/massal berbasis `asset_id` stabil dan tiga tombol lapangan tersedia serta lulus gate B1; cetak/pemasangan fisik dan UAT scan HP belum dilakukan. |
| 3 | Dokumen dan Riwayat Unit | B1/B7 | `🟡 SEBAGIAN` | Register S46, kategori lengkap, nomor dokumen, tanggal terbit/kedaluwarsa, upload PDF, dan histori servis tersedia; `asset_documents = 0` (pengisian dokumen nyata & galeri foto belum lengkap). |
| 4 | Dashboard Pimpinan | B3 | `🟡 SEBAGIAN` | Role `Direksi` (11th RBAC role, S48), Breakdown Loss modal, KPI Metrics Card + List View, serta 2 kartu KPI Manager (Dump Truck & Non-Dump Truck) aktif; menunggu feed GPS live & sign-off pimpinan. |
| 5 | Filter Project Terpusat | B1 | `✅ SELESAI`* | Filter proyek tersedia pada dashboard, peta/aset, WO, biaya, laporan, dan ekspor sesuai scope lokasi. |
| 6 | Peta dan Monitoring Lokasi Unit | B2 | `🟡 SEBAGIAN` | Peta, marker, update lokasi, dan daftar tanpa GPS tersedia; feed GPS live masih kosong. |
| 7 | Integrasi GPS dan Cartrack | B2 | `🟡 SEBAGIAN` | API/skema sinkronisasi tersedia; `gps_device_mappings = 0` dan `telematics_gps_logs = 0`. |
| 8 | Monitoring Status Harian Unit | B3 | `🟡 SEBAGIAN` | UI/API/tabel dan missing report tersedia; `daily_unit_statuses = 75` (dari snapshot B24), menunggu rutinitas pagi harian lapangan. |
| 9 | Warning Unit Tidak Bergerak dan Overwork | B3 | `🟡 SEBAGIAN` | Engine dan audit warning tersedia; `fleet_warnings = 8` (dari snapshot), menunggu feed GPS live untuk warning no-movement/overwork nyata. |
| 10 | Penyempurnaan WO/JO Mekanik | B4 | `🟡 SEBAGIAN` | 1.247 WO, dropdown standar penyebab/tindakan, 3 foto (before/during/after), lead mechanic, dan verifikasi atasan (`S47`, `b4_wo_workflow_gate` 14/14 PASS) aktif; `wo_target_revisions = 0` & UAT operasional belum selesai. |
| 11 | WO Mekanik Mobile dan Offline | B4 | `🟡 SEBAGIAN` | Tugas Saya, API, dan queue offline tersedia; `wo_offline_mutations = 0` dan UAT HP offline–online belum dilakukan. |
| 12 | Integrasi Gudang dan Pengadaan | B5 | `🟡 SEBAGIAN` | Gate B5 & simulasi SOP Major PM (`b8_sop_bra_cem_039_mapping_test` 22/22 PASS) lulus alur stok/SPB/PO; data operasional nyata `wo_stock_allocations = 0` dan `purchase_orders = 0`. |
| 13 | Monitoring Pengadaan | B5 | `🟡 SEBAGIAN` | API, tracking, follow-up, dan aging tersedia; transaksi tracking/follow-up/PO nyata masih kosong. |
| 14 | Notifikasi dan Reminder Otomatis | B6 | `🟡 SEBAGIAN` | API, scheduler, dan schema aktif dengan `notification_rules = 12` & `notification_events = 41`; UAT penerima/kanal nyata per kategori masih menunggu persetujuan manajemen. |
| 15 | Monitoring Biaya dan Pendapatan | B7 | `🟡 SEBAGIAN` | Panel dinamis DB (`dynamic_panels` 15/15 PASS), `asset_cost_transactions = 65`, `asset_revenue_transactions = 220`, serta **Staging Dual-Basis Nov 2026 (`S50`, 29/29 PASS: 2 basis, 20 proyek, 45 pos biaya/deviasi, 1 validasi `PENDING_CONFIRMATION`)** aktif; menunggu impor penuh buku besar 28.320 transaksi & konfirmasi Finance. |
| 16 | Monitoring BBM dan Kebocoran | B7 | `🟡 SEBAGIAN` | 262 fuel log dan 7 baseline kelas tersedia; investigasi kebocoran nyata masih kosong. |
| 17 | Finalisasi Laporan dan Ekspor | B8 | `🟡 SEBAGIAN` | XLSX Dump Truck, CSV standar (`ExportService`), ekspor Dual-Basis Nov 2026, dan rekap pimpinan lulus gate; acceptance format Widya & pemetaan SOP `BRA-CEM-039` (8 gap menunggu konfirmasi) sudah siap ditinjau. |
| 18 | Penyempurnaan Hak Akses dan Tampilan | B8 | `🟡 SEBAGIAN` | 11 role RBAC (termasuk `Direksi`, `f0_user_authorization` 41/41 PASS), optimasi Hostinger (`be3de77`), dan perbaikan responsif desktop/iPad/HP diterapkan; UAT role & perangkat fisik belum ditutup. |
| 19 | Trial Pengguna dan Perbaikan | B9 | `🟡 SEBAGIAN` | Infrastruktur trial/readiness gate tersedia; `trial_run_logs = 0`. |
| 20 | Persiapan dan Pelaksanaan Go-Live | B9 | `🟡 SEBAGIAN` | Delapan slot `release_signoffs` tersedia (`0/8 APPROVED`); SOP `BRA-CEM-039` sudah dipetakan (`panduan/PEMETAAN_GAP_SOP_BRA_CEM_039.md`), menunggu konfirmasi gap, pelatihan, dan smoke test final. |

\* `SELESAI` berarti implementasi utama telah diverifikasi; pemeliharaan dan koreksi kualitas data tetap wajib. Paket yang belum selesai adalah No. **2–4 dan 6–20**.

---

## 2. Ringkasan Eksekutif Status 11 Batch (B0–B10)

| Batch | Fokus Utama | Paket `DETAIL` | Bobot | Jadwal Gantt | Status Aktual (17 Des 2026) | Catatan Ringkas |
|---|---|---|---:|---|---|---|
| **B0** | Baseline, Rekonsiliasi DB & Master Data Aset | `#1` | 6% | Dev 19–23 Des | `🟡 SEBAGIAN` | Paket #1 selesai, optimasi Hostinger (`be3de77`), manifest Nov 2026 (`S49`, 31/31 PASS) & audit Workbook 7 Des (15/15 PASS) selesai; menunggu validasi kualitas data PIC & cutover. |
| **B1** | QR/Barcode, 3 Tombol Lapangan, Dokumen & Filter Proyek | `#2, #3 (awal), #5` | 8% | Dev 19–23 Des · Int 28–29 Des | `🟡 SEBAGIAN` *(Teknis Lulus)* | Gate B1 lulus QR massal, tiga tombol, register dokumen S46, metadata expiry, dan kontrak filter; rollout fisik, `asset_documents` nyata, dan UAT HP masih terbuka. |
| **B2** | Integrasi GPS/Cartrack API & Peta Monitoring Unit | `#7 → #6` | 13% | Dev 19–25 Des · Int 25–28 Des | `🟡 SEBAGIAN` | Engine GPS/peta tersedia; mapping dan log GPS live masih 0. |
| **B3** | Status Harian, Warning Idle/Overwork & Dashboard PA < 90% | `#8 → #9, #4` | 13% | Dev 20–25 Des · Int 26–28 Des | `🟡 SEBAGIAN` | Role `Direksi` (`S48`), Breakdown Loss modal, KPI Manager DT/Non-DT aktif; `daily_unit_statuses = 75`, `fleet_warnings = 8`; menunggu rutinitas pagi & GPS live. |
| **B4** | WO/JO Mekanik, PM Forecast & Mobile Offline | `#10 → #11` | 17% | Dev 19–26 Des · Int 26–29 Des | `🟡 SEBAGIAN` | Dropdown standar, 3 foto (`S47`), lead mechanic, verifikasi atasan (`b4_wo_workflow_gate` 14/14 PASS) selesai; transaksi revisi/offline & UAT HP masih 0. |
| **B5** | Gudang–SPB–PO & Monitoring Pengadaan | `#12 → #13` | 11% | Dev 20–27 Des · Int 26–29 Des | `🟡 SEBAGIAN` | Gate QA B5 & simulasi SOP Major PM (`22/22 PASS`) lulus; alokasi stok & PO operasional nyata masih 0. |
| **B6** | Notifikasi 7 Kategori & Reminder Otomatis | `#14` | 4% | Dev 23–26 Des · Int 27–28 Des | `🟡 SEBAGIAN` | `notification_rules = 12`, `notification_events = 41`; UAT penerima/kanal & reminder expiry dokumen masih menunggu konfirmasi manajemen. |
| **B7** | Biaya–Pendapatan, BBM/Kebocoran & Histori Unit | `#15, #16, #3 (akhir)` | 12% | Dev 21–26 Des · Int 27–29 Des | `🟡 SEBAGIAN` | Panel dinamis DB (`15/15 PASS`), `asset_revenue_transactions = 220`, & **Staging Dual-Basis Nov 2026 (`S50`, 29/29 PASS)** selesai; menunggu buku besar 28.320 transaksi & konfirmasi Finance. |
| **B8** | Laporan/Ekspor, SOP & RBAC/Responsif | `#17, #18` | 6% | Dev 19–27 Des · Int 28–29 Des | `🟡 SEBAGIAN` | Ekspor standar, 11 role RBAC, responsif mobile/iPad/laptop, & pemetaan SOP `BRA-CEM-039` (8 gap) selesai; menunggu acceptance Widya & UAT perangkat fisik. |
| **B9** | Trial, Perbaikan, Go-Live & Evaluasi | `#19 → #20` | 10% | Trial 19–31 Des · Go-Live 1 Jan | `🟡 SEBAGIAN` | Readiness gate tersedia; trial nyata 0 dan sign-off approved `0/8`. |
| **B10** | Penutupan Audit, Stabilitas Test & Bukti Operasional | lintas paket | 0% *(quality gate)* | Sebelum B9 dinyatakan siap | `🟡 SEBAGIAN` *(B10.B Lulus)* | Stabilitas test B10.B selesai (17+ suite + B0/B1-B2/B7/B8 PASS); menunggu bukti operasional nyata & 8/8 sign-off. |
| | **TOTAL SCOPE ASLI** | **20 Paket** | **100%** | **19 Des 2026 – 5 Jan 2027** | **2 selesai · 18 proses** | **B10 tidak menambah bobot; menjadi quality gate penutupan seluruh batch.** |

---

## 3. Peta Dependency Antar-Batch

Dependency bersifat *gate*: batch di kolom “Bergantung pada” harus menyediakan kontrak data/fitur yang disebut sebelum alur integrasi dan UAT batch berikutnya dapat ditutup. Pekerjaan teknis yang tidak memakai dependency tersebut masih boleh berjalan paralel.

| Batch | Bergantung pada | Kontrak / Hasil yang Dibutuhkan | Membuka Jalan untuk |
|---|---|---|---|
| **B0** | — | ID aset kanonis, master proyek/lokasi, database baseline | B1, B2, B4 |
| **B1** | B0 | Deep-link QR berbasis `asset_id`, detail unit, register dokumen/expiry, filter proyek | B2, B3, B6, B7, B8 |
| **B2** | B0, B1 | Mapping GPS–aset, posisi/histori, status sinyal per proyek | B3, B7, B8 |
| **B3** | B0, B1, B2 | Status harian, warning, PA/KPI dan rekap per proyek | B6, B8, B9 |
| **B4** | B0, B1 | Kontrak WO/JO, target/revisi, mekanik, foto, offline mutation | B5, B6, B7, B9 |
| **B5** | B4 | Alokasi stok, SPB–PO–penerimaan, tracking dan SLA pengadaan | B6, B7, B8, B9 |
| **B6** | B1, B3, B4, B5 | Rule/event notifikasi dari expiry dokumen, warning, WO, PM, dan pengadaan | B9 |
| **B7** | B0, B1, B2, B4, B5 | Biaya, pendapatan, fuel, investigasi, dan histori terpadu unit | B8, B9 |
| **B8** | B1–B7 | Laporan/ekspor konsisten, RBAC final, tampilan responsif | B9 |
| **B10** | B0–B8 | Regression bersih, bukti transaksi nyata, UAT, defect closure | B9 / keputusan GO-HOLD |
| **B9** | B0–B8 dan B10 | Seluruh quality gate lulus, trial nyata, 8/8 sign-off | Go-Live dan evaluasi |

Urutan jalur kritis: `B0 → B1 → B2/B4 → B3/B5 → B6/B7 → B8 → B10 → B9 → Go-Live`.

---

## 4. Rincian Batch & Checklist Pekerjaan (Sudah vs. Belum Selesai)

---

### BATCH B0 — Baseline, Rekonsiliasi Database & Finalisasi Master Data Aset
> **Paket:** `DETAIL #1` (`GANCHART #3`) · **Bobot:** 6% · **Estimasi:** 4–6 hari · **Target:** 5–9 Des (pra-trial) / Dev 19–23 Des  
> **Dependensi:** — *(Fondasi seluruh sistem)* · **PIC:** Tim IT/DB, PIC Equipment, Admin Aset

#### A. Pekerjaan yang Sudah Selesai
- [x] Penggabungan & dump SQL bersih Hostinger + migrasi lokal (`scripts/u646470441_ServicePlanBRA.sql`, 0 `DEFINER`, kompatibel Laragon & Hostinger).
- [x] Pembuatan skrip rekonsiliasi B0 (`scripts/reconcile_laragon_b0.php`) dengan manifest SHA-256 dan marker idempoten `LOCAL_B0_RECONCILIATION_20261205`.
- [x] Uji backup & restore pada `serviceplan_bra_b0_restore_20261205` (checksum 7 tabel inti cocok 100%).
- [x] Rekonsiliasi staging `serviceplan_bra_20261204`: 437 aset, 1.681 master parts, 1.249 WO, 144 laporan, 16 akun lokal (termasuk resolusi ID `martin_planner`), 0 relasi anak yatim.
- [x] Audit database aktif 9 Desember 2026: **444 aset**, **1.681 part**, **1.483 WO**, dan **0 aset aktif tanpa nomor lambung**.
- [x] Rekonsiliasi Update Dump Truck terverifikasi melalui `tests/dumptruck_update_20261109_integration.php` dengan hasil **19 PASS, 0 FAIL**.
- [x] Optimasi performa backend & frontend untuk hosting Hostinger (`be3de77`: Brotli `.htaccess`, `ob_gzhandler`, session unlock `dashboard.php`, 24h DDL stamp cache, single-pass JOIN + bundled `api/init.php`, defer/preload `<head>`, pin `ApexCharts@3.53.0`, RBAC-aware Phase 2 hydration).
- [x] Fondasi staging Laporan Nov 2026 (`S49`, manifest 197/197 hlm., `b0_nov2026_staging_foundation_test` 31/31 PASS) dan audit Workbook 7 Des 2026 (`column_dictionary.json` 26/26 sheet, 95/95 unit, 29.169 formula errors, `b1_b2_workbook_20261207_gate` 15/15 PASS).

#### B. Pekerjaan yang Belum Selesai
- [ ] Validasi 22 kelompok nomor polisi/plat berulang pada aset aktif oleh **Tim PIC Equipment**.
- [ ] Konfirmasi assignment proyek untuk **59 aset aktif** tanpa `project_name` oleh **PIC Proyek** (angka audit database 9 Desember 2026).
- [ ] Validasi PIC/operator untuk **276 aset aktif** yang belum memiliki `current_operator_name` pada master data (angka audit database 9 Desember 2026).
- [ ] Konfirmasi klasifikasi arsip (67 penanda arsip) dan status unit terjual/duplikat oleh **PIC Equipment**.
- [ ] Penetapan & pembekuan (*freeze*) daftar ID aset pilot (dari 181 kandidat awal lengkap).
- [ ] HTTP smoke test pada staging + pengalihan (*cutover*) database aktif Laragon & Hostinger setelah validasi.
- [x] Tabel manifest dan lineage impor terpusat tersedia sebagai `source_import_batches`, `source_import_rows`, dan `source_import_issues` untuk audit impor lanjutan.

---

### BATCH B1 — QR/Barcode, Akses 3 Tombol Lapangan, Dokumen Aset & Filter Proyek Terpusat
> **Paket:** `DETAIL #2` (3%), `#3 awal` (1,5%), `#5` (2%) · **Gantt:** `#9, #10, #4` · **Target:** 8–13 Des / Dev 19–23 Des  
> **Dependensi:** `B0 (#1)` · **PIC:** Tim IT, PIC Equipment, Admin Aset

#### A. Pekerjaan yang Sudah Selesai
- [x] Upload & penyimpanan foto aset, PDF manual, STNK, KIR, dan SILO melalui `api/asset_files.php` dengan validasi MIME & RBAC.
- [x] Halaman/modal properti unit (`scripts/unit-properties.js`, `api/unit_properties.php`) dan lokasi/site (`scripts/site-properties.js`).
- [x] Filter lokasi/proyek dasar pada Dashboard dan scope lokasi RBAC di server (`api_location_scope_clause`).
- [x] Generator QR dan tombol **Label QR** tersedia melalui library `scripts/vendor/qrcode-1.0.0.min.js` dan halaman properti unit.
- [x] Kontrak filter proyek telah diterapkan pada dashboard serta query peta/aset, WO, biaya, laporan, dan ekspor sesuai scope lokasi akun.
- [x] Struktur dokumen BPKB/STNK/KIR/SILO/manual/foto dan URL dokumen telah tersedia pada API/skema aset.
- [x] Cetak QR tunggal dan massal memakai deep-link `dashboard.php#unit-properties?id=<asset_id>` yang tetap stabil saat nomor lambung berubah; daftar massal mengikuti filter proyek aktif.
- [x] Tiga tombol lapangan tersedia dan responsif: **Lihat Identitas**, **Detail & Kondisi**, serta **Ubah / Lapor Status** sesuai izin akun.
- [x] Register dokumen S46 (`asset_documents`) tersedia dengan kategori manual, STNK, KIR, SILO, BPKB, faktur, asuransi, sertifikat/perizinan, izin operasional, dan uji kelayakan.
- [x] Upload PDF dokumen mendukung nama/nomor dokumen, tanggal terbit, `expiry_date`, catatan, histori penggantian aktif/nonaktif, serta status `VALID` / `EXPIRING_SOON` / `EXPIRED`.
- [x] `tests/b1_qr_documents_filter_gate.php` lulus seluruh pemeriksaan QR, tiga tombol, register/expiry dokumen, transaksi metadata dengan rollback, dan kontrak filter proyek.

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #2 — Rollout Label QR:** Verifikasi tautan menggunakan ID aset stabil, cetak label secara massal, pasang pada unit pilot, dan uji scan menggunakan HP lapangan.
- [ ] **Paket #2 — UAT Halaman Detail Mobile & 3 Tombol Lapangan:** Verifikasi tampilan ringan dan tiga aksi berikut pada HP pengguna:
  1. Tombol **Lihat Identitas Aset** (kode, nama, tipe, plat, proyek),
  2. Tombol **Lihat Detail / Kondisi Aset** (status, PA, jadwal PM berikutnya, riwayat singkat),
  3. Tombol **Ubah / Laporkan Status Aset** (lapor aktif/tidak aktif/rusak cepat).
- [ ] **Paket #3 (Awal) — Kelengkapan Dokumen Operasional:** Unggah dan verifikasi BPKB, faktur pembelian, polis asuransi, sertifikat/perizinan, uji kelayakan, manual, dan foto pada unit pilot; `asset_gallery_photos` masih 0 saat audit.
- [ ] **Paket #5 — Acceptance Filter Project Lintas Modul:** Setelah B2–B8 terhubung, buktikan filter dan periode yang sama menghasilkan scope/angka identik pada seluruh layar dan ekspor. Kontrak teknis B1 sudah lulus; acceptance akhir mengikuti B8/B10.

---

### BATCH B2 — Integrasi GPS/Cartrack API & Peta Monitoring Lokasi Unit
> **Paket:** `DETAIL #7` (9%) → `#6` (4%) · **Gantt:** `#1, #11` · **Bobot:** 13% · **Target:** 8–17 Des / Dev 19–25 Des, Int 25–28 Des  
> **Dependensi:** `B0 (#1)` dan `B1 (#2, #5)` untuk ID aset stabil serta scope proyek · **PIC:** Tim IT, PIC Equipment, Tim Proyek

#### A. Pekerjaan yang Sudah Selesai
- [x] Peta interaktif Leaflet pada Dashboard dengan marker klaster, filter status/lokasi/pencarian, dan *callout* aksi cepat unit.
- [x] Penyimpanan koordinat terakhir (`last_latitude`, `last_longitude`, `gps_updated_at`) pada tabel `assets` dan pembaruan lokasi manual via `api/assets.php`.
- [x] Integrasi data telematika KOMTRAX bulanan (`telematics_logs`) untuk perhitungan jam kerja & efisiensi BBM.
- [x] Endpoint dan skema integrasi GPS/Cartrack tersedia melalui `api/gps.php`, `gps_device_mappings`, `telematics_gps_logs`, `gps_sync_state`, dan `gps_retry_queue`.
- [x] Mekanisme state sinkronisasi, retry, pemisahan waktu event/received, dan perlindungan posisi terakhir tersedia pada fondasi backend.
- [x] Peta menyediakan marker status, detail unit, update lokasi, status GPS, dan daftar tindak lanjut aset tanpa GPS.

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #7 — Mapping Perangkat Nyata:** Isi dan validasi `asset_id ↔ gps_device_id`; saat audit `gps_device_mappings = 0` dan 377 aset aktif belum memiliki `gps_device_id`.
- [ ] **Paket #7 — Aktivasi Feed Cartrack/GPS Live:** Pasang kredensial/provider, jalankan ingest posisi/histori aktual, dan buktikan `telematics_gps_logs > 0`.
- [ ] **Paket #7 — UAT Sinyal Pedalaman & Data Terlambat:** Uji deduplikasi, retry, delayed sync, data lama tidak menimpa posisi baru, serta label `GPS Hilang Sinyal` / `Data Basi` dengan data perangkat nyata.
- [ ] **Paket #6 — UAT Peta Live:** Verifikasi warna marker, waktu gerak terakhir, polyline perjalanan, filter GPS basi/rusak, serta daftar aset tanpa GPS setelah feed live aktif.

---

### BATCH B3 — Rutinitas Pagi Status Harian, Warning Idle/Overwork & Dashboard Pimpinan (PA < 90%)
> **Paket:** `DETAIL #8` (4%) → `#9` (4%), `#4` (5%) · **Gantt:** `#8, #15, #13` · **Bobot:** 13% · **Target:** 9–18 Des / Dev 20–25 Des, Int 26–28 Des  
> **Dependensi:** `B0 (#1)`, `B1 (#2, #5)` untuk aksi lapangan/scope proyek, dan `B2 (#6, #7)` · **PIC:** Tim IT, PIC Equipment, Mas Cahya (Proyek), Pimpinan

#### A. Pekerjaan yang Sudah Selesai
- [x] Perbaikan rumus **Physical Availability (PA)** aktual berbasis data real MySQL (`core/ProductivityCalculator.php`, `api/kpi.php`) — menghapus angka dummy `57,13%` dan `standbySummary` statis; hasil aktual Sep 2026 = **54,34%** (72/72 test produktivitas PASS).
- [x] Dashboard operasional dasar (KPI total/ready/standby/breakdown/inspeksi, WO darurat, peta, tabel kategori, analitik eksekutif).
- [x] Audit fleet standby aktual berbasis database (`assets` — 51 unit standby lintas 12 lokasi & 6 kategori).
- [x] UI/API/tabel status harian, alasan tidak aktif, missing report, dan rekap pagi tersedia melalui `api/daily_monitor.php` dan `daily_unit_statuses`.
- [x] Engine warning, audit penutupan, dan evaluasi no-movement/overwork tersedia melalui `fleet_warnings` dan `fleet_warning_audits`.
- [x] Role ke-11 **Direksi** (`schema_s48_direksi_role.sql`, dashboard read-only), modal potensi kerugian breakdown (`#modalBreakdownLoss`), KPI Metrics Card + List View, serta 2 kartu KPI Manager (Dump Truck & Alber Non-Dump Truck) aktif pada dashboard read-only.
- [x] Pemetaan SOP pemeliharaan `BRA-CEM-039` Rev. 00 (`panduan/PEMETAAN_GAP_SOP_BRA_CEM_039.md`, 8 gap `PENDING_OWNER_CONFIRMATION`) & uji 2 skenario Minor/Major PM (`tests/b8_sop_bra_cem_039_mapping_test.php` 22/22 PASS).

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #8 — Operasional Status Harian:** Jalankan rutinitas pagi dan isi laporan nyata; `daily_unit_statuses = 0` saat audit. Verifikasi alasan wajib, missing report, dan rekap per proyek.
- [ ] **Paket #8 — Otomasi ke Daftar Maintenance:** Unit berstatus tidak aktif karena kerusakan otomatis memicu/terhubung ke daftar *maintenance* lengkap dengan kebutuhan perbaikan/part.
- [ ] **Paket #9 — Validasi Warning Nyata:** Hasilkan dan tutup warning no-movement, standby lama, sinyal rusak, dan overwork dari data GPS/status harian nyata; `fleet_warnings = 0` saat audit.
- [ ] **Paket #4 — UAT Dashboard Pimpinan:** Validasi angka PA/produktivitas terhadap GPS/LHO, klasifikasi PA < 90%, WO/pengadaan lewat deadline, rekomendasi perbaiki/overhaul/jual, lalu dapatkan sign-off pimpinan.

---

### BATCH B4 — Penyempurnaan WO/JO Mekanik, PM Forecast & WO Mobile Offline
> **Paket:** `DETAIL #10` (9%) → `#11` (8%) · **Gantt:** `#2, #6` · **Bobot:** 17% · **Target:** 8–18 Des / Dev 19–26 Des, Int 26–29 Des  
> **Dependensi:** `B0 (#1)` untuk master aset dan `B1 (#2, #5)` untuk identitas/deep-link unit serta scope proyek · **PIC:** Tim IT, Maintenance, Planner, Mekanik

#### A. Pekerjaan yang Sudah Selesai
- [x] Modul Work Order CRUD (`api/work_orders.php`), dukungan multi-mekanik di backend (hingga 20 PIC), timeline progres, dan **Rekap Harian WO** (`api/work_order_daily_recap.php`, UI & CSV export); database aktif memuat 1.483 WO saat audit.
- [x] Upload lampiran/dokumen dasar pada WO (`api/work_order_document.php`).
- [x] Engine **PM Forecast & Generator Idempoten** (`core/PmForecast.php`, `api/pm_plans.php` sudah dioptimasi batch query, `pm_forecast_adjustments`, 21/21 test PASS).
- [x] Pengaturan revisi/pembatalan input (*owner-cancel*) untuk WO.
- [x] Struktur revisi target, offline mutation queue, API `api/mechanic_tasks.php`, tombol **Tugas Saya (Offline)**, dan sinkronisasi antrean mekanik tersedia.

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #10 — UAT Penguncian Target Selesai WO:** Buktikan target wajib dan terkunci, lalu lakukan revisi berotorisasi yang menyimpan aktor, alasan, waktu, serta nilai sebelum/sesudah; `wo_target_revisions = 0` saat audit.
- [x] **Paket #10 — Dropdown Terstandar Penyebab & Tindakan *(Implementasi Teknis)*:** Input *Penyebab Kerusakan* dan *Hal yang Diperbaiki* diubah ke dropdown master standar + opsi **Lainnya** wajib keterangan pada `#modalNewWO`, `#modalWoStatusConfirm`, `#mechanicMyTasksModal`, serta validasi server `MechanicOfflineService::validateCauseAndAction()` (`tests/b4_wo_workflow_gate.php` 14/14 PASS; tinggal penyelarasan daftar baku final Maintenance bila ada revisi).
- [x] **Paket #10 — Wajib Upload Foto Terstruktur (Sebelum, Selama, Sesudah) & Verifikasi Atasan *(Implementasi Teknis)*:** Skema `schema_s47_wo_b4_workflow.sql` (`work_order_photos`, `verification_status`), upload/view 3 tahap (`before`/`during`/`after`), dan panel verifikasi/persetujuan/penolakan atasan sebelum `Closed` aktif pada API & UI (`tests/b4_wo_workflow_gate.php` PASS; UAT operasional lapangan tetap diperlukan).
- [ ] **Paket #10 — Penunjukan *Lead Mechanic* & Pilot Multi-Mekanik:** Flag `is_lead` (`work_order_mechanics`), chip bintang Lead pada `#modalNewWO`, dan API multi-mekanik sudah selesai & lulus `tests/b4_wo_workflow_gate.php`; validasi operasional WO multi-mekanik nyata (saat ini 0 WO operasional memakai > 1 mekanik) masih menunggu pilot/UAT.
- [ ] **Paket #10 — Pilot PM DT-003 & Penyesuaian Long Standby:** Konfigurasi unit **DT-003** pada tabel PM (interval 1.500–1.800 KM) dan uji UAT penyesuaian *Long Standby* serta tautan JO realisasi PM.
- [ ] **Paket #11 — UAT Mobile *"Tugas Saya"*:** Uji pada HP mekanik untuk daftar WO/PM, update progres, penyebab/tindakan, dan unggah foto lapangan.
- [ ] **Paket #11 — UAT Offline & Sinkronisasi:** Jalankan skenario offline–online, draf lokal, antrean foto, indikator belum tersinkron, deduplikasi, dan konflik edit; `wo_offline_mutations = 0` saat audit.

---

### BATCH B5 — Integrasi Gudang–SPB–PO & Monitoring Pengadaan (SLA > 2 Hari)
> **Paket:** `DETAIL #12` (8%) → `#13` (3%) · **Gantt:** `#7, #17` · **Bobot:** 11% · **Target:** 10–18 Des / Dev 20–27 Des, Int 26–29 Des  
> **Dependensi:** `B4 (#10)` · **PIC:** Tim IT, Tim Gudang, Tim Pengadaan (Bu Widya), Maintenance

#### A. Pekerjaan yang Sudah Selesai
- [x] Alur workflow SPB (`api/spb_workflow.php`, `core/SpbWorkflow.php`), revisi/reject tanpa nomor ganda, dan cetak SPB dengan **watermark DRAFT / dokumen resmi** (`api/spb_print.php`, 21/21 test PASS).
- [x] Approval Purchase Order (`api/purchase_order_approval.php`, `core/PurchaseOrderApproval.php`).
- [x] Laporan *Unfulfilled Parts Aging* (`api/unfulfilled_parts.php`) dan engine konversi UOM cair ke liter (`core/PartUnitConversion.php`, Drum 200 L / 209 L / Pail 20 L).
- [x] Master parts 1.681 item (klasifikasi Genuine/Non-Genuine & grup filter sudah masuk staging B0).
- [x] Gate test B5 lulus untuk cabang stok tersedia, stok kurang, pembuatan SPB, aging > 2 hari, follow-up, penerimaan PO, pembukaan kembali WO, dan rekonsiliasi UOM.
- [x] API monitoring pengadaan, tracking, follow-up, target/PIC, dan SLA aging tersedia melalui `api/procurement_monitoring.php`.

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #12 — Transaksi Nyata Alur 2 Cabang WO ↔ Gudang ↔ Pengadaan:** Jalankan dan sign-off transaksi operasional, bukan data QA sementara:
  - Cabang 1 (Stok Ada): WO cek stok gudang → alokasi/pengeluaran barang → langsung serah ke mekanik.
  - Cabang 2 (Stok Kurang): WO otomatis memicu SPB → PO → Penerimaan Barang → Serah ke Mekanik → status WO otomatis kembali *In Progress* / siap dilanjutkan.
- [ ] **Paket #12 — Pembersihan Part Duplikat, Part Tanpa Nomor & UOM:** Rekonsiliasi item SPB dengan master SKU, audit part tanpa nomor/duplikat, dan validasi faktor konversi kemasan cair.
- [ ] **Paket #13 — UAT Monitoring Pengadaan & SLA Stagnan > 2 Hari** menggunakan transaksi nyata; saat audit `wo_stock_allocations = 0`, `purchase_orders = 0`, `procurement_tracking = 0`, dan `procurement_followup_logs = 0`:
  - Tampilkan tabel monitoring khusus berisi: tanggal pengajuan, PIC, barang, WO terkait, target selesai, status terakhir, **umur status (*aging*)**, ETA barang, dan alasan keterlambatan.
  - **Parameter SLA 2 Hari (dapat dikonfigurasi):** Tandai otomatis seluruh pengadaan yang tidak ada pembaruan status **> 2 hari** atau melewati *deadline*.
  - Area **Antrean Follow-Up Pimpinan (Bu Widya)** untuk mencatat tindak lanjut langsung dan mereset umur status saat ada *update* baru.

---

### BATCH B6 — Notifikasi 7 Kategori, Reminder PM Otomatis & Eskalasi Deadline
> **Paket:** `DETAIL #14` (`GANCHART #16`) · **Bobot:** 4% · **Estimasi:** 4–6 hari · **Target:** 10–18 Des / Dev 23–26 Des, Int 27–28 Des  
> **Dependensi:** `B1 (#3)` untuk metadata kedaluwarsa dokumen, `B3 (#9)`, `B4 (#10)`, dan `B5 (#12, #13)` · **PIC:** Tim IT, Manajemen, PIC Equipment

#### A. Pekerjaan yang Sudah Selesai
- [x] Infrastruktur notifikasi dasar (`api/notifications.php`) dan penyelarasan penerima berbasis RBAC (`core/NotificationAudience.php`).
- [x] Scheduler, struktur rule/event/delivery, deduplication key, dan endpoint evaluasi tersedia melalui `api/notification_scheduler.php` serta skema notifikasi.

#### B. Pekerjaan yang Belum Selesai
- [ ] **Aktivasi Reminder Preventive Maintenance:** Konfigurasikan rule dan cron **H-3**, **H-1**, **Hari-H**, dan **Terlambat**, lalu buktikan pengiriman ke audience yang disetujui.
- [ ] **Aktivasi 7 Kategori Notifikasi:** Isi dan UAT rule *Availability*, *Maintenance*, *Preventive Maintenance*, *Pengadaan*, *GPS*, *Fuel*, dan *Produktivitas*.
- [ ] **UAT Anti-Notifikasi Ganda:** Jalankan scheduler berulang untuk membuktikan kunci `(event_key, recipient_id, window)` mencegah spam dan notifikasi tertutup saat kondisi selesai.
- [ ] **Reminder Kedaluwarsa Dokumen Aset:** Peringatan otomatis menjelang masa habis STNK, KIR, SILO, dan polis asuransi.
- [ ] **Panel Alarm Kondisi Kritis / Push Notification:** Tampilan penanda kritis di dashboard (dan opsi kanal mobile/WhatsApp/push jika disepakati manajemen).
- [ ] **Bukti Operasional Notifikasi:** `notification_rules`, `notification_events`, dan `notification_delivery_log` masih 0 saat audit; masing-masing harus memiliki record UAT yang dapat ditelusuri.

---

### BATCH B7 — Monitoring Biaya–Pendapatan, BBM/Kebocoran & Histori Terpadu Unit
> **Paket:** `DETAIL #15` (7%), `#16` (5%), `#3 akhir` (1,5%) · **Gantt:** `#12, #14, #10` · **Bobot:** 12% · **Target:** 10–18 Des / Dev 21–26 Des, Int 27–29 Des  
> **Dependensi:** `B0 (#1)`, `B1 (#3, #5)` untuk detail/histori dan scope proyek, `B4 (#10)`, `B5 (#12)`, serta `B2 (#7 opsional)` · **PIC:** Tim IT, Finance, Fuel PIC, PIC Equipment

#### A. Pekerjaan yang Sudah Selesai
- [x] Modul biaya & buku besar dasar (`core/CostLedger.php`, `api/costs.php`), budget resmi bulanan (`Rp773.876.683`) & realisasi Jan–Okt 2026 (`cost_financial_monthly`).
- [x] Valuasi aset dipindahkan ke modul Keuangan dan diproteksi khusus **Administrator** (`asset_valuation.read`).
- [x] Pencatatan `fuel_logs` (`api/fuel_logs.php`) dan tampilan dasar modul Fuel serta metrik idling/wasted fuel KOMTRAX.
- [x] Database aktif memuat 65 `asset_cost_transactions`, 262 `fuel_logs`, dan 7 `fuel_baseline_classes` saat audit.
- [x] Panel baseline, deteksi anomali, investigasi BBM, pendapatan, dan histori unit telah memiliki fondasi API/skema melalui `api/finance_fuel.php` dan `api/unit_properties.php`.

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #15 — Impor & Rekonsiliasi Penuh Buku Besar (28.320 Transaksi):** Pipeline impor bertahap ke `asset_cost_transactions` dengan *control total* & *exception report*; saat audit baru **65 transaksi** dan `finance_ledger_staging = 0`.
- [x] **Paket #15 — Migrasi Panel Keuangan Statis ke Dinamis:** Panel Laba-Rugi (`api/costs.php?action=progress_summary`), sewa alat eksternal, ranking biaya per alat, ranking Dump Truck, dan perbandingan vendor di `dashboard.view.php` telah dipindahkan dari array statis ke query database (`CostLedger::getDynamicFinancePanels()` & `api/costs.php?action=dynamic_panels`, lulus `tests/b7_dynamic_panels_and_b8_export_gate.php` 15/15 PASS & `tests/b12_leasing_rental_test.php` 8/8 PASS).
- [x] **Paket #15 — Staging & Analitik Dual-Basis Keuangan Nov 2026 (`S50`):** Skema `schema_s50_finance_dual_basis_staging.sql`, `FinanceDualBasisService`, CLI idempoten, API & ekspor CSV `api/costs.php?action=dual_basis_nov2026`, serta panel UI perbandingan Harga Equipment (`Rp 8,80 M`, profit `+Rp 3,22 M`) vs Harga Proyek (`Rp 5,04 M`, rugi `-Rp 546,63 jt`, selisih analitis `Rp 3,76 M`) terverifikasi (`tests/b7_nov2026_finance_dual_basis_test.php` 29/29 PASS). Lembar validasi hlm. 162 disimpan `PENDING_CONFIRMATION` dan selisih payroll `-Rp 1 jt` (Kasbon) dicatat `REQUIRES_FINANCE_CONFIRMATION`.
- [ ] **Paket #15 — Analisis Biaya vs. Pendapatan (*Repair / Overhaul / Sell*):** `asset_revenue_transactions` sudah terisi `220` transaksi dari B12 sewa/leasing; tinggal telusuri biaya per unit ke WO/part dan validasi rasio keputusan unit bersama Finance.
- [ ] **Paket #16 — UAT Fuel & Kebocoran:** Validasi satuan/meter/HM dan baseline per medan, lalu jalankan temuan sampai investigasi ditutup; `fuel_leak_investigations = 0` saat audit.
- [ ] **Paket #3 (Akhir) — UAT Histori Terpadu Unit:** Verifikasi lokasi/GPS, WO, PM, biaya, BBM, dokumen, foto, dan pergerakan dari detail/QR; `asset_gallery_photos = 0` dan `asset_movements = 0` saat audit.

---

### BATCH B8 — Finalisasi Laporan/Ekspor & Penyempurnaan Hak Akses/Tampilan Responsif
> **Paket:** `DETAIL #17` (3%), `#18` (3%) · **Gantt:** `#18, #5` · **Bobot:** 6% · **Target:** 12–18 Des / Dev 19–27 Des, Int 28–29 Des  
> **Dependensi:** `B1–B7` · **PIC:** Tim IT, Pimpinan, Pemilik Laporan (Widya), Finance

#### A. Pekerjaan yang Sudah Selesai
- [x] Engine ekspor CSV aman anti-formula injection (`core/ExportService.php`, `api/exports.php`, UTF-8 BOM, pola nama file standar — 21/21 test PASS).
- [x] Integrasi data 13 laporan & 986 snapshot *Update Dump Truck* (19/19 test PASS).
- [x] RBAC server-side & UI (`scripts/rbac.js`, `api/security.php`, `tests/security_static.php` 39/39 PASS), penghapusan string personal P. Martin/D3 Akuntansi.
- [x] Generator XLSX native tersedia melalui `core/DumpTruckExportService.php` dan `core/XlsxWriter.php`; gate B9 memvalidasi file dan integrasi snapshot Dump Truck lulus 19/19.
- [x] Fondasi responsive mobile tersedia melalui `scripts/mobile-responsive.js` dan stylesheet terkait.

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #17 — Acceptance XLSX *"Update Dump Truck"* Final Widya:** Cocokkan kolom, sheet, warna, legenda, rumus, dan hasil cetak terhadap template final; simpan bukti persetujuan pengguna.
- [x] **Paket #17 — Standardisasi Ekspor & Konsistensi Angka *(Implementasi Teknis)*:** Ekspor Biaya (`api/exports.php?module=costs` & `api/costs.php?format=csv`/`export=1`) telah mendukung filter `period`/`start_date`/`end_date`/`status`, seluruh dataset operasional (`work-orders`, `costs`, `assets`, `fuel-logs`, `inspections`, `daily-monitor`, `accidents`, `unit-recap`, `executive-recap`, `pm-forecast`) distandardisasi via `core/ExportService.php` dengan header aman & kolom layar–ekspor selaras (`tests/b8_reports_exports_rbac_gate.php` & `tests/b7_dynamic_panels_and_b8_export_gate.php` PASS).
- [x] **Paket #17 — Laporan Rekap Per Unit & Rekap Pimpinan:** Laporan ringkas siap cetak/PDF (`api/executive_reports.php?action=print_recap`) dan unduh CSV (`executive-recap` / `unit-recap`) tersedia langsung dari modal B8 lengkap dengan cakupan proyek/periode dan kontrol akses biaya.
- [ ] **Paket #18 — UAT Matriks Akses & Dashboard Jobdesc:** Uji langsung setiap role (Pimpinan, Equipment, Proyek, Lapangan, Mekanik, Gudang, Pengadaan, Finance, Admin), termasuk penolakan akses API, lalu sign-off pemilik role.
- [ ] **Paket #18 — Uji Responsif Desktop, iPad & HP:** Perbaikan CSS/JS responsif telah diterapkan pada `scripts/dashboard.css`, `scripts/mobile-responsive.js`, `scripts/site-properties.css`, dan `dashboard.view.php` (fix konflik landscape HP vs tablet `min-height: 521px`, narrow tablet landscape ke `769–1199px` agar laptop 1280–1366px tidak salah klasifikasi, rail sidebar 64px untuk iPad portrait `769–1024px`, stack modal B3–B9 & grid Fuel/Biaya/Site pada HP `360–768px`, serta `filemtime` cache-busting). Bukti screenshot & UAT perangkat fisik masih menunggu verifikasi pengguna.

---

### BATCH B9 — Trial Lintas Divisi, Perbaikan & Pelaksanaan Go-Live
> **Paket:** `DETAIL #19` (6%) → `#20` (4%) · **Gantt:** `#20, #19` · **Bobot:** 10% · **Target:** Trial 19–31 Des · **Go-Live 1 Jan 2027** · Evaluasi 2–5 Jan 2027  
> **Dependensi:** `B0–B8` selesai pada scope kandidat rilis dan `B10` lulus quality gate; `#17, #18, #19` wajib lulus sebelum Go-Live · **PIC:** Seluruh Tim, Pimpinan & IT

#### A. Pekerjaan yang Sudah Selesai
- [x] Dokumentasi panduan uji dan automated test suite regresi (`tests/*.php`) serta skrip sinkronisasi non-destruktif (`scripts/sync_to_laragon.ps1 -PreserveDatabase`).
- [x] Gate `tests/b9_trial_e2e_readiness_gate.php` lulus skenario HOLD, retest defect, READY_FOR_GOLIVE berbasis data QA, validasi tabel B0–B9, XLSX, dan executive recap; data QA dibersihkan setelah test.
- [x] Delapan slot `release_signoffs` telah tersedia untuk pemilik proses go-live.

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #19 — Persiapan & Smoke Test Kesiapan Trial (18 Des 2026):** Setup akun pilot seluruh role, unit pilot, dan perangkat HP/iPad/desktop.
- [ ] **Paket #19 — Eksekusi Trial Lintas Divisi (19–31 Des 2026):** Uji 3 alur end-to-end wajib:
  1. `QR/Barcode (3 tombol) → Status Harian → Warning Idle/Overwork → View Monitor Pimpinan`
  2. `WO Multi-Mekanik (Target Terkunci) → Mobile Offline & Antrean Foto → Verifikasi Atasan`
  3. `WO → Cek Stok Gudang / SPB → PO (Alert > 2 Hari) → Penerimaan → Biaya & Rekap Ekspor`
- [ ] **Paket #19 — Pencatatan Temuan, Perbaikan & Retest:** Tutup seluruh defect *Critical/High* terkait data, akses, dan transaksi inti; kumpulkan *sign-off* pemilik proses.
- [ ] **Paket #20 — SOP, Video Panduan & Pelatihan:** Buat SOP 1 halaman per role, rekam video panduan mekanik, dan lakukan sesi pelatihan pengguna.
- [ ] **Paket #20 — Deployment Final & Go-Live (1 Januari 2027):** Backup penuh, migrasi data final, deployment produksi Hostinger, *smoke test* produksi, dan siapkan rencana *rollback*.
- [ ] **Paket #20 — Evaluasi & Pendampingan Pasca Go-Live (2–5 Januari 2027):** Monitoring harian operasional, pencatatan insiden, dan penyempurnaan cepat pasca rilis.
- [ ] **Bukti Trial dan Sign-Off Nyata:** `trial_run_logs = 0` dan jumlah sign-off `APPROVED = 0` saat audit; hasil gate QA tidak boleh dianggap sebagai trial pengguna atau persetujuan go-live.

---

### BATCH B10 — Penutupan Audit, Stabilitas Test & Bukti Operasional
> **Paket:** Lintas `DETAIL #1–#20` · **Bobot:** 0% *(quality gate, tidak mengubah total 100% scope asli)* · **Target:** Selesai sebelum B9 dinyatakan siap go-live<br>
> **Dependensi:** B0–B8 telah memiliki kandidat rilis · **PIC:** Tim IT/QA, pemilik proses tiap divisi, Pimpinan

#### Tujuan

Menutup perbedaan antara “fitur tersedia di kode” dan “fitur selesai secara operasional”. Batch ini menampung pekerjaan audit lintas modul yang tidak aman ditandai selesai hanya berdasarkan keberadaan endpoint, tabel, atau tombol UI.

#### Prasyarat

- [ ] Tentukan build/commit kandidat rilis dan database yang menjadi baseline audit.
- [ ] Bekukan daftar unit, akun role, perangkat, dan transaksi pilot agar hasil test dapat diulang.
- [ ] Pastikan backup database dan rencana pemulihan tersedia sebelum test transaksi nyata.

#### A. Rekonsiliasi Data & Migrasi

- [ ] Rekonsiliasi 22 kelompok plat aktif duplikat, 59 aset aktif tanpa proyek, 276 aset aktif tanpa operator, dan 67 aset arsip; simpan keputusan PIC serta before/after count.
- [ ] Verifikasi seluruh migration `S01–S50` dan batch idempoten pada database kandidat rilis, termasuk tabel `source_import_*`, leasing, payroll, `asset_documents`, `Direksi` (`S48`), multi-dataset staging (`S49`), dan dual-basis finance (`S50`); pastikan tidak ada migration tertinggal.
- [ ] Buat snapshot metrik minimum sesudah rekonsiliasi: aset, WO, part, PM, biaya, pendapatan, fuel, GPS mapping/log, status harian, warning, pengadaan, notifikasi, trial, dan sign-off.

#### B. Stabilitas Automated Test

- [x] Perbaiki gate lama yang masih menunjuk database historis `serviceplan_bra_20261204` (`tests/b6_notifications_escalation_gate.php` & `tests/b7_finance_fuel_history_gate.php`) agar memakai konfigurasi database aktif yang sama dengan aplikasi.
- [x] Perbaiki fixture/path test impor sumber & sinkronisasi skema S35–S47 + B24–B26 (`tests/b10_source_import_and_security_test.php`, `b11`, `b12`, `b13`, serta `WarehouseProcurementService::ensureSchema()` untuk kompatibilitas kolom S35/S39) sehingga seluruh test lulus pada Windows.
- [x] Perbaiki fixture `tests/cost_integration.php` agar unit transaksi biaya konsisten dengan unit Work Order (`WO-26-101`), seluruh 38/38 assertion lulus.
- [x] Jalankan test GPS/QR, WO/B4, gudang/pengadaan, notifikasi, finance/BBM, ekspor/RBAC, sumber impor, keamanan, repo integrity, serta trial/readiness dalam satu regression run: **17/17 suite PASS (exit code 0)**.
- [x] Pastikan test yang membuat data QA selalu membersihkan record sementara tanpa menghapus data operasional (diverifikasi melalui `finally` cleanup pada B4, B5, B6, B7, B9, B10, dan `cost_integration`).

#### C. Bukti Operasional Minimum

- [ ] **GPS:** sekurangnya satu device pilot terpetakan dan menghasilkan posisi/histori live, termasuk skenario data terlambat.
- [ ] **Status Harian & Warning:** sekurangnya satu siklus rekap pagi lengkap menghasilkan missing report dan warning yang dapat dikonfirmasi/ditutup.
- [ ] **WO Mobile:** sekurangnya satu WO multi-mekanik menjalani lock/revisi target, foto sebelum–selama–sesudah, offline queue, sinkronisasi, dan verifikasi atasan.
- [ ] **Gudang & Pengadaan:** sekurangnya satu transaksi stok tersedia dan satu transaksi stok kurang selesai sampai SPB–PO–penerimaan–WO, termasuk follow-up SLA > 2 hari.
- [ ] **Notifikasi:** sekurangnya satu event dari setiap kategori menghasilkan delivery yang dapat diaudit tanpa duplikasi.
- [ ] **Finance & BBM:** sekurangnya satu unit mempunyai biaya, pendapatan, fuel baseline, anomali, dan investigasi yang dapat ditelusuri ke sumbernya.
- [ ] **Laporan & Akses:** angka layar sama dengan ekspor pada filter identik; setiap role lulus positive/negative access test pada desktop, iPad, dan HP.

#### D. Acceptance & Penutupan

- [ ] Lampirkan bukti UAT per alur: tanggal, tester, role, perangkat, data yang dipakai, hasil, screenshot/file ekspor, defect, dan retest.
- [ ] Pastikan `trial_run_logs > 0`, seluruh defect Critical/High berstatus closed setelah retest, dan seluruh delapan `release_signoffs` berstatus `APPROVED`.
- [ ] Perbarui checklist B0–B9 hanya berdasarkan bukti di atas; jangan menandai selesai karena tabel/endpoint tersedia tanpa data operasional.
- [ ] Jalankan smoke test produksi, verifikasi backup/rollback, dan catat keputusan akhir `GO` atau `HOLD` beserta penanggung jawab.

#### Hasil yang Harus Dihasilkan

- Laporan regression test dengan seluruh test wajib lulus.
- Snapshot before/after kualitas data dan metrik transaksi operasional.
- Paket bukti UAT lintas divisi serta daftar defect/retest.
- Delapan sign-off pemilik proses dan keputusan go-live yang dapat diaudit.

#### Cara Verifikasi Batch B10

Batch B10 hanya boleh ditandai selesai apabila seluruh checklist B10 selesai, tidak ada test wajib gagal, data operasional minimum tersedia, `trial_run_logs > 0`, defect Critical/High terbuka = 0, dan sign-off `APPROVED = 8/8`. Kelulusan gate dengan data QA sementara saja tidak memenuhi syarat ini.

---

## 5. Checklist Keputusan / Input Klien yang Memblokir Batch (*Blocker Tracker*)

| No | Keputusan / Data yang Dibutuhkan | Pemilik Keputusan | Memblokir Batch | Status |
|---:|---|---|---|---|
| 1 | Validasi 22 plat duplikat, 59 proyek aktif kosong, 276 operator aktif kosong, 67 aset arsip, & penetapan daftar unit pilot | Tim PIC Equipment & Proyek | `B0 → B1, B10` | `[ ] Belum` |
| 2 | Akses API Cartrack/GPS, daftar device ID per unit, & kesepakatan ambang "GPS basi" | PIC Equipment & Vendor GPS | `B2 → B3` | `[ ] Belum` |
| 3 | Penetapan parameter durasi *no-movement* (standby lama), batas *overwork*, & *cutoff* rekap pagi | Mas Cahya (Proyek) & Equipment | `B3 → B6` | `[ ] Belum` |
| 4 | Daftar baku dropdown *Penyebab Kerusakan* & *Tindakan Perbaikan*, serta daftar regu/lead mekanik | Tim Maintenance / Planner | `B4` | `[ ] Belum` |
| 5 | Parameter resmi unit **DT-003** (meter terakhir, interval 1.500/1.800 KM, tanggal service terakhir) | Planner / Equipment | `B4` | `[ ] Belum` |
| 6 | Aturan otorisasi pembukaan kunci (*unlock/revisi*) target selesai WO & definisi 2 hari SLA pengadaan (hari kalender vs. kerja) | Bu Widya / Manajemen | `B4, B5, B6` | `[ ] Belum` |
| 7 | Acceptance XLSX final *"Update Dump Truck"* (kolom, sheet, warna, legenda, rumus, hasil cetak) & validasi aturan print SPB | Bu Widya | `B8, B10` | `[ ] Belum` |
| 8 | Daftar penerima & kanal (Web/Mobile/WA) untuk 7 kategori notifikasi dan *reminder* | Manajemen & PIC Equipment | `B6` | `[ ] Belum` |
| 9 | Data buku besar 28.320 transaksi + validasi angka *control total* & pendapatan per unit | Tim Finance | `B7` | `[ ] Belum` |
| 10 | Konfirmasi tanggal mulai trial (18/19 Des 2026), delapan pemberi sign-off, dan kriteria keputusan GO/HOLD 1 Jan 2027 | Pimpinan & Seluruh PIC | `B9, B10` | `[ ] Belum` |

---

## 6. Aturan Pemakaian dan Pembaruan Dokumen

1. Saat diminta **“kerjakan Batch N”**, baca tujuan, dependensi, dan seluruh checklist batch tersebut terlebih dahulu.
2. Cek prasyarat dan blocker. Jika blocker belum diputuskan, kerjakan bagian yang tidak bergantung pada blocker dan catat bagian yang tertahan.
3. Ubah `[ ]` menjadi `[x]` hanya setelah hasil yang disebut pada butir tersebut benar-benar tersedia dan terverifikasi.
4. Perbarui status pada tabel ringkasan, angka audit database, bukti test, serta catatan UAT dalam dokumen yang sama.
5. Batch dinyatakan `✅ SELESAI` hanya ketika implementasi, data nyata, test, UAT, dan sign-off yang diwajibkan telah terpenuhi.
6. Sebelum B9/go-live, B10 wajib selesai sebagai quality gate lintas seluruh paket.

---

## 7. Audit Mendalam 20 Paket Pekerjaan & Arah Batch Selanjutnya (24 Desember 2026)

> **Metode Verifikasi:** Eksekusi langsung **12 suite gate test otomatis** + query audit langsung pada database MySQL Laragon aktif (`u646470441_ServicePlanBRA`) + inspeksi file PWA/kredensial/kode per **24 Desember 2026**.

### 7.1 Bukti Verifikasi Konstruksi & Eksekusi Kode (12/12 Gate Test LULUS)

Seluruh fitur yang telah dibangun pada **B0–B9** dan **Revisi SOP WO 2027 (DA.049)** terbukti terkonstruksi dengan baik dan dapat dijalankan:

| Suite Gate Test | Hasil (24 Des 2026) | Cakupan Verifikasi |
|---|---|---|
| `tests/b1_qr_documents_filter_gate.php` | **PASS (`EXIT=0`)** | QR, dokumen aset, kontrak filter proyek lintas modul |
| `tests/b4_wo_workflow_gate.php` | **PASS (14/14)** | Multi-mekanik, lead mechanic, dropdown penyebab/tindakan, 3 foto, verifikasi atasan |
| `tests/b5_warehouse_procurement_gate.php` | **PASS (15/15)** | Alokasi stok 2 cabang, parsial, reversal, SLA > 2 hari, follow-up reset aging, auto-reopen WO, UOM |
| `tests/b6_notifications_escalation_gate.php` | **PASS (`EXIT=0`)** | Scheduler notifikasi, reminder H-3/H-1, eskalasi & anti-duplikasi |
| `tests/b7_dynamic_panels_and_b8_export_gate.php` | **PASS (15/15)** | Panel keuangan dinamis & konsistensi ekspor B8 |
| `tests/b7_finance_fuel_history_gate.php` | **PASS (`EXIT=0`)** | Biaya vs pendapatan, staging ledger, anomali BBM + investigasi, isolasi izin Finance |
| `tests/b8_reports_exports_rbac_gate.php` | **PASS (18/18)** | XLSX Update Dump Truck 3 sheet, konsistensi layar-CSV, isolasi RBAC, matriks 9 role |
| `tests/b9_trial_e2e_readiness_gate.php` | **PASS (8/8)** | Trial defect/retest, 8 sign-off, transisi Go-Live Gate `HOLD → READY_FOR_GOLIVE` |
| `tests/b0_sop_wo_2027_gate.php` | **PASS (20/20)** | Master role & personil 2027, dual-logo header, sign-off matrix |
| `tests/b1_sop_wo_2027_wo_k3_gate.php` | **PASS (11/11)** | Penomoran `JO-PM SERVICE` / `JO-WELDING`, man-hour, K3 gate blokir `RFU`, foto LPM-HINO |
| `tests/b2_b3_sop_wo_2027_gate.php` | **PASS (13/13)** | PM Hino `CHK-CR` 6 silinder, `FRM-RG` 40 nipple, `FRM-LHM`, routing eskalasi |
| `tests/security_static.php` | **PASS (39/39)** | Isolasi lokasi RBAC, upload hardening, proteksi akses file sensitif |

### 7.2 Snapshot Kualitas Data Live Database (`u646470441_ServicePlanBRA`, 24 Des 2026)

| Metrik Database | Nilai Aktual | Status Operasional |
|---|---:|---|
| Total Aset / Aset Aktif / Tanpa Nomor Lambung | `444` / `377` / `0` | ✅ Paritas dasar & nomor lambung lengkap |
| Aset Aktif Tanpa Proyek / Plat Duplikat Aktif | `59` / `22` | ⬜ Perlu validasi PIC Proyek & Equipment |
| Aset Aktif Tanpa Koordinat GPS / `gps_device_mappings` / `telematics_gps_logs` | `368` / `0` / `0` | ⬜ Menunggu kredensial & mapping live Cartrack |
| `daily_unit_statuses` / `fleet_warnings` | `75` / `8` | 🟡 Sudah mulai terisi data nyata, perlu rutinitas pagi |
| `work_orders` / WO Multi-Mekanik Nyata / `pm_plans` | `1.483` / `631` / `111` | ✅ Transaksi WO & multi-mekanik nyata aktif |
| `wo_target_revisions` / `wo_offline_mutations` | `0` / `0` | ⬜ Belum ada uji lapangan nyata di HP |
| `parts` / Item SPB Tanpa `part_id` / Grup Duplikat Nama Part | `1.681` / `4` / `95` | 🟡 Master part lengkap, perlu pembersihan 4 SPB + 95 duplikat |
| `wo_stock_allocations` / `purchase_requests` / `purchase_orders` / `procurement_tracking` | `0` / `6` / `0` / `0` | ⬜ Menunggu pilot transaksi nyata Gudang–Pengadaan |
| `notification_rules` / `notification_events` | `0` / `0` | ⬜ Rule produksi & cron belum diaktifkan |
| `asset_revenue_transactions` / `cost_financial_monthly` / `asset_cost_transactions` | `219` / `17` / `65` | 🟡 Pendapatan & LPJ bulanan masuk; impor penuh 28.320 Cashout belum |
| `fuel_logs` / `fuel_baseline_classes` / `fuel_leak_investigations` | `262` / `7` / `0` | 🟡 Log & baseline aktif; investigasi kebocoran nyata belum |
| `asset_gallery_photos` / Aset dengan Expiry STNK/KIR/SILO | `0` / `1` | ⬜ Dokumen fisik & expiry belum diunggah tim aset |
| `trial_run_logs` / `release_signoffs` (`APPROVED`) | `0` / `0 dari 8` | ⬜ Trial lintas divisi & sign-off belum dimulai |
| File PWA (`manifest.json`, `sw.js`) & `CARTRACK_API_*` di `.htaccess` | Belum ada | ⬜ Perlu PWA shell minimal & kredensial Cartrack |

### 7.3 Klasifikasi Mendalam 20 Paket Pekerjaan (Sudah vs. Belum Dikerjakan)

| No | Tugas (20 Paket) | Batch | Konstruksi Kode & Gate | Status Operasional | Ringkasan Yang Sudah vs. Yang Belum |
|---:|---|---|---|---|---|
| 1 | **Integrasi GPS dan Cartrack** | B2 | ✅ Lulus | 🟡 **Sebagian (Data/Vendor Belum)** | **Sudah:** `GpsTrackingService`, `api/gps.php`, deduplikasi, out-of-order, retry queue, 5 status sinyal. **Belum:** `CARTRACK_API_URL`/`TOKEN`, `gps_device_mappings = 0`, `telematics_gps_logs = 0`. |
| 2 | **Penyempurnaan WO/JO Mekanik** | B4 + SOP 2027 | ✅ Lulus | 🟡 **Sebagian (UAT Lapangan)** | **Sudah:** 1.483 WO (631 multi-mekanik), target lock/revisi, lead, dropdown, 3 foto, verifikasi atasan, K3 gate `RFU`, penomoran `JO-PM/WELDING`. **Belum:** `wo_target_revisions = 0` di data nyata & UAT lapangan. |
| 3 | **Finalisasi Master Data Aset** | B0 | ✅ Lulus | 🟡 **Sebagian (Validasi Data)** | **Sudah:** 444 aset, 0 tanpa lambung, arsip terpisah. **Belum:** validasi **22 plat duplikat**, **59 aset aktif tanpa proyek**, & pembekuan daftar unit pilot oleh Equipment/Proyek. |
| 4 | **Filter Project Terpusat** | B1, B8 | ✅ Lulus | ✅ **Selesai Teknis** | **Sudah:** Filter proyek konsisten di Dashboard, Peta, Aset, WO, Biaya, Laporan, dan Ekspor (lulus `b1_qr_documents_filter_gate`). **Catatan:** kontrak ID proyek kanonik opsional bila proyek resmi dibakukan. |
| 5 | **Penyempurnaan Hak Akses dan Tampilan** | B8 | ✅ Lulus | 🟡 **Sebagian (Uji Fisik)** | **Sudah:** RBAC server/UI (39/39 security PASS), matriks 9 role, kartu jobdesc, CSS responsif. **Belum:** uji perangkat fisik Desktop/iPad/HP oleh perwakilan tiap role. |
| 6 | **WO Mekanik Mobile dan Offline** | B4 | ✅ Lulus | 🟡 **Sebagian (PWA & Uji HP)** | **Sudah:** UI **Tugas Saya (Offline)**, `localStorage` + antrean idempoten + resolusi konflik. **Belum:** `manifest.json` + `sw.js` (PWA offline penuh saat buka browser tanpa sinyal) & uji mode pesawat nyata (`wo_offline_mutations = 0`). |
| 7 | **Integrasi Gudang dan Pengadaan** | B5 | ✅ Lulus | 🟡 **Sebagian (Data/Pilot)** | **Sudah:** 1.681 part + UOM, alur 2 cabang + parsial + reversal + auto-reopen WO (15/15 PASS). **Belum:** bersihkan **4 item SPB tanpa `part_id`** & **95 duplikat nama part**; pilot transaksi nyata (`wo_stock_allocations = 0`, `purchase_orders = 0`). |
| 8 | **Monitoring Status Harian Unit** | B3 | ✅ Lulus | 🟡 **Sebagian (Rutinitas)** | **Sudah:** `DailyMonitorService`, wajib alasan nonaktif, missing report, rekap pagi; **75 baris** data nyata sudah masuk. **Belum:** penetapan jam cutoff pagi & rutinitas harian konsisten seluruh proyek. |
| 9 | **QR dan Detail Identitas Aset** | B1 | ✅ Lulus | 🟡 **Sebagian (Cetak Fisik)** | **Sudah:** Generator QR (`QRCode.js`), cetak label, halaman detail mobile + 3 tombol lapangan. **Belum:** cetak massal fisik & uji scan dari HP via alamat jaringan non-localhost. |
| 10 | **Dokumen dan Riwayat Unit** | B1, B7 | ✅ Lulus | 🟡 **Sebagian (Upload Fisik)** | **Sudah:** Skema & UI dokumen (STNK/KIR/SILO/BPKB/foto) + histori terpadu terproteksi RBAC. **Belum:** unggahan berkas fisik nyata (`asset_gallery_photos = 0`, baru 1 unit punya expiry). |
| 11 | **Peta dan Monitoring Lokasi Unit** | B2 | ✅ Lulus | 🟡 **Sebagian (Feed GPS)** | **Sudah:** Peta Leaflet, marker status, filter 5 status sinyal, modal follow-up tanpa GPS. **Belum:** 368/377 unit aktif masih tanpa GPS karena menunggu feed Cartrack live. |
| 12 | **Monitoring Biaya dan Pendapatan** | B7 | ✅ Lulus | 🟡 **Sebagian (Volume Ledger)** | **Sudah:** Panel dinamis (15/15 PASS), 219 transaksi pendapatan, LPJ bulanan, staging impor & sign-off. **Belum:** impor penuh **28.320 baris Cashout** Excel ke ledger (baru 65 transaksi). |
| 13 | **Dashboard Pimpinan** | B3, B8 | ✅ Lulus | 🟡 **Sebagian (Sign-Off PA)** | **Sudah:** View Monitor, daftar PA < 90%, Rekap Pimpinan, 8 warning aktif. **Belum:** sign-off rumus/penyebut PA resmi bersama Pimpinan & Equipment. |
| 14 | **Monitoring BBM dan Kebocoran** | B7 | ✅ Lulus | 🟡 **Sebagian (UAT Investigasi)** | **Sudah:** 262 `fuel_logs`, 7 `fuel_baseline_classes`, deteksi anomali & alur investigasi PIC. **Belum:** validasi angka baseline per medan & uji kasus investigasi nyata (`fuel_leak_investigations = 0`). |
| 15 | **Warning Unit Tidak Bergerak dan Overwork** | B3 | ✅ Lulus | 🟡 **Sebagian (Ambang & GPS)** | **Sudah:** Engine deteksi `NO_MOVEMENT`, `LONG_STANDBY`, `OVERWORK`, `GPS_LOST`, `LOW_PA` (8 warning aktif). **Belum:** kesepakatan ambang batas jam final & feed GPS live. |
| 16 | **Notifikasi dan Reminder Otomatis** | B6 + SOP 2027 | ✅ Lulus | 🟡 **Sebagian (Aktivasi Cron)** | **Sudah:** Scheduler H-3/H-1/H/terlambat, anti-duplikasi, routing 2027 (Samsul/Dany/Dheny/Guswan). **Belum:** seed `notification_rules` (`0` baris di DB aktif) & aktivasi cron produksi. |
| 17 | **Monitoring Pengadaan** | B5 | ✅ Lulus | 🟡 **Sebagian (Data Nyata)** | **Sudah:** Tabel aging, SLA > 2 hari configurable, follow-up reset aging ke 0 hari. **Belum:** transaksi pengadaan nyata (`procurement_tracking = 0`) & kesepakatan hari kalender vs hari kerja (Bu Widya). |
| 18 | **Finalisasi Laporan dan Ekspor** | B8 + SOP 2027 | ✅ Lulus | 🟡 **Sebagian (Acceptance)** | **Sudah:** XLSX native 3 sheet *Update Dump Truck*, Rekap Pimpinan/Unit, konsistensi layar = CSV (18/18 PASS), dual-logo print. **Belum:** sign-off final template XLSX Bu Widya & file PNG `assets/logo-equipment-departement.png`. |
| 19 | **Persiapan dan Pelaksanaan Go-Live** | B9 | ✅ Lulus | ⬜ **Belum Eksekusi Lapangan** | **Sudah:** Backup/restore drill 7/7 tabel cocok, SOP 9 role, skrip video mekanik, runbook rollback, `sync_to_laragon.ps1`. **Belum:** rekam video mekanik, pelatihan user, deployment Hostinger, pendampingan 2–5 Jan. |
| 20 | **Trial Pengguna dan Perbaikan** | B9 | ✅ Lulus | ⬜ **Belum Eksekusi Lapangan** | **Sudah:** Tracker `trial_run_logs`, retest defect, 8 `release_signoffs`, kalkulasi Go-Live Gate. **Belum:** eksekusi trial nyata lintas divisi (`trial_run_logs = 0`, sign-off `0/8 APPROVED`). |

### 7.4 Arah & Alur Batch Selanjutnya (Gelombang Penuntasan Pra-Go-Live: B10A → B10B → B10C)

Karena seluruh **fondasi kode 20 paket (B0–B9 + SOP WO 2027)** sudah lulus 12/12 gate test, arah pekerjaan selanjutnya difokuskan pada **penutupan gap teknis tersisa, pengisian data nyata, dan eksekusi Go-Live** dengan urutan 3 sub-batch berikut:

1. **Batch B10A — Hardening Teknis & Aktivasi Data Mandiri *(Dapat dikerjakan Tim IT langsung tanpa menunggu vendor)***
   - **PWA Offline Shell (`manifest.json` + `sw.js`):** agar halaman **Tugas Saya (Offline)** tetap dapat dibuka dari HP mekanik saat sinyal 0% di lapangan.
   - **Aktivasi Seed `notification_rules` & Cron Scheduler B6:** mengisi rule default 7 kategori (termasuk reminder PM H-3/H-1/H, pengadaan > 2 hari, WO terlambat, LHM 30 menit sebelum pulang) dan menjalankan uji *dry-run/apply* berkala.
   - **Pembersihan & Rekonsiliasi Data Operasional:** menautkan **4 item SPB tanpa `part_id`**, menyiapkan lembar kerja CSV pembersihan **95 duplikat nama part**, **22 plat duplikat**, dan **59 aset tanpa proyek** untuk konfirmasi cepat PIC.
   - **Impor Staging Penuh Buku Besar 28.320 Baris Cashout:** memasukkan seluruh baris `Equipment - Expenses & Report.xlsx` ke `finance_ledger_staging` dengan rekonsiliasi *control total* (`Rp20.757.421.479`) siap *sign-off* Keuangan.

2. **Batch B10B — Integrasi Live Vendor & Pengisian Data Klien *(Membutuhkan input PIC Equipment, Gudang, Finance & Vendor)***
   - Mengisi `CARTRACK_API_URL`, `CARTRACK_API_TOKEN`, dan mapping `gps_device_mappings` agar 368 aset tanpa GPS menerima koordinat & histori live.
   - Memasang file gambar resmi `assets/logo-equipment-departement.png` (SOP 2027).
   - Mengunggah sampel dokumen fisik unit (`BPKB/STNK/KIR/SILO/foto`) beserta tanggal kedaluwarsa untuk mengaktifkan reminder dokumen.
   - Mengonfirmasi parameter bisnis final: cutoff pagi, rumus PA, ambang warning, SLA 2 hari, dan *acceptance* XLSX *Update Dump Truck* bersama Bu Widya.

3. **Batch B10C — Eksekusi Trial Lintas Divisi, Video/Pelatihan & Go-Live 1 Januari 2027 *(Gate Penutup B9/B10)***
   - Menjalankan trial nyata 3 alur wajib (`FLOW_1` QR→Status→Warning→Monitor, `FLOW_2` WO Multi-Mekanik→Offline HP→Verifikasi, `FLOW_3` WO→Gudang/SPB→PO→Biaya/Rekap) + `FLOW_4` (GPS/PM/BBM) pada Desktop, iPad, dan HP, serta mencatat seluruh hasil/defect/retest di `trial_run_logs`.
   - Merekam video panduan mekanik (3–5 menit) dan mengadakan pelatihan singkat per role memakai `panduan/SOP_RINGKAS_PER_ROLE_DAN_GOLIVE_B9.md`.
   - Menutup seluruh defect `CRITICAL`/`HIGH`, mengumpulkan **8/8 `APPROVED`** pada `release_signoffs`, menjalankan `scripts/b9_backup_restore_drill.ps1`, lalu melakukan deployment final produksi Hostinger & pendampingan 2–5 Januari 2027.

### 7.5 Hasil Eksekusi B10A, B10B & B10C (24 Desember 2026)

- **B10A — Selesai & Terverifikasi:**
  - [x] **PWA Offline Shell** terpasang: `manifest.json`, `sw.js`, serta link manifest & registrasi Service Worker di `dashboard.view.php`.
  - [x] **Seed `notification_rules`** (`scripts/migrate_b10a_notification_rules_seed.sql` + terdaftar di `sync_to_laragon.ps1`): **23 aturan aktif** mencakup seluruh 7 kategori (`AVAILABILITY`, `MAINTENANCE`, `PREVENTIVE`, `PROCUREMENT`, `GPS`, `FUEL`, `PRODUCTIVITY`, `DOCUMENT` + pengingat LHM 30 menit).
  - [x] **Rekonsiliasi & Paket Pembersihan Data** (`scripts/b10a_reconcile_and_export_cleanup.php`): 1 item SPB otomatis tertaut ke master part (tersisa 3 item ambigu), dan 4 file CSV kerja dibuat di `panduan/cleanup_b10/` (`cleanup_22_plat_duplikat.csv`, `cleanup_59_aset_tanpa_proyek.csv`, `cleanup_95_duplikat_nama_part.csv`, `cleanup_spb_unlinked_items.csv`).
  - [x] **Staging Penuh Buku Besar Cashout** (`scripts/b10a_stage_cashout_ledger.php`, 25 Des 2026): **22.312 baris** dari sheet `Main` (`Equipment - Expenses & Report.xlsx`, SHA-256 `fc63db7ffda0...`) ter-staging ke `finance_ledger_batches` (`LEDGER-MAIN-FC63DB7FFDA0`, `status=STAGED`) & `finance_ledger_staging` dengan **Control Diff = 0** (`Source Total Rp35.343.510.070,62 = Valid Rp366.969.652,40 [460 baris] + Exception Rp34.976.540.418,22 [21.852 baris]`) serta lulus uji idempotensi (`IDEMPOTENT_SKIP`).
  - [x] **Evaluasi Live Scheduler Notifikasi B6** (`NotificationSchedulerService::runScheduler`, 25 Des 2026): mendeteksi **40 kandidat** event pada data operasional nyata (`created=1`, `deduplicated=39` — anti-notifikasi ganda terverifikasi).
- **B10B — Tooling & Template Siap, Menunggu Input Vendor/Klien:**
  - [x] **Template Onboarding Vendor/Klien** (`scripts/b10b_vendor_readiness_check.php`): `panduan/cleanup_b10/TEMPLATE_MAPPING_GPS_CARTRACK_B10B.csv` (368 unit aktif) & `panduan/cleanup_b10/TEMPLATE_DOKUMEN_LEGAL_UNIT_B10B.csv` (376 unit aktif).
  - [ ] **Status Blocker Eksternal:** `CARTRACK_API_URL` (`PENDING_VENDOR`), `CARTRACK_API_TOKEN` (`PENDING_VENDOR`), dan `assets/logo-equipment-departement.png` (`PENDING_CLIENT_ASSET`).
- **B10C — Kesiapan Teknis & Backup Drill Lulus, Menunggu Trial Lapangan & Sign-Off:**
  - [x] **Gate Test B10** (`tests/b10_pre_golive_gate.php`): **19/19 PASS**; `scripts/validate_dashboard_html.php` bersih; `tests/security_static.php` **39/39 PASS**.
  - [x] **Backup & Restore Drill Terbaru (24 Des 2026):** **LULUS (`B9_BACKUP_RESTORE_DRILL_PASSED`)** — `71.242,66 KB`, SHA-256 `81FF0B77F09A4D1A500EF3230FB394FE2D959273E2EAB617AF9C213C880C53C9`, **7/7 tabel inti cocok 100%** (`users=53`, `assets=444`, `work_orders=1483`, `parts=1681`, `purchase_requests=6`, `purchase_orders=0`, `asset_cost_transactions=65`).
  - [ ] **Penutup Operasional:** Eksekusi trial lapangan lintas divisi (`trial_run_logs`), rekam video panduan mekanik, pelatihan pengguna, pengumpulan **8/8 `APPROVED`** di `release_signoffs`, dan deployment produksi Hostinger.
