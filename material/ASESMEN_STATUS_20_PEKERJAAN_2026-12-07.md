# Asesmen Status Implementasi 20 Paket Pekerjaan & Kebutuhan Data

> **Tanggal asesmen:** 7 Desember 2026  
> **Proyek:** ServicePlan-BRA / FleetMonitor  
> **Dokumen referensi:**
> - [`ASESMEN_STATUS_IMPLEMENTASI_NOTULENSI_2026-12-04.md`](ASESMEN_STATUS_IMPLEMENTASI_NOTULENSI_2026-12-04.md)
> - [`BATCH_IMPLEMENTATION_PLAN_PENUNTASAN_NOTULENSI_2026-12-04.md`](BATCH_IMPLEMENTATION_PLAN_PENUNTASAN_NOTULENSI_2026-12-04.md)
> **Basis verifikasi:** Kode aplikasi aktif (`dashboard.view.php`, `scripts/dashboard.js`, `api/`), skrip sinkronisasi (`scripts/sync_to_laragon.ps1`), serta database MySQL Laragon aktif (`u646470441_ServicePlanBRA`) per 7 Desember 2026.  
> **Kategori tahapan:** `BELUM MULAI` · `PROSES` · `SELESAI` *(fitur yang sudah dibangun di kode/UI/skema namun masih memerlukan data operasional nyata, integrasi eksternal, atau UAT/sign-off tetap diklasifikasikan sebagai `PROSES` dengan catatan).*

---

## 1. Ringkasan Progres Aktual (4 Des → 7 Des 2026)

Dibandingkan baseline 4 Desember 2026, sebagian besar fondasi kode, API, UI, dan paritas master data **Batch B1–B9** sudah masuk dan tersinkron ke database Laragon aktif:

| Indikator Database | Baseline 4 Des 2026 | Kondisi Aktual 7 Des 2026 | Keterangan |
|---|---:|---:|---|
| Master Aset (`assets`) | 342 | **437** | Normalisasi Samsul sudah terpasang di `sync_to_laragon.ps1` |
| Aset tanpa Nomor Lambung | 221 | **0** | Seluruh aset aktif sudah memiliki nomor lambung |
| Master Part (`parts`) | 721 | **1.681** | Migrasi Dany/Fadly sudah terpasang |
| Part terklasifikasi (`part_group`) | 0 | **1.681** | 100% terklasifikasi |
| Part memiliki UOM (`base_uom`) | 0 | **1.681** | 100% memiliki konfigurasi UOM |
| Absensi/Lembur (`employee_attendance_monthly`) | 27 | **160** | Batch lanjutan sudah masuk |
| Work Order (`work_orders`) | - | **1.247** | Data operasional WO aktif |
| Preventive Maintenance (`pm_plans`) | - | **113** | Data rencana PM aktif |
| Fuel Logs (`fuel_logs` / `fuel_baseline_classes`) | - | **262 / 7** | Log BBM dan 7 kelas baseline tersedia |

**Modul/API baru yang sudah dibangun di codebase:**
- `api/gps.php`, `api/daily_monitor.php`, `api/mechanic_tasks.php`, `api/warehouse_procurement.php`, `api/procurement_monitoring.php`, `api/notification_scheduler.php`, `api/finance_fuel.php`, `api/asset_files.php`, `api/unit_properties.php`, `api/executive_reports.php`, dan `api/trial_readiness.php`.

**Gap utama saat ini bukan lagi kekosongan kode**, melainkan **kekosongan data transaksi operasional nyata, kredensial integrasi live, dan UAT/sign-off** pada tabel-tabel baru yang masih bernilai `0` baris:
- `gps_device_mappings` (`0`), `telematics_gps_logs` (`0`)
- `daily_unit_statuses` (`0`), `fleet_warnings` (`0`)
- `wo_target_revisions` (`0`), `wo_offline_mutations` (`0`), `wo_stock_allocations` (`0`)
- `purchase_orders` (`0`), `procurement_tracking` (`0`), `purchase_requests` (`2`)
- `notification_rules` (`0`), `notification_events` (`0`)
- `asset_revenue_transactions` (`0`), `finance_ledger_staging` (`0`), `asset_cost_transactions` (`65` dari target `28.320`)
- `fuel_leak_investigations` (`0`), `pm_forecast_adjustments` (`0`)
- `trial_run_logs` (`0`), `release_signoffs` (`0`)

