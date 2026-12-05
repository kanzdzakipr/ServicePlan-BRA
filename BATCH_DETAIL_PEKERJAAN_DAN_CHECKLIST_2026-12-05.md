# Batch Detail Pekerjaan & Checklist Progres (Sudah / Belum Selesai)

**Tanggal Pembaruan:** Sabtu, 5 Desember 2026  
**Proyek:** ServicePlan-BRA / FleetMonitor  
**Dokumen Induk:**
- [NOTULENSI_TERINTEGRASI_DAN_DETAIL_PEKERJAAN_2026-12-05.md](NOTULENSI_TERINTEGRASI_DAN_DETAIL_PEKERJAAN_2026-12-05.md)
- [IMPLEMENTATION_PLAN_NOTULENSI_2026-12-04.md](IMPLEMENTATION_PLAN_NOTULENSI_2026-12-04.md)
- [panduan/HASIL_BATCH_0_NOTULENSI_2026-12-04.md](panduan/HASIL_BATCH_0_NOTULENSI_2026-12-04.md)
- [Detail Pekerjaan & Gantt Chart (Google Sheets)](https://docs.google.com/spreadsheets/d/1EN9_-Q41bwkYlWmUwKUhMLNXMAe6PwnAkJJgQyBSb64/edit?usp=sharing)

**Legenda Status:**
- `[x]` = **Sudah selesai** (terverifikasi pada kode aktif, automated test, atau staging database per 5 Des 2026)
- `[ ]` = **Belum selesai** (masih perlu implementasi, rekonsiliasi data, validasi klien/PIC, atau UAT)
- Status Batch/Paket: `✅ SELESAI` · `🟡 SEBAGIAN` · `⬜ BELUM` · `⏸️ MENUNGGU VALIDASI/UAT`

---

## 1. Ringkasan Eksekutif Status 10 Batch (B0–B9)

| Batch | Fokus Utama | Paket `DETAIL` | Bobot | Jadwal Gantt | Status Aktual (5 Des 2026) | Catatan Ringkas |
|---|---|---|---:|---|---|---|
| **B0** | Baseline, Rekonsiliasi DB & Master Data Aset | `#1` | 6% | Dev 19–23 Des *(Pra-trial 5–9 Des)* | `🟡 SEBAGIAN` *(Staging Lulus)* | Staging `serviceplan_bra_20261204` lulus rekonsiliasi; menunggu validasi unit pilot Equipment & cutover DB aktif. |
| **B1** | QR/Barcode, 3 Tombol Lapangan, Dokumen (BPKB) & Filter Proyek | `#2, #3 (awal), #5` | 8% | Dev 19–23 Des · Int 28–29 Des | `🟡 SEBAGIAN` | Upload foto/STNK/KIR/SILO & filter proyek parsial sudah ada; QR/barcode, 3 tombol lapangan, BPKB & *expiry reminder* belum dibuat. |
| **B2** | Integrasi GPS/Cartrack API & Peta Monitoring Unit | `#7 → #6` | 13% | Dev 19–25 Des · Int 25–28 Des | `🟡 SEBAGIAN` | Peta Leaflet & koordinat manual sudah ada; integrasi API Cartrack, histori perjalanan, GPS basi/pedalaman & daftar tanpa GPS belum. |
| **B3** | Rutinitas Pagi Status Harian, Warning Idle/Overwork & Dashboard PA < 90% | `#8 → #9, #4` | 13% | Dev 20–25 Des · Int 26–28 Des | `🟡 SEBAGIAN` | Rumus PA aktual (54,34% Sep 2026) & dashboard utama sudah live tanpa dummy; status harian, *missing report*, warning idle/overwork & View Monitor PA < 90% belum. |
| **B4** | WO/JO Mekanik (Foto & Lock Target), PM Forecast & Mobile Offline | `#10 → #11` | 17% | Dev 19–26 Des · Int 26–29 Des | `🟡 SEBAGIAN` | Multi-mekanik, timeline progres, rekap harian WO, PM Forecast & upload dokumen WO sudah ada; **lock target selesai**, dropdown standar, foto sebelum–sesudah, & **WO Mobile Offline** belum. |
| **B5** | Integrasi Gudang–SPB–PO & Monitoring Pengadaan SLA > 2 Hari | `#12 → #13` | 11% | Dev 20–27 Des · Int 26–29 Des | `🟡 SEBAGIAN` | Alur SPB, print watermark/resmi, approval PO, aging unfulfilled parts & UOM liter sudah ada di kode; cek stok→alokasi otomatis, part duplikat/tanpa nomor & **alert pengadaan > 2 hari (Bu Widya)** belum. |
| **B6** | Notifikasi 7 Kategori, Reminder PM H-3/H-1 & Eskalasi Deadline | `#14` | 4% | Dev 23–26 Des · Int 27–28 Des | `🟡 SEBAGIAN` | Infrastruktur `api/notifications.php` & RBAC audience sudah ada; scheduler **reminder PM H-3/H-1/Hari-H**, 7 kategori penuh & anti-notifikasi ganda belum. |
| **B7** | Biaya–Pendapatan, BBM/Kebocoran & Histori Unit | `#15, #16, #3 (akhir)` | 12% | Dev 21–26 Des · Int 27–29 Des | `🟡 SEBAGIAN` | `CostLedger`, budget/realisasi bulanan, valuasi admin-only & `fuel_logs` sudah ada; impor penuh 28.320 buku besar, panel dinamis, deteksi kebocoran/investigasi BBM & histori terpadu unit belum. |
| **B8** | Finalisasi Laporan/Ekspor (Update Dump Truck XLSX) & RBAC/Responsif | `#17, #18` | 6% | Dev 19–27 Des · Int 28–29 Des | `🟡 SEBAGIAN` | `ExportService`, RBAC server & sebagian ekspor CSV sudah ada; **XLSX Update Dump Truck final Widya**, ekspor Biaya CSV seragam & audit responsif iPad/HP belum tuntas. |
| **B9** | Trial Lintas Divisi, Perbaikan, Go-Live & Evaluasi | `#19 → #20` | 10% | Trial 19–31 Des · Go-Live 1 Jan · Eval 2–5 Jan | `⬜ BELUM` | Menunggu kesiapan modul pilot (target *readiness* 18 Des 2026). |
| | **TOTAL** | **20 Paket** | **100%** | **19 Des 2026 – 5 Jan 2027** | | **Fondasi kuat + B0 staging lulus; fitur operasional baru siap dieksekusi per batch.** |

---

## 2. Rincian Batch & Checklist Pekerjaan (Sudah vs. Belum Selesai)

---

### BATCH B0 — Baseline, Rekonsiliasi Database & Finalisasi Master Data Aset
> **Paket:** `DETAIL #1` (`GANCHART #3`) · **Bobot:** 6% · **Estimasi:** 4–6 hari · **Target:** 5–9 Des (pra-trial) / Dev 19–23 Des  
> **Dependensi:** — *(Fondasi seluruh sistem)* · **PIC:** Tim IT/DB, PIC Equipment, Admin Aset

#### A. Pekerjaan yang Sudah Selesai
- [x] Penggabungan & dump SQL bersih Hostinger + migrasi lokal (`scripts/u646470441_ServicePlanBRA.sql`, 0 `DEFINER`, kompatibel Laragon & Hostinger).
- [x] Pembuatan skrip rekonsiliasi B0 (`scripts/reconcile_laragon_b0.php`) dengan manifest SHA-256 dan marker idempoten `LOCAL_B0_RECONCILIATION_20261205`.
- [x] Uji backup & restore pada `serviceplan_bra_b0_restore_20261205` (checksum 7 tabel inti cocok 100%).
- [x] Rekonsiliasi staging `serviceplan_bra_20261204`: 437 aset, 1.681 master parts, 1.249 WO, 144 laporan, 16 akun lokal (termasuk resolusi ID `martin_planner`), 0 relasi anak yatim.
- [x] Optimasi performa backend & frontend untuk hosting Hostinger (lazy-load 3,9 MB aset berat, startup 2-fase, batching query `api/pm_plans.php`, cache `.htaccess`).

#### B. Pekerjaan yang Belum Selesai
- [ ] Validasi 22 kelompok nomor polisi/plat berulang pada aset aktif oleh **Tim PIC Equipment**.
- [ ] Konfirmasi assignment proyek untuk 119 aset tanpa proyek (termasuk 60 aset aktif) oleh **PIC Proyek**.
- [ ] Validasi PIC/operator untuk 252 aset yang belum memiliki PIC operasional pada master data.
- [ ] Konfirmasi klasifikasi arsip (67 penanda arsip) dan status unit terjual/duplikat oleh **PIC Equipment**.
- [ ] Penetapan & pembekuan (*freeze*) daftar ID aset pilot (dari 181 kandidat awal lengkap).
- [ ] HTTP smoke test pada staging + pengalihan (*cutover*) database aktif Laragon & Hostinger setelah validasi.
- [ ] Pembuatan tabel manifest impor terpusat (`import_batches`, `import_batch_errors`) untuk seluruh impor lanjutan agar kelengkapan grid teraudit.

---

### BATCH B1 — QR/Barcode, Akses 3 Tombol Lapangan, Dokumen Aset & Filter Proyek Terpusat
> **Paket:** `DETAIL #2` (3%), `#3 awal` (1,5%), `#5` (2%) · **Gantt:** `#9, #10, #4` · **Target:** 8–13 Des / Dev 19–23 Des  
> **Dependensi:** `B0 (#1)` · **PIC:** Tim IT, PIC Equipment, Admin Aset

#### A. Pekerjaan yang Sudah Selesai
- [x] Upload & penyimpanan foto aset, PDF manual, STNK, KIR, dan SILO melalui `api/asset_files.php` dengan validasi MIME & RBAC.
- [x] Halaman/modal properti unit (`scripts/unit-properties.js`, `api/unit_properties.php`) dan lokasi/site (`scripts/site-properties.js`).
- [x] Filter lokasi/proyek dasar pada Dashboard dan scope lokasi RBAC di server (`api_location_scope_clause`).

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #2 — Generator QR/Barcode & Label Cetak:** Generate QR/barcode unik per aset dengan tautan ID stabil (tahan perubahan nomor lambung) + cetak massal label QR.
- [ ] **Paket #2 — Halaman Detail Mobile & 3 Tombol Lapangan:** Tampilan ringan khusus lapangan berisi:
  1. Tombol **Lihat Identitas Aset** (kode, nama, tipe, plat, proyek),
  2. Tombol **Lihat Detail / Kondisi Aset** (status, PA, jadwal PM berikutnya, riwayat singkat),
  3. Tombol **Ubah / Laporkan Status Aset** (lapor aktif/tidak aktif/rusak cepat).
- [ ] **Paket #3 (Awal) — Ekspansi Dokumen Master Aset:** Tambahkan kategori dokumen **BPKB**, faktur pembelian, polis asuransi, sertifikat/perizinan, dan uji kelayakan pada `api/asset_files.php` & UI.
- [ ] **Paket #3 (Awal) — Metadata Kedaluwarsa Dokumen:** Tambahkan kolom `expiry_date` + status masa berlaku dokumen (STNK, KIR, SILO, Asuransi) sebagai sumber reminder B6.
- [ ] **Paket #5 — Filter Project Terpusat:** Seragamkan satu kontrak parameter `project_id` + periode di seluruh modul (Dashboard, Peta, Tabel Aset, WO, Biaya, Laporan, dan Ekspor) sesuai scope akun server.

---

### BATCH B2 — Integrasi GPS/Cartrack API & Peta Monitoring Lokasi Unit
> **Paket:** `DETAIL #7` (9%) → `#6` (4%) · **Gantt:** `#1, #11` · **Bobot:** 13% · **Target:** 8–17 Des / Dev 19–25 Des, Int 25–28 Des  
> **Dependensi:** `B0 (#1)`, `B1 (#5)` · **PIC:** Tim IT, PIC Equipment, Tim Proyek

#### A. Pekerjaan yang Sudah Selesai
- [x] Peta interaktif Leaflet pada Dashboard dengan marker klaster, filter status/lokasi/pencarian, dan *callout* aksi cepat unit.
- [x] Penyimpanan koordinat terakhir (`last_latitude`, `last_longitude`, `gps_updated_at`) pada tabel `assets` dan pembaruan lokasi manual via `api/assets.php`.
- [x] Integrasi data telematika KOMTRAX bulanan (`telematics_logs`) untuk perhitungan jam kerja & efisiensi BBM.

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #7 — Inventarisasi & Mapping Perangkat GPS:** Pemetaan `asset_id ↔ gps_device_id` (Cartrack/provider GPS) dan penandaan aset wajib pasang GPS (428 aset belum punya koordinat valid).
- [ ] **Paket #7 — Integrasi API Cartrack/GPS:** Pembuatan konektor/endpoint *ingest* API GPS (`api/gps_sync.php` / `core/GpsIntegration.php`) untuk posisi aktual, *event time* vs *received time*, dan histori perjalanan (*tracking*).
- [ ] **Paket #7 — Penanganan Sinyal Pedalaman & Data Terlambat:** Mekanisme deduplikasi, *retry*, penyimpanan *offline* / *delayed sync* (event lama tidak menimpa posisi terbaru), dan label jelas status `GPS Hilang Sinyal` / `Data Basi`.
- [ ] **Paket #6 — Peningkatan Peta Monitoring Lokasi:** Tampilkan warna marker status aktif/tidak aktif, waktu pergerakan terakhir, *polyline* riwayat perjalanan, filter GPS basi/rusak, dan tab khusus **Daftar Tindak Lanjut Aset Tanpa GPS**.

---

### BATCH B3 — Rutinitas Pagi Status Harian, Warning Idle/Overwork & Dashboard Pimpinan (PA < 90%)
> **Paket:** `DETAIL #8` (4%) → `#9` (4%), `#4` (5%) · **Gantt:** `#8, #15, #13` · **Bobot:** 13% · **Target:** 9–18 Des / Dev 20–25 Des, Int 26–28 Des  
> **Dependensi:** `B0 (#1)`, `B1 (#5)`, `B2 (#6, #7)` · **PIC:** Tim IT, PIC Equipment, Mas Cahya (Proyek), Pimpinan

#### A. Pekerjaan yang Sudah Selesai
- [x] Perbaikan rumus **Physical Availability (PA)** aktual berbasis data real MySQL (`core/ProductivityCalculator.php`, `api/kpi.php`) — menghapus angka dummy `57,13%` dan `standbySummary` statis; hasil aktual Sep 2026 = **54,34%** (72/72 test produktivitas PASS).
- [x] Dashboard operasional dasar (KPI total/ready/standby/breakdown/inspeksi, WO darurat, peta, tabel kategori, analitik eksekutif).
- [x] Audit fleet standby aktual berbasis database (`assets` — 51 unit standby lintas 12 lokasi & 6 kategori).

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #8 — Modul Status Harian Unit (Rutinitas Pagi):** Tabel & UI pencatatan harian seluruh unit (**Aktif** vs. **Tidak Aktif**), **wajib isi alasan tidak aktif** (*Standby*, *Breakdown*, *No-Job*, *Menunggu Part*, *Maintenance*), daftar *Missing Report* (unit belum dilaporkan hari ini), dan rekap pagi per proyek.
- [ ] **Paket #8 — Otomasi ke Daftar Maintenance:** Unit berstatus tidak aktif karena kerusakan otomatis memicu/terhubung ke daftar *maintenance* lengkap dengan kebutuhan perbaikan/part.
- [ ] **Paket #9 — Engine Warning Tidak Bergerak & Overwork (Masukan Mas Cahya):** Deteksi otomatis *no-movement* (durasi dapat dikonfigurasi), *standby* berkepanjangan, indikasi hilang sinyal/rusak, serta *overwork/overtime*; panel konfirmasi alasan & penutupan warning dengan *audit trail*.
- [ ] **Paket #4 — Dashboard Pimpinan (*View Monitor*):** Tampilan khusus pimpinan berisi rekap aktif/tidak aktif + alasan, posisi aktual, PA & produktivitas **per unit**, daftar khusus **unit PA < 90%** (klasifikasi penyebab: sering rusak vs. no-job), daftar WO/pengadaan lewat *deadline*, serta rekomendasi keputusan **perbaiki / overhaul / jual**.

---

### BATCH B4 — Penyempurnaan WO/JO Mekanik, PM Forecast & WO Mobile Offline
> **Paket:** `DETAIL #10` (9%) → `#11` (8%) · **Gantt:** `#2, #6` · **Bobot:** 17% · **Target:** 8–18 Des / Dev 19–26 Des, Int 26–29 Des  
> **Dependensi:** `B0 (#1)` · **PIC:** Tim IT, Maintenance, Planner, Mekanik

#### A. Pekerjaan yang Sudah Selesai
- [x] Modul Work Order CRUD (`api/work_orders.php`), dukungan multi-mekanik di backend (hingga 20 PIC), timeline progres (364+ WO), dan **Rekap Harian WO** (`api/work_order_daily_recap.php`, UI & CSV export).
- [x] Upload lampiran/dokumen dasar pada WO (`api/work_order_document.php`).
- [x] Engine **PM Forecast & Generator Idempoten** (`core/PmForecast.php`, `api/pm_plans.php` sudah dioptimasi batch query, `pm_forecast_adjustments`, 21/21 test PASS).
- [x] Pengaturan revisi/pembatalan input (*owner-cancel*) untuk WO.

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #10 — Penguncian (*Lock*) Target Selesai WO:** Target waktu selesai wajib diisi saat WO diajukan dan **otomatis terkunci** (tidak bisa diedit bebas); buat alur revisi target berotorisasi yang menyimpan aktor, alasan wajib, waktu, dan nilai sebelum/sesudah secara permanen.
- [ ] **Paket #10 — Dropdown Terstandar Penyebab & Tindakan:** Ubah input *Penyebab Kerusakan* dan *Hal yang Diperbaiki* menjadi dropdown master standar + opsi **Lainnya** dengan kolom keterangan wajib.
- [ ] **Paket #10 — Wajib Upload Foto Terstruktur (Sebelum, Selama, Sesudah):** Validasi foto per tahapan pekerjaan pada WO + alur verifikasi/persetujuan atasan sebelum WO ditutup (*Closed*).
- [ ] **Paket #10 — Penunjukan *Lead Mechanic* & Pilot Multi-Mekanik:** Tambahkan flag `is_lead` pada penugasan mekanik dan validasi operasional WO multi-mekanik nyata (saat ini 0 WO operasional memakai > 1 mekanik).
- [ ] **Paket #10 — Pilot PM DT-003 & Penyesuaian Long Standby:** Konfigurasi unit **DT-003** pada tabel PM (interval 1.500–1.800 KM) dan uji UAT penyesuaian *Long Standby* serta tautan JO realisasi PM.
- [ ] **Paket #11 — Antarmuka Mobile *"Tugas Saya"* Mekanik:** Tampilan khusus HP bagi mekanik untuk melihat daftar WO/PM aktif, update progres, isi penyebab/tindakan, dan unggah foto lapangan.
- [ ] **Paket #11 — Mode Offline & Sinkronisasi (PWA / Service Worker + IndexedDB):** Penyimpanan lokal draf WO/status/QR/antrean foto tanpa sinyal (area pedalaman), indikator *"Belum Tersinkron"*, sinkronisasi otomatis idempoten saat online, dan penanganan konflik edit.

---

### BATCH B5 — Integrasi Gudang–SPB–PO & Monitoring Pengadaan (SLA > 2 Hari)
> **Paket:** `DETAIL #12` (8%) → `#13` (3%) · **Gantt:** `#7, #17` · **Bobot:** 11% · **Target:** 10–18 Des / Dev 20–27 Des, Int 26–29 Des  
> **Dependensi:** `B4 (#10)` · **PIC:** Tim IT, Tim Gudang, Tim Pengadaan (Bu Widya), Maintenance

#### A. Pekerjaan yang Sudah Selesai
- [x] Alur workflow SPB (`api/spb_workflow.php`, `core/SpbWorkflow.php`), revisi/reject tanpa nomor ganda, dan cetak SPB dengan **watermark DRAFT / dokumen resmi** (`api/spb_print.php`, 21/21 test PASS).
- [x] Approval Purchase Order (`api/purchase_order_approval.php`, `core/PurchaseOrderApproval.php`).
- [x] Laporan *Unfulfilled Parts Aging* (`api/unfulfilled_parts.php`) dan engine konversi UOM cair ke liter (`core/PartUnitConversion.php`, Drum 200 L / 209 L / Pail 20 L).
- [x] Master parts 1.681 item (klasifikasi Genuine/Non-Genuine & grup filter sudah masuk staging B0).

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #12 — Alur 2 Cabang WO ↔ Gudang ↔ Pengadaan:**
  - Cabang 1 (Stok Ada): WO cek stok gudang → alokasi/pengeluaran barang → langsung serah ke mekanik.
  - Cabang 2 (Stok Kurang): WO otomatis memicu SPB → PO → Penerimaan Barang → Serah ke Mekanik → status WO otomatis kembali *In Progress* / siap dilanjutkan.
- [ ] **Paket #12 — Pembersihan Part Duplikat, Part Tanpa Nomor & UOM:** Rekonsiliasi item SPB dengan master SKU, audit part tanpa nomor/duplikat, dan validasi faktor konversi kemasan cair.
- [ ] **Paket #13 — Monitoring Pengadaan & SLA Stagnan > 2 Hari:**
  - Tampilkan tabel monitoring khusus berisi: tanggal pengajuan, PIC, barang, WO terkait, target selesai, status terakhir, **umur status (*aging*)**, ETA barang, dan alasan keterlambatan.
  - **Parameter SLA 2 Hari (dapat dikonfigurasi):** Tandai otomatis seluruh pengadaan yang tidak ada pembaruan status **> 2 hari** atau melewati *deadline*.
  - Area **Antrean Follow-Up Pimpinan (Bu Widya)** untuk mencatat tindak lanjut langsung dan mereset umur status saat ada *update* baru.

---

### BATCH B6 — Notifikasi 7 Kategori, Reminder PM Otomatis & Eskalasi Deadline
> **Paket:** `DETAIL #14` (`GANCHART #16`) · **Bobot:** 4% · **Estimasi:** 4–6 hari · **Target:** 10–18 Des / Dev 23–26 Des, Int 27–28 Des  
> **Dependensi:** `B3 (#9)`, `B4 (#10)`, `B5 (#12, #13)` · **PIC:** Tim IT, Manajemen, PIC Equipment

#### A. Pekerjaan yang Sudah Selesai
- [x] Infrastruktur notifikasi dasar (`api/notifications.php`) dan penyelarasan penerima berbasis RBAC (`core/NotificationAudience.php`).

#### B. Pekerjaan yang Belum Selesai
- [ ] **Reminder Preventive Maintenance Otomatis:** Scheduler/cron otomatis untuk **H-3**, **H-1**, **Hari-H**, dan **Terlambat** (memuat kode unit, lokasi/proyek, jenis service, HM/KM, mekanik, material) dikirim ke mekanik, PIC Equipment, PIC Proyek, dan pimpinan.
- [ ] **Pengelompokan 7 Kategori Notifikasi:** *Availability* (tidak aktif / PA < 90%), *Maintenance* (WO baru / target lewat / tanpa foto / belum verifikasi), *Preventive Maintenance*, *Pengadaan* (> 2 hari tanpa update / PO telat), *GPS* (mati / hilang sinyal / no-movement), *Fuel* (anomali / bocor), dan *Produktivitas* (standby lama / overwork).
- [ ] **Mekanisme Anti-Notifikasi Ganda (*Idempotent Dispatch*):** Kunci dedup per `(event_key, recipient_id, window)` agar cron berulang tidak mengirim spam, plus penutupan notifikasi otomatis saat kondisi sumber selesai.
- [ ] **Reminder Kedaluwarsa Dokumen Aset:** Peringatan otomatis menjelang masa habis STNK, KIR, SILO, dan polis asuransi.
- [ ] **Panel Alarm Kondisi Kritis / Push Notification:** Tampilan penanda kritis di dashboard (dan opsi kanal mobile/WhatsApp/push jika disepakati manajemen).

---

### BATCH B7 — Monitoring Biaya–Pendapatan, BBM/Kebocoran & Histori Terpadu Unit
> **Paket:** `DETAIL #15` (7%), `#16` (5%), `#3 akhir` (1,5%) · **Gantt:** `#12, #14, #10` · **Bobot:** 12% · **Target:** 10–18 Des / Dev 21–26 Des, Int 27–29 Des  
> **Dependensi:** `B0 (#1)`, `B4 (#10)`, `B5 (#12)`, `B2 (#7 opsional)` · **PIC:** Tim IT, Finance, Fuel PIC, PIC Equipment

#### A. Pekerjaan yang Sudah Selesai
- [x] Modul biaya & buku besar dasar (`core/CostLedger.php`, `api/costs.php`), budget resmi bulanan (`Rp773.876.683`) & realisasi Jan–Okt 2026 (`cost_financial_monthly`).
- [x] Valuasi aset dipindahkan ke modul Keuangan dan diproteksi khusus **Administrator** (`asset_valuation.read`).
- [x] Pencatatan `fuel_logs` (`api/fuel_logs.php`) dan tampilan dasar modul Fuel serta metrik idling/wasted fuel KOMTRAX.

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #15 — Impor & Rekonsiliasi Penuh Buku Besar (28.320 Transaksi):** Pipeline impor bertahap ke `asset_cost_transactions` dengan *control total* & *exception report* (saat ini baru 5 transaksi aktif lokal).
- [ ] **Paket #15 — Migrasi Panel Keuangan Statis ke Dinamis:** Pindahkan panel Laba-Rugi, sewa alat eksternal, ranking biaya per alat, dan perbandingan vendor dari array statis di `dashboard.view.php` menjadi query database.
- [ ] **Paket #15 — Analisis Biaya vs. Pendapatan (*Repair / Overhaul / Sell*):** Input/integrasi pendapatan per unit/proyek, penelusuran biaya ke WO & part sumber, dan kalkulasi rasio kelayakan unit.
- [ ] **Paket #16 — Validasi Fuel Log & Deteksi Kebocoran:** Validasi satuan & meter/HM, penetapan *baseline* konsumsi standar per kelas unit, deteksi penurunan mendadak/anomali konsumsi, dan alur investigasi temuan kebocoran oleh Fuel PIC.
- [ ] **Paket #3 (Akhir) — Integrasi Tab Histori Terpadu Unit:** Gabungkan riwayat lokasi/GPS, WO, PM, biaya, BBM, dan dokumen pada halaman detail & QR unit sesuai hak akses masing-masing role.

---

### BATCH B8 — Finalisasi Laporan/Ekspor & Penyempurnaan Hak Akses/Tampilan Responsif
> **Paket:** `DETAIL #17` (3%), `#18` (3%) · **Gantt:** `#18, #5` · **Bobot:** 6% · **Target:** 12–18 Des / Dev 19–27 Des, Int 28–29 Des  
> **Dependensi:** `B1–B7` · **PIC:** Tim IT, Pimpinan, Pemilik Laporan (Widya), Finance

#### A. Pekerjaan yang Sudah Selesai
- [x] Engine ekspor CSV aman anti-formula injection (`core/ExportService.php`, `api/exports.php`, UTF-8 BOM, pola nama file standar — 21/21 test PASS).
- [x] Integrasi data 13 laporan & 986 snapshot *Update Dump Truck* (19/19 test PASS).
- [x] RBAC server-side & UI (`scripts/rbac.js`, `api/security.php`, `tests/security_static.php` 39/39 PASS), penghapusan string personal P. Martin/D3 Akuntansi.

#### B. Pekerjaan yang Belum Selesai
- [ ] **Paket #17 — Generator XLSX *"Update Dump Truck"* Format Final Widya:** Buat ekspor XLSX otomatis bersumber dari data WO & status unit aktual sesuai urutan kolom, sheet, warna, dan legenda final dari Bu Widya.
- [ ] **Paket #17 — Standardisasi Ekspor & Konsistensi Angka:** Migrasikan ekspor Biaya (saat ini masih JSON) dan seluruh dataset operasional ke `core/ExportService.php`; verifikasi angka layar = angka file ekspor pada filter yang sama.
- [ ] **Paket #17 — Laporan Rekap Per Unit & Rekap Pimpinan:** Laporan ringkas siap cetak/unduh untuk evaluasi bulanan pimpinan.
- [ ] **Paket #18 — Matriks Akses Role Lengkap & Dashboard Jobdesc:** Finalisasi role khusus (Pimpinan, Equipment, Proyek, Lapangan, Mekanik, Gudang, Pengadaan, Finance, Admin) dan susunan kartu dashboard sesuai *job description*.
- [ ] **Paket #18 — Uji Responsif Desktop, iPad & HP:** Audit dan perbaikan tata letak seluruh alur kritis pada Desktop, iPad, serta HP (*portrait* & *landscape*).

---

### BATCH B9 — Trial Lintas Divisi, Perbaikan & Pelaksanaan Go-Live
> **Paket:** `DETAIL #19` (6%) → `#20` (4%) · **Gantt:** `#20, #19` · **Bobot:** 10% · **Target:** Trial 19–31 Des · **Go-Live 1 Jan 2027** · Evaluasi 2–5 Jan 2027  
> **Dependensi:** Seluruh modul siap trial; `#17, #18, #19` wajib lulus sebelum Go-Live · **PIC:** Seluruh Tim, Pimpinan & IT

#### A. Pekerjaan yang Sudah Selesai
- [x] Dokumentasi panduan uji dan automated test suite regresi (`tests/*.php`) serta skrip sinkronisasi non-destruktif (`scripts/sync_to_laragon.ps1 -PreserveDatabase`).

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

---

## 3. Checklist Keputusan / Input Klien yang Memblokir Batch (*Blocker Tracker*)

| No | Keputusan / Data yang Dibutuhkan | Pemilik Keputusan | Memblokir Batch | Status |
|---:|---|---|---|---|
| 1 | Validasi 22 plat duplikat, 119 proyek kosong, 252 PIC kosong, & penetapan daftar unit pilot | Tim PIC Equipment & Proyek | `B0 → B1` | `[ ] Belum` |
| 2 | Akses API Cartrack/GPS, daftar device ID per unit, & kesepakatan ambang "GPS basi" | PIC Equipment & Vendor GPS | `B2 → B3` | `[ ] Belum` |
| 3 | Penetapan parameter durasi *no-movement* (standby lama), batas *overwork*, & *cutoff* rekap pagi | Mas Cahya (Proyek) & Equipment | `B3 → B6` | `[ ] Belum` |
| 4 | Daftar baku dropdown *Penyebab Kerusakan* & *Tindakan Perbaikan*, serta daftar regu/lead mekanik | Tim Maintenance / Planner | `B4` | `[ ] Belum` |
| 5 | Parameter resmi unit **DT-003** (meter terakhir, interval 1.500/1.800 KM, tanggal service terakhir) | Planner / Equipment | `B4` | `[ ] Belum` |
| 6 | Aturan otorisasi pembukaan kunci (*unlock/revisi*) target selesai WO & definisi 2 hari SLA pengadaan (hari kalender vs. kerja) | Bu Widya / Manajemen | `B4, B5, B6` | `[ ] Belum` |
| 7 | Template XLSX final *"Update Dump Truck"* (kolom, sheet, warna, legenda) & validasi aturan print SPB | Bu Widya | `B8` | `[ ] Belum` |
| 8 | Daftar penerima & kanal (Web/Mobile/WA) untuk 7 kategori notifikasi dan *reminder* | Manajemen & PIC Equipment | `B6` | `[ ] Belum` |
| 9 | Data buku besar 28.320 transaksi + validasi angka *control total* & pendapatan per unit | Tim Finance | `B7` | `[ ] Belum` |
| 10 | Konfirmasi tanggal mulai trial (18/19 Des 2026) & pemberi *sign-off* Go-Live 1 Jan 2027 | Pimpinan & Seluruh PIC | `B9` | `[ ] Belum` |