---

## 2. Status Tahapan Pekerjaan (Poin 1–20)

| No | Tugas | Tahapan | Catatan & Kondisi Aktual |
|---:|---|---|---|
| 1 | **Integrasi GPS dan Cartrack** | `PROSES` | `api/gps.php` serta tabel `gps_device_mappings`, `telematics_gps_logs`, `gps_sync_state`, dan `gps_retry_queue` sudah ada. **Catatan:** `gps_device_mappings = 0` dan `telematics_gps_logs = 0`; belum ada kredensial API Cartrack live dan mapping IMEI/device ID ke aset. |
| 2 | **Penyempurnaan WO/JO Mekanik** | `PROSES` | `work_orders` (1.247 data), `work_order_timeline`, `wo_time_logs`, dan tabel `wo_target_revisions` sudah tersedia. **Catatan:** `wo_target_revisions = 0`; pilot transaksi nyata multi-mekanik, penguncian/revisi target selesai, serta input progres + foto dari mekanik lapangan belum teruji UAT. |
| 3 | **Finalisasi Master Data Aset** | `SELESAI` | 437 aset di `assets` sudah dinormalisasi (`migrate_normalize_assets_samsul.php` sudah masuk `sync_to_laragon.ps1`), **0** nomor lambung kosong, serta `v_active_assets` dan `v_archived_assets` aktif. *(Tetap perlu validasi berkala apabila ada penambahan/mutasi unit baru).* |
| 4 | **Filter Project Terpusat** | `SELESAI` | `v_fleet_project_summary` serta filter site/project lintas Dashboard, Peta, Master Asset, WO, Biaya, dan Ekspor sudah tersedia dan terhubung ke master lokasi. |
| 5 | **Penyempurnaan Hak Akses dan Tampilan** | `PROSES` | RBAC 10 role × 16 modul (`roles`, `permissions`, `role_permissions`), `api/security.php`, penyeragaman UI seluruh menu, dan responsive mobile CSS sudah ada. **Catatan:** Uji akses langsung API per role di lapangan serta penyesuaian dashboard khusus jobdesc pimpinan/Dheny belum melewati UAT final. |
| 6 | **WO Mekanik Mobile dan Offline** | `PROSES` | Tombol **Tugas Saya (Offline)** (`#btnMechanicMyTasks`), `api/mechanic_tasks.php`, antrean `wo_offline_mutations`, dan `syncMechanicOfflineQueue()` sudah dibangun di UI/backend. **Catatan:** `wo_offline_mutations = 0`; belum diuji di HP mekanik pada kondisi offline-online + antrean foto nyata. |
| 7 | **Integrasi Gudang dan Pengadaan** | `PROSES` | 1.681 master part + UOM sudah masuk ke `parts`, serta `api/warehouse_procurement.php`, `api/spb_workflow.php`, dan `wo_stock_allocations` sudah ada. **Catatan:** `wo_stock_allocations = 0`, `purchase_requests = 2`, `purchase_orders = 0`; alur nyata WO → cek stok → SPB → PO → penerimaan → WO belum dibuktikan pada transaksi operasional. |
| 8 | **Monitoring Status Harian Unit** | `PROSES` | UI (`Catat Status Harian`), `api/daily_monitor.php`, dan tabel `daily_unit_statuses` sudah ada. **Catatan:** `daily_unit_statuses = 0`; belum ada input rutin harian/rekap pagi nyata dari operasional. |
| 9 | **QR dan Detail Identitas Aset** | `PROSES` | Library `scripts/vendor/qrcode-1.0.0.min.js`, tombol **Label QR** (`#propPrintQr`), dan properti unit (`api/unit_properties.php`) sudah ada. **Catatan:** Pencetakan label QR massal dan uji scan QR di lapangan untuk 3 tombol aksi lapangan pada HP belum dilaksanakan. |
| 10 | **Dokumen dan Riwayat Unit** | `PROSES` | `api/asset_files.php`, `asset_gallery_photos`, `asset_hull_history`, `asset_movements`, `asset_service_history`, dan URL dokumen (`STNK/KIR/SILO/BPKB`) sudah ada di skema/UI. **Catatan:** Kelengkapan unggahan dokumen fisik (`BPKB/STNK/KIR/SILO/manual/foto`) per unit dari tim operasional masih belum lengkap. |
| 11 | **Peta dan Monitoring Lokasi Unit** | `PROSES` | Live Map Leaflet, marker status, daftar aset tanpa GPS (`Follow-up Tanpa GPS`), dan update lokasi sudah berjalan di Dashboard. **Catatan:** Karena feed GPS/Cartrack live masih `0` (`telematics_gps_logs = 0`), sebagian besar unit masih tampil sebagai *Tanpa GPS* / estimasi lokasi. |
| 12 | **Monitoring Biaya dan Pendapatan** | `PROSES` | Panel valuasi (admin-only), `cost_financial_monthly` (LPJ 2026), dan `finance_ledger_staging` sudah dibangun. **Catatan:** `asset_cost_transactions` baru 65 baris (target Cashout Excel **28.320 baris** / Rp20.757.421.479 belum diimpor penuh ke staging), `asset_revenue_transactions = 0` (data pendapatan per unit belum ada), dan beberapa panel Laba-Rugi/vendor masih bertumpu pada data parsial/statis. |
| 13 | **Dashboard Pimpinan** | `PROSES` | Executive Dashboard, rekap aktif/standby/breakdown, Produktivitas PA/UA/MTBF/MTTR (`api/productivity.php`), dan daftar PA sudah tampil. **Catatan:** Sinkronisasi angka PA/KPI berbasis jam GPS/LHO penuh dan sign-off tampilan khusus pimpinan masih menunggu kelengkapan data harian & UAT. |
| 14 | **Monitoring BBM dan Kebocoran** | `PROSES` | 262 `fuel_logs`, 7 `fuel_baseline_classes`, modal **Baseline & Investigasi BBM** (`api/finance_fuel.php`), dan deteksi anomali LPH sudah aktif. **Catatan:** `fuel_leak_investigations = 0`; validasi baseline per kondisi medan oleh tim operasional dan alur investigasi kebocoran nyata belum di-UAT. |
| 15 | **Warning Unit Tidak Bergerak dan Overwork** | `PROSES` | Tombol **Evaluasi Warning**, tabel `fleet_warnings`, dan `fleet_warning_audits` sudah dibangun. **Catatan:** `fleet_warnings = 0` karena bergantung pada data `telematics_gps_logs` (Poin 1) dan `daily_unit_statuses` (Poin 8) yang masih kosong. |
| 16 | **Notifikasi dan Reminder Otomatis** | `PROSES` | `api/notifications.php`, `api/notification_scheduler.php`, tabel `notification_rules`, `notification_events`, dan `notification_delivery_log` sudah ada, plus penerima RBAC tersinkron. **Catatan:** `notification_rules = 0` dan `notification_events = 0`; aturan reminder H-3/H-1, scheduler/cron otomatis, dan trigger anti-duplikasi belum diaktifkan dengan data nyata. |
| 17 | **Monitoring Pengadaan** | `PROSES` | `api/procurement_monitoring.php`, `procurement_tracking`, dan `procurement_followup_logs` sudah dibangun. **Catatan:** `procurement_tracking = 0` dan `purchase_orders = 0`; aging > 2 hari dan follow-up belum terisi data transaksi pengadaan nyata. |
| 18 | **Finalisasi Laporan dan Ekspor** | `PROSES` | Ekspor CSV lintas menu, `api/exports.php`, dan `api/executive_reports.php` sudah ada. **Catatan:** Generator **XLSX native** sesuai template final *"Update Dumptruck"* yang disetujui Widya (multi-sheet/styling/rumus) dan audit konsistensi 100% antara angka layar vs file ekspor masih perlu diselesaikan. |
| 19 | **Persiapan dan Pelaksanaan Go-Live** | `PROSES` | Skrip `scripts/sync_to_laragon.ps1 -PreserveDatabase` (backup/hash-verify/additive migration) dan panel **Trial & Go-Live** (`api/trial_readiness.php`, `release_signoffs`) sudah ada. **Catatan:** `release_signoffs = 0`; SOP 1 halaman per role, video panduan mekanik, deployment produksi, dan smoke test akhir belum rampung. |
| 20 | **Trial Pengguna dan Perbaikan** | `PROSES` | Infrastruktur pencatatan `trial_run_logs` dan UI Trial sudah disiapkan. **Catatan:** `trial_run_logs = 0`; pilot lapangan lintas divisi (mekanik, planner, gudang, finance, pimpinan), pencatatan defect transaksi nyata, dan retest belum dijalankan. |

**Rekapitulasi:** `2 SELESAI` (Poin 3, 4) · `18 PROSES` (Poin 1, 2, 5–20) · `0 BELUM MULAI`.

---

## 3. Uraian Bagian yang Belum Tuntas

1. **Integrasi Eksternal & Otomasi Data Live:**
   - Koneksi API **Cartrack** belum menyuplai koordinat/histori perjalanan nyata ke `telematics_gps_logs`, sehingga modul **Peta (Poin 11)** dan **Warning No-Movement/Overwork (Poin 15)** belum mendapat input otomatis.
   - **Scheduler/Cron Notifikasi (Poin 16)** dan aturan `notification_rules` belum diaktifkan untuk memicu reminder H-3/H-1, WO terlambat, dan pengadaan > 2 hari.
2. **Volume Transaksi Keuangan & Pendapatan (Poin 12):**
   - Impor **28.320 baris Cashout** (`Rp20.757.421.479`) melalui `finance_ledger_staging` belum dieksekusi penuh dan direkonsiliasi ke `asset_cost_transactions` (baru 65 transaksi).
   - Data **pendapatan per unit** (`asset_revenue_transactions = 0`) belum ada, sehingga analisis perbandingan Biaya vs Pendapatan dan keputusan *repair/overhaul/sell* belum berbasis data aktual.
3. **Alur Operasional End-to-End & Data Lapangan (Poin 2, 6, 7, 8, 10, 14, 17):**
   - Belum ada transaksi pilot nyata yang menghubungkan **WO Multi-Mekanik → Cek Stok → SPB → PO → Penerimaan → Pemenuhan WO**, maupun realisasi **PM + Nomor JO + Penyesuaian Long Standby** (`pm_forecast_adjustments = 0`).
   - Input harian (`daily_unit_statuses = 0`), investigasi kebocoran BBM (`fuel_leak_investigations = 0`), dan unggahan dokumen fisik (`BPKB/STNK/KIR/SILO`) belum terisi.
4. **Output Final & Adopsi (Poin 5, 9, 18, 19, 20):**
   - Generator **XLSX native** format *"Update Dumptruck"* (menunggu konfirmasi template final Widya).
   - SOP singkat, video panduan mekanik, cetak/tempel **Label QR**, serta **UAT lintas role** (`trial_run_logs` & `release_signoffs`).

---

## 4. Data & Keputusan Klien yang Dibutuhkan

| Kebutuhan Data / Keputusan | Untuk Poin | PIC / Sumber |
|---|---|---|
| **Kredensial API Cartrack** (endpoint, token/key) + daftar **mapping Device ID / IMEI ↔ Kode Unit/Aset** | Poin 1, 11, 15 | Tim IT / Vendor Cartrack |
| **File Excel Cashout lengkap** (`Equipment - Expenses & Report.xlsx`, 28.320 baris) + aturan *natural key*, duplikasi, dan mapping kategori/unit | Poin 12 | Admin Keuangan |
| **Data Pendapatan / Billing / Rate Sewa per Unit & Project** (untuk `asset_revenue_transactions` & analisis *repair/overhaul/sell*) | Poin 12 | Admin Keuangan / Commercial |
| **Template XLSX final "Update Dumptruck"** (urutan kolom, nama sheet, rumus, kode warna status) | Poin 18 | Widya |
| **Daftar Mekanik Aktif per Regu/Shift** & penetapan Lead Mechanic vs Anggota | Poin 2, 5, 6 | Kepala Workshop / Planner |
| **Parameter PM DT-003** (meter terakhir, interval 1.500/1.800 KM, rata-rata KM harian, tanggal service terakhir) & ambang resmi **Long Standby / Breakdown** | Poin 2, 13, 16 | Samsul / Maintenance Planner |
| **Scan/File Dokumen Fisik Unit** (BPKB, STNK, KIR, SILO, Manual Book, Foto Unit) & validasi lokasi terkini | Poin 10 | Admin Aset / Dokumen |
| **Sampel 1–2 transaksi riil** alur `WO → SPB → PO → Penerimaan → Fulfilment` + **konfirmasi faktor kemasan cair** (Drum 200L/209L, Pail 20L) | Poin 7, 17 | Dany Agung / Admin Gudang & Pengadaan |
| **Baseline konsumsi BBM resmi per tipe unit/medan** + ambang batas deviasi investigasi kebocoran | Poin 14 | Tim Operasional / Fuelman |
| **Jadwal & PIC Pilot Lapangan / UAT per role** + persetujuan entity mana yang boleh *cancel langsung* vs *void/reversal* | Poin 5, 6, 8, 9, 19, 20 | Owner Aplikasi & Seluruh Kepala Divisi |


---

## 5. Evaluasi Notulensi & Backlog Dekomposisi Klien (`31 Oktober 2026`)

Mengacu pada [`DEKOMPOSISI_KEBUTUHAN_KLIEN_DAN_BACKLOG_IMPLEMENTASI_2026-10-31.md`](DEKOMPOSISI_KEBUTUHAN_KLIEN_DAN_BACKLOG_IMPLEMENTASI_2026-10-31.md), sebagian besar item backlog `BELUM` dan `SEBAGIAN` per 31 Oktober 2026 sudah naik status menjadi `SELESAI` atau `PROSES` (menunggu data nyata/UAT).

### 5.1 Item Backlog yang Sudah `SELESAI`

| ID | Modul | Kebutuhan | Bukti Aktual & Keterkaitan dengan 20 Pekerjaan |
|---|---|---|---|
| `KPI-01`, `KPI-02` | Dashboard KPI | Rincian PA/MA/UA/EU/MTBF/MTTR + formula & asal data | `core/KpiCalculator.php`, `api/kpi.php`, dan `tests/client_feedback_kpi_traceability.php` aktif. Terkait **Poin 13 (Dashboard Pimpinan)**. |
| `PEO-01`, `PEO-02` | People & KPI | Hapus `P. Martin` / `D3 Akuntansi`; tampilkan KPI Planner | Terverifikasi bersih di kode/DB dan `tests/client_feedback_people_kpi_objective.php`. |
| `COST-01` | Biaya | Valuasi aset khusus Administrator | Permission `asset_valuation.read`, proteksi `api/costs.php`, panel admin-only di `dashboard.view.php`, dan `tests/client_feedback_asset_valuation_rbac.php` aktif. Terkait **Poin 5 & Poin 12**. |
| `PROD-02` | Produktivitas | Backend produktivitas terhubung ke WO/LHO | `core/ProductivityCalculator.php` & `api/productivity.php` menghitung dari sumber WO/LHO/telematika. Terkait **Poin 13**. |
| `GOV-01`, `GOV-02`, `SPB-01` | Governance & SPB | Owner-cancel tanpa approval atasan, revisi bernomor tanpa data ganda, reject → revisi/batal | `core/InputRevision.php`, `core/SpbWorkflow.php`, `core/ReportVoidPolicy.php`, serta `tests/client_feedback_cancel_revision.php` aktif. Terkait **Poin 7**. |
| `PM-03`, `PM-05` | Preventive | Dokumentasi/JO realisasi PM & ekspor tracker PM | Kolom `jo_report_number`, upload dokumen, dan `Export Tracker` tersedia. |
| `PART-01`, `PART-03`, `PART-04` | Master Part & UI | Klasifikasi Genuine/Non-Genuine, group part, konversi UOM cair → liter, perbaikan grid/scroll | 1.681 part di tabel `parts` sudah 100% memiliki `part_group` & `base_uom`; `core/PartUnitConversion.php` & sticky grid CSS aktif. Terkait **Poin 7**. |
| `PM-06`, `DATA-01` | Master Aset | Normalisasi nama unit, nomor lambung, kategori `Mercy` → `Dump Truck` | 437 aset di `assets` memiliki **0** nomor lambung kosong (`migrate_normalize_assets_samsul.php` aktif di `sync_to_laragon.ps1`). Menopang **Poin 3 (Finalisasi Master Data Aset)**. |

### 5.2 Item Backlog yang Masih `PROSES` / Belum Tuntas & Keterkaitannya

| ID | Modul | Kebutuhan | Tahapan | Gap & Keterkaitan ke 20 Pekerjaan + Komponen Lain |
|---|---|---|---|---|
| `PEO-03` | People & KPI | Upload absensi & lembur mekanik | `PROSES` | `employee_attendance_monthly` sudah naik menjadi **160 baris**, namun upload file asli Mei–Oktober via UI tetap perlu UAT untuk validasi baris invalid/duplikat (**Poin 20**). |
| `PROD-01` | Produktivitas | Laporan otomatis *"Update Dumtruck 30.10.2026"* | `PROSES` | `core/DumpTruckExportService.php` & `core/XlsxWriter.php` sudah dibuat, namun format final sheet/kolom/warna **belum mendapat sign-off Widya** dan belum ada *golden-file test* (**Poin 18**). |
| `EXP-01` | Semua Modul | Ekspor konsisten di setiap menu | `PROSES` | `core/ExportService.php` & `api/exports.php` sudah ada, tetapi belum seluruh view operasional memakai 1 engine terpusat dan angka layar vs file ekspor Biaya/Produktivitas perlu rekonsiliasi penuh (**Poin 18**). |
| `SPB-02` | SPB | Aturan print setelah approval / draft ber-watermark | `PROSES` | `api/spb_print.php` sudah membedakan watermark draft vs resmi, namun konfirmasi akhir aturan bisnis oleh Widya masuk paket **Poin 19 & 20**. |
| `SPB-03`, `PART-02` | Logistik & Pengadaan | Linkage dua arah WO ↔ SPB ↔ SKU & aging `Part Belum Terpenuhi` | `PROSES` | `api/unfulfilled_parts.php`, `api/warehouse_procurement.php`, `api/procurement_monitoring.php` sudah dibangun, tetapi `wo_stock_allocations = 0`, `purchase_orders = 0`, `procurement_tracking = 0`. Bergantung pada **Poin 7 & Poin 17**. |
| `PM-01`, `PM-02`, `PM-04` | Preventive | Edit jadwal langsung, penggeseran tanggal *Long Standby*, generator bulan depan | `PROSES` | `core/PmForecast.php` & `pm_forecast_adjustments` sudah ada, tetapi `pm_forecast_adjustments = 0` dan parameter unit contoh `DT-003` / ambang *Long Standby* belum diuji operasional (**Poin 2, 13, 16, 20**). |
| `WO-01`, `WO-02`, `WO-03` | Work Order | Multi-mekanik, input harian mekanik lapangan, rekap harian WO | `PROSES` | `api/work_order_daily_recap.php`, `api/mechanic_tasks.php`, dan `wo_offline_mutations` sudah tersedia, namun transaksi nyata multi-PIC & pilot mekanik HP belum berjalan (**Poin 2, 6, 20**). |
| `DOC-01` | Adopsi | Video demo mekanik & SOP 1 halaman | `PROSES` | Naskah storyboard [`material/PANDUAN_VIDEO_DEMO_MEKANIK.md`](PANDUAN_VIDEO_DEMO_MEKANIK.md) dan [`PANDUAN_UAT_FEEDBACK_KLIEN_20261031.md`](../PANDUAN_UAT_FEEDBACK_KLIEN_20261031.md) sudah ada, namun **rekaman video aktual (`.mp4`)** dan SOP final belum tersedia (**Poin 19**). |
| `DATA-02` | Master Personel | Nonaktifkan mekanik keluar & tambah mekanik baru tanpa hapus histori WO | `PROSES` | Mekanisme status aktif/nonaktif ada, tetapi daftar mekanik aktif per regu/shift & penetapan Lead Mechanic belum difinalisasi klien (**Poin 2, 5, 6**). |
| `DATA-03` | Import | Manifest kontrol kelengkapan upload seluruh grid | `PROSES` | `part_import_staging` & `finance_ledger_staging` sudah ada, tetapi belum ada **komponen & halaman manifest terpusat** (`core/ImportReconciliation.php` / `import_batches`) lintas seluruh modul upload (**Poin 12, 19**). |

---

## 6. Evaluasi Pencocokan Modul Keuangan (`00_README_dan_Pencocokan_Fitur_Web.md`)

Mengacu pada [`LAPORAN-KEUANGAN/00_README_dan_Pencocokan_Fitur_Web.md`](LAPORAN-KEUANGAN/00_README_dan_Pencocokan_Fitur_Web.md), berikut evaluasi kesesuaian antara 26 sheet `Equipment - Expenses & Report.xlsx` dengan implementasi `#view-biaya` saat ini:

| Komponen Modul Biaya (`#view-biaya`) | Status Implementasi Web | Gap & Keterkaitan Komponen/Data |
|---|---|---|
| **1. KPI Strip & Budget vs Actual (`cost_financial_monthly`)** | `PROSES` | Angka Budget 2026 (`Rp 773,88 Jt/bln` / `Rp 9.286,52 Jt/thn`) dan YTD Jan–Okt 2026 sudah tampil di UI. **Gap:** Sinkronisasi otomatis terhadap revisi sheet `LPJ BULANAN` & `Monitoring Progress` perlu pipeline impor, bukan update SQL manual (**Poin 12**). |
| **2. Panel Alokasi LPJ & Grafik (`#costSummaryPanel`)** | `PROSES` | 12 kategori alokasi LPJ sudah tampil di UI, namun sebagian agregasi di `dashboard.view.php` masih mengandalkan array statis yang belum otomatis berubah ketika ledger baru diimpor (**Poin 12**). |
| **3. Tab Valuasi 7 Unit & Ranking 111 DT (`#costTabSecValuation`, `#costTabSecRekap`)** | `PROSES` | Panel valuasi admin-only dan tab Rekap sudah ada. **Gap:** Nilai repair kumulatif 7 unit perlu dipastikan sinkron dengan `Rank unit dt` s.d. Sep 2026 (`Rp 2.481.185.616`) dan ditautkan dinamis ke transaksi WO/Cashout (**Poin 12, 13**). |
| **4. Register PO & Buku Besar Cashout (`#costTabSecPo`, `asset_cost_transactions`)** | `PROSES` | Modal `openB7FinanceLedgerModal()` dan tabel `finance_ledger_staging` + `finance_ledger_batches` sudah dibangun. **Gap:** `asset_cost_transactions` baru berisi **65 baris** (`Rp 358,3 Jt`) dan `finance_ledger_staging = 0`; **28.320 baris Cashout (`Rp 20.757.421.479`)** belum diimpor penuh ke staging & direkonsiliasi (**Poin 12**). |
| **5. Monitoring Progress Laba-Rugi (`#costTabSecProgress`)** | `PROSES` | Tab khusus Laba-Rugi Operasional Proyek sudah tersedia di `dashboard.view.php`, namun tabel database `asset_revenue_transactions` masih **0 baris** sehingga perbandingan Pendapatan vs Biaya per unit/proyek masih statis/parsial (**Poin 12**). |
| **6. Kontrak Sewa Eksternal & Perbandingan Harga Vendor (`#costTabSecVendor`)** | `PROSES` | Tab komparasi harga vendor & data kontrak (`api/contracts.php`) sudah ada, tetapi belum terhubung dinamis ke modul **PO / Pengadaan (`Poin 7 & 17`)** untuk validasi harga saat membuat PO/SPB. |

---

## 7. Keterkaitan Komponen & File yang Masih Kurang untuk Dilengkapi Beriringan

Untuk menuntaskan **20 Pekerjaan** secara serempak dengan backlog **Dekomposisi Klien** dan **Laporan Keuangan**, berikut peta keterkaitan komponen serta file/data yang masih harus dilengkapi:

1. **Jalur Telematika & Warning (`Poin 1 → Poin 11 → Poin 15 → Poin 13`)**
   - **Sudah ada:** `api/gps.php`, `core/GpsTrackingService.php`, `api/daily_monitor.php`, `core/DailyMonitorService.php`, tabel `gps_device_mappings`, `telematics_gps_logs`, `daily_unit_statuses`, `fleet_warnings`.
   - **Yang masih kurang:** file/konfigurasi kredensial API Cartrack + data mapping IMEI ↔ aset (`gps_device_mappings`), scheduler/cron penarik GPS berkala, serta input rutin harian dari operator/admin ke `daily_unit_statuses`. Tanpa ini, Live Map hanya menampilkan estimasi dan *Warning No-Movement/Overwork* tetap kosong.

2. **Jalur WO Lapangan, Gudang, & Pengadaan (`Poin 2 → Poin 6 → Poin 7 → Poin 17 → Poin 16`)**
   - **Sudah ada:** `api/work_orders.php`, `api/mechanic_tasks.php`, `api/warehouse_procurement.php`, `api/procurement_monitoring.php`, `api/notification_scheduler.php`, `core/PartUnitConversion.php`, `core/SpbWorkflow.php`, serta 1.681 part terklasifikasi.
   - **Yang masih kurang:** pengisian rule di `notification_rules` + cron trigger untuk `api/notification_scheduler.php`, data transaksi pilot nyata (`wo_stock_allocations`, `purchase_requests`, `purchase_orders`, `procurement_tracking`), dan uji coba offline mobile (`wo_offline_mutations`) beserta antrean foto di perangkat mekanik.

3. **Jalur Keuangan, Pendapatan, & Manifest Impor (`Poin 12 + DATA-03`)**
   - **Sudah ada:** `api/costs.php`, `api/finance_fuel.php`, `core/CostLedger.php`, `core/FinanceFuelService.php`, `finance_ledger_staging`, `finance_ledger_batches`, tab `costTabSecProgress` & `costTabSecVendor`.
   - **Yang masih kurang:**
     - Komponen **kontrol kelengkapan impor terpusat** yang direkomendasikan di backlog (`core/ImportReconciliation.php` & tabel `import_batches` / `import_batch_errors`) untuk menggantikan pengecekan manual per modul;
     - Skrip/proses impor & rekonsiliasi **28.320 baris Cashout** (`Equipment - Expenses & Report.xlsx`) ke `finance_ledger_staging` → `asset_cost_transactions`;
     - Sumber data & pipeline **Pendapatan per Unit** ke `asset_revenue_transactions` agar panel `Monitoring Progress` dan analisis *repair/overhaul/sell* menjadi dinamis 100% dari DB.

4. **Jalur Pelaporan Final & Go-Live (`Poin 18 → Poin 9 → Poin 10 → Poin 19 → Poin 20`)**
   - **Sudah ada:** `core/DumpTruckExportService.php`, `core/XlsxWriter.php`, `core/ExportService.php`, `api/exports.php`, `api/trial_readiness.php`, `core/TrialReadinessService.php`, [`PANDUAN_UAT_FEEDBACK_KLIEN_20261031.md`](../PANDUAN_UAT_FEEDBACK_KLIEN_20261031.md), dan [`material/PANDUAN_VIDEO_DEMO_MEKANIK.md`](PANDUAN_VIDEO_DEMO_MEKANIK.md).
   - **Yang masih kurang:**
     - **Template XLSX final *"Update Dumptruck"*** yang disetujui Widya + *golden-file test* rekonsiliasi angka layar vs file XLSX;
     - **Rekaman video demo mekanik** (`.mp4`) + **SOP 1 halaman per role**;
     - Kelengkapan unggahan dokumen fisik (`BPKB/STNK/KIR/SILO`) ke `api/asset_files.php` dan pencetakan massal **Label QR**;
     - Eksekusi **UAT lintas role** dan pengisian bukti hasil ke `trial_run_logs` serta `release_signoffs`.
