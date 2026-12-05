# Audit Menyeluruh Data Dummy, Data Belum Lengkap, & Daftar Kebutuhan Data Riil — ServicePlan-BRA

**Tanggal Audit:** 5 Desember 2026  
**Target Go-Live (sesuai Notulensi 4 Des 2026):** 1 Januari 2027 (Trial: ±18 Desember 2026)  
**Objek Pemeriksaan:**
1. **Database SQL:** `scripts/u646470441_ServicePlanBRA.sql` (21,46 MB · 77 tabel · 0 views)
2. **Backend PHP:** Seluruh 43 file di `api/*.php` dan 22 file di `core/*.php`
3. **Frontend & Data Statis:** `dashboard.view.php`, `dashboard.html`, `scripts/dashboard.js`, `scripts/site-properties.js`, `scripts/unit-properties.js`, `scripts/logistics_data.js`, `data.json`
4. **Referensi Bisnis Terbaru:** `NOTULENSI_RAPAT_2026-12-04.md`, `NOTULENSI_RAPAT_2026-12-05.md`, `TASK_TERBUKA_06112026.md`

---

## 1. Ringkasan Eksekutif Hasil Audit

Meskipun sebagian besar struktur database dan antarmuka 16 menu sudah terbangun, pemeriksaan mendalam terhadap isi baris SQL, kode PHP, dan skrip frontend menemukan **celah data yang sangat signifikan** menjelang *trial* dan *go-live*:

| Indikator Audit | Temuan Aktual | Dampak |
|---|---|---|
| **Total Tabel di SQL Dump** | **77 tabel** (0 views) | 1 view (`v_asset_latest_operational_snapshot`) yang dipakai `api/assets.php` **tidak ada di SQL dump** |
| **Tabel SQL Kosong (0 baris)** | **26 dari 77 tabel (33,8%)** | Modul Inspeksi P2H, Mutasi BAST, Pengiriman BAPE, Kalibrasi, Cutting Bit, Purchase Order (PO/PPB), GPS Tracking, dan Jam Kerja Mekanik (`wo_time_logs`) **kosong total di DB** |
| **Modul UI Tanpa Tabel SQL Sama Sekali** | **8 domain data** | Tangki/Sounding BBM, CAN-Bus Engine Telemetry, Oil Analysis (SOS Lab), Cashflow P&L & Leasing 11 Bank, Komparasi Harga Vendor, Rekap Sewa Eksternal, PM Kitting Master, Standard Job Rates |
| **Tabel SQL Berisi Data Dummy / Sintetis / QA** | **5 tabel tercemar** | `fuel_logs` (100% dummy 262 baris), `tire_inspections` (99,9% sintetis/baseline), `employee_attendance_monthly` (20 baris Jan 2026 fiktif), `users` (4 akun QA/dummy), `assets` (45 placeholder + 204 model auto-generated) |
| **Widget / Modul Frontend Masih Hardcoded JS/HTML** | **12+ blok utama** | 3 grafik Executive Dashboard (Status PO, Produktivitas Mekanik, Tren Biaya 2024–2025), 2 grafik Fuel Management, seluruh 7 tab Modul Biaya/Keuangan, P2H History fallback, Audit Log Settings, PIC/Radio Site |
| **Kesenjangan Periode Waktu (Time Gap)** | **Bolong Maret–Juni & Nov–Des 2026** | Work Order kosong Mar–Jun & Nov–Des 2026; Kontrak Sewa, Greasing, BHW Gudang, LHO hanya ada Januari 2026; Absensi kosong Feb–Mei & Nov–Des 2026 |
| **Kelengkapan Harga & Dokumen Master** | **99,3% harga part = Rp 0; 100% STNK/KIR kosong** | 1.669 dari 1.681 suku cadang tidak punya `unit_cost`; 370/370 aset aktif tidak punya expiry STNK/KIR dan 361/370 tidak punya koordinat GPS individual |

---

## 2. Kategori A — Data yang Masih Dummy, Sintetis, atau Sampah QA (Wajib Dibersihkan & Diganti)

Data di bawah ini **bukan data operasional riil** dan harus dibersihkan serta diganti dengan data lapangan yang sebenarnya sebelum *go-live*:

### A.1. Di Dalam Database SQL (`scripts/u646470441_ServicePlanBRA.sql`)

| No | Tabel SQL | Jumlah Baris Dummy | Bukti Temuan di SQL | Tindakan yang Diperlukan |
|---:|---|---:|---|---|
| 1 | `fuel_logs` | **262 / 262 (100%)** | Seluruh 262 baris memiliki tanggal yang sama persis (`2026-08-05`) dengan nama driver generik berulang (`Ahmad`, `Asep`, `Supriadi`) hasil seeder `api/seed_dummy.php` / `scripts/generate_fuel_logs.ps1`. | Hapus seluruh 262 baris dummy; ganti dengan log pengisian solar (flowmeter/LHO/nota BBM) riil per unit. |
| 2 | `tire_inspections` | **3.327 / 3.329 (99,9%)** | 1.221 baris (tgl `2026-08-07`) memakai nomor seri urut buatan (`MI-1200R24-100001`, `GY-1200R24-100002`, dst.); 2.108 baris lainnya adalah baseline auto-generated (`"Spesifikasi pabrik & baseline inspeksi..."`). Kolom `physical_condition`, `wear_pattern`, `recommended_action`, `status_level`, `inspected_by` **99,9% NULL**. Hanya 2 baris yang merupakan inspeksi user riil. | Ganti baseline buatan dengan hasil inspeksi ban fisik riil (tread depth mm, tekanan PSI, kondisi fisik, serial ban asli, nama inspektor). |
| 3 | `employee_attendance_monthly` | **20 / 27 baris periode `2026-01`** | Baris `att-2026-01-p008` s.d. `att-2026-01-p027` berisi nama fiktif (`Bambang Irawan`, `Eko Wahyudi`, `Budi Santoso`, `Rudi Hartono`, `Dimas Anggara`, dll.) dengan `user_id = NULL`, `period_start/end = NULL`, `source_file = NULL`, dan jam lembur menurun teratur (`64, 62, 59.5, ..., 14`). | Hapus 20 baris fiktif `att-2026-01-p*`; impor rekap absensi resmi Januari–Mei & Nov–Des 2026 dari HRD/Admin Yard. |
| 4 | `users` | **4 akun QA/Dummy + 4 akun generik** | Akun sampah QA/test: `#30 qa-finish-http-7465fb31-admin`, `#31 qa-finish-http-7465fb31-assessor`, `#32 qa-finish-http-7465fb31-managed`, `#87 test_inactive_dummy ("Inactive Personnel Dummy")`. Akun generik tanpa nama orang: `#5 mekanik`, `#9 welder`, `#12 safety`. Duplikat orang: `#3 maintenance_planner` & `#53 samsul_bahri` (keduanya Samsul Bahri). | Hapus 4 akun QA/dummy; petakan akun generik ke nama personel riil; konsolidasikan akun duplikat Samsul Bahri. |
| 5 | `assets` | **45 unit placeholder + 204 model generik** | 45 unit `INACTIVE` (`DT-00119` s.d. dst.) bertanda `DEMOBILISASI: Placeholder Dump Truck ex-PHR Contract Jan 2026`. Selain itu, **204 dari 437 aset (142 aset aktif)** memiliki `make_model` auto-generated/rusak (contoh: `'22/01/2026'`, `'DUMP TRUCK'`, `'Dump Truck Hino FM260JD / Mercedes Axor'`, `'Excavator Komatsu PC200-10M0 / CAT 320'`) sampai harus disupresi di `api/unit_properties.php:112-137`. | Verifikasi status 45 DT ex-PHR (arsip permanen atau lengkapi identitasnya); ganti seluruh 142 `make_model` generik pada aset aktif dengan merek & tipe eksak sesuai BPKB/faktur. |
| 6 | `operational_settings` | **1 artefak QA** | `cfg_sla_wo` masih mencatat `updated_by_user_id = 49, updated_by_name = "QA Finishing HTTP Admin"`. | Bersihkan jejak QA dan validasi ulang semua 13 parameter threshold bersama manajemen. |
| 7 | `locations` | **Koordinat dummy & nama duplikat** | `#849 Lahat Project` (Sumatera Selatan) memakai koordinat Duri Riau (`1.2854600, 101.2185700`) sama persis dengan `#12 Yard KM 12 Duri`, `#15 WUR EW Project`, `#847 Project RWI`, `#848 Project Matting Board`. Ada duplikat tanda baca: `Well Pad 2H-1010A` vs `Well Pad 2H-1010A/`, `Well Pad 4P48C` vs `Well Pad 4P-48C`, `Well Pad 4R41D.`. | Lengkapi koordinat GPS aktual tiap proyek (khususnya Lahat, RWI, Matting Board, Morowali/Bahodopi) & gabungkan nama lokasi duplikat. |
| 8 | `head_kpi_assessments` | **10 baris DRAFT + mojibake** | Hanya periode `2026-01` (Dany Agung), berstatus `DRAFT`, kolom `location_id`, `assessor_user_id`, `approved_by` NULL, dan karakter rusak `??? 90%`, `??? 24 jam`, `??? 30 Hari`. | Perbaiki teks simbol (`≥`, `≤`), lengkapi penilaian resmi Feb–Des 2026 untuk semua Head of Equipment (termasuk Dheny Meilisna). |

### A.2. Di Dalam Kode PHP & Frontend (`api/`, `dashboard.view.php`, `scripts/`)

| No | File & Baris | Nama Variabel / Komponen | Status Saat Ini |
|---:|---|---|---|
| 1 | `scripts/dashboard.js:29603-29795`, `30441`, `31129-31272` | **Executive Dashboard (3 Grafik + Tabel Mekanik)** | **100% HARDCODED!** Grafik *Logistics Order Status* (`Dipesan 12, Diproses 7, Kirim 8, Tiba 15, Tertunda 6`), *Produktivitas Mekanik* (`Apeng 182j, Maman 174j, Soleh 168j, Darmawan 156j, Regar 149j` vs `Target 176j`), dan *Monthly Cost Trend* (data lawas **Mei 2024 – Mei 2025**) tidak membaca database. `serviceBerkalaData`, `tireInspectionData`, `greaseStatusData` juga hardcoded fallback. |
| 2 | `dashboard.view.php:12761-12920` | **Fuel Management (2 Grafik Utama)** | **100% HARDCODED!** `renderFuelChart()` menampilkan 7 hari statis `21–27 Jul` (`1500..2450 L`) dan `renderFuelTopBoros()` menampilkan 4 unit statis (`EXC-210`, `DT-054`, `DZ-00002`, `GRD-535`). Kedua grafik mengabaikan data database `fuel_logs`. |
| 3 | `dashboard.view.php:12667, 12686, 4178` | **Fuel Tank Stock, Harga Solar, Default Fuelman** | `globalTanks = []` selalu kosong (tidak ada tabel/API tangki); harga solar hardcoded `12000` (konflik dengan `operational_settings` = `14500`); default input fuelman hardcoded `"Fuelman A"`. |
| 4 | `dashboard.view.php:1511-1572` | **Fuel Baseline Standards** | Tabel standar L/HM & Km/L (4 kategori alat) hardcoded di HTML, bukan dari master database, serta menampilkan label statis `"Subtotal Transaksi Cost Ledger PO: Rp 358.305.450 (65 transaksi)"`. |
| 5 | `dashboard.view.php:13317-13695` & `api/costs.php:86-108` | **Seluruh Modul Biaya & Valuasi (7 Tab)** | **100% HARDCODED di JS & PHP!** Mencakup: KPI strip Valuasi (`Rp 173.806.170.000`, `Rp 3.347 Jt`, `Rp 4.070 Jt`, `+Rp 611 Jt` di `api/costs.php:86-108`), `globalValuations` (7 unit), `globalDtEvaluasi` (4 DT), `globalDtRanking` (hanya 20 dari 111 DT!), `globalLpjReports` (12 bln), `global12Categories`, `globalProgressData` (P&L Agu–Okt 2026, 10 proyek, 11 lembaga leasing 3Th vs 5Th), `globalFleetRekap` (6 kelompok + 6 sewa eksternal), `globalVendorPrices` (17 harga ban & oli), `globalPos` (3 PO statis). |
| 6 | `scripts/dashboard.js:28516-28567` | **P2H Inspection History (`inspectionHistory`)** | **3 catatan P2H dummy** (`Budi Santoso`, `Rudi Hermawan`, `Ahmad Dahlan`, unit Dump Truck berlabel kategori `"Excavator"`). Aktif muncul karena tabel SQL `inspections` berisi **0 baris**. |
| 7 | `scripts/dashboard.js:19687-20402` | **PM Legacy Plans & Kitting (`legacyPmPlans`, `kitReferences`)** | Daftar referensi paket kitting PM (filter/oli per unit Januari) hardcoded di JS (`kitReferences`, termasuk item `"Dozer 06"` ber-ID `"Belum terpetakan"`). Belum ada tabel `pm_kit_items` di SQL. |
| 8 | `scripts/dashboard.js:23134-23520` | **People & KPI (`topLongestJobs`, `plannerCompetencyMatrix`, `attendanceOvertimeLeaderboard`, `splJulyData`)** | Tabel *Top 10 Longest Jobs* (Feb 2026), *Attendance Jan 2026*, *SPL 23 Juli 2026*, dan fallback *Planner Competency Matrix* masih hardcoded di JS. |
| 9 | `scripts/dashboard.js:32357-32474` | **Mock Notifications (`initialNotifications`)** | Berisi 5 notifikasi dummy (nama fiktif/developer seperti `Kanz Dzakipr`, `Brian Nugraha`, `Heri Setiawan`, `Agus Sudradjat`). |
| 10 | `dashboard.view.php:2651-2787` | **Settings (Lokasi, Standard Rates, Audit Trail)** | Card lokasi statis (`Ahmad Dahlan`, 14 Unit), *Standard Outsource Job Rates* (`Rp 150.000/Jam`, `Rp 45 Jt/Unit`, `Rp 8,5 Jt/Set`) hardcoded, dan **Audit Trail Log** berisi 3 baris dummy dengan username GitHub developer (`briannugraha`, `seagrass489-cell`, tanggal `29/07`). |
| 11 | `scripts/site-properties.js:21-178, 255` | **Master Site Properties & Fallback Demo Units** | Nomor telepon kantor disamarkan (`(0761) 8521xx`, `(0711) 4120xx`, `(061) 4567xx`, `(024) 8412xx`), kanal radio VHF fiktif (`CH 01 156.050 MHz`), PIC generik (`Foreman B`, `Branch Head Palembang`), dan fallback mengambil **8 unit acak** (`allAssets.slice(0, 8)`) jika suatu site belum punya unit! |
| 12 | `api/init.php:8-13` & `dashboard.view.php:8277` & `scripts/logistics_data.js` | **Legacy Static Fallback Files (`data.json`, `logistics_data.js`)** | `api/init.php` masih memuat `data.json` (snapshot lama 416 aset, 364 WO, 8 bulan cost) sebagai basis payload; `scripts/logistics_data.js` (2,6 MB, snapshot `2026-08-01`) masih dipakai fallback tab logistik (terutama tab oli & barang bekas). |
| 13 | `api/seed_dummy.php` & `dashboard.view.php:16027` | **Endpoint Seeder & Hardcoded Asset Fallback** | `api/seed_dummy.php` masih ada di codebase (diblokir di prod, aktif di local). Di `dashboard.view.php:16027` masih ada `window.activeAssetId || 'DT-00049'`. |

---

## 3. Kategori B — Data yang Tidak Ada Sama Sekali di SQL / PHP

### B.1. 26 Tabel SQL yang Sudah Dibuat Tetapi Masih Kosong (0 Baris)

#### Kelompok 1 — Tabel Operasional Utama (Prioritas Tinggi untuk Diisi Data Riil)

| No | Nama Tabel SQL | Modul Terkait | Dampak Jika Tetap Kosong | Data Riil yang Dibutuhkan |
|---:|---|---|---|---|
| 1 | `inspections` | Inspeksi & P2H | Menu P2H kosong / jatuh ke data dummy `Budi Santoso` di JS. | Catatan hasil P2H harian (unit, tanggal, operator/inspektor, HM/KM, PASS/WARNING/FAIL, temuan). |
| 2 | `purchase_orders` & `purchase_order_items` | Pengadaan (PO/PPB) & Approval Inbox | Alur Gudang → SPB → PO/PPB terputus; SLA 2 hari pengadaan & Approval PO kosong. | Data PO/PPB aktif & historis 2026 (nomor PPB, nomor SPB, vendor, item part, qty, harga satuan, tanggal pesan, ETA, status). |
| 3 | `procurement_monitoring_logs` | Monitoring Pengadaan (SLA 2 Hari) | Eskalasi keterlambatan pengadaan untuk Bu Widya tidak punya riwayat. | Log progres pengadaan barang (tanggal status, PIC follow-up, alasan keterlambatan, estimasi tiba). |
| 4 | `telematics_gps_logs` | Peta Live & GPS Tracking (Cartrack) | Riwayat perjalanan (*breadcrumb trail*), deteksi unit diam (*idle warning*), kecepatan & status ignition tidak jalan. | Feed API GPS / Cartrack (atau ekspor log GPS: `asset_id`, `lat`, `lng`, `speed_kmh`, `ignition`, `recorded_at`). |
| 5 | `wo_time_logs` | Work Order & Produktivitas Mekanik | Jam kerja mekanik per WO, waktu normal vs lembur, dan *waiting time* tidak terhitung (Executive Dashboard jatuh ke data dummy). | Log jam kerja aktual mekanik per tiket WO (`wo_id`, `mechanic_user_id`, `start_time`, `end_time`, `normal_hours`, `overtime_hours`). |
| 6 | `asset_movements` | Master Asset & Mutasi Lokasi (BAST) | Tab riwayat perpindahan lokasi unit kosong di Unit Properties 360°. | Rekap BAST / mutasi perpindahan alat antar lokasi/proyek (`asset_id`, lokasi asal, lokasi tujuan, no. BAST, tanggal, pemohon). |
| 7 | `asset_shipments` | Pengiriman Alat (BAPE Ekspedisi) | Riwayat pengiriman unit via ekspedisi kosong. | Data BAPE (no. BAPE, tanggal kirim, nama ekspedisi/vendor angkutan, plat trado, kondisi unit, status pengiriman). |
| 8 | `cutting_bit_logs` | Condition Monitoring (Recycler/Milling) | Tab Cutting Bit untuk unit Milling/Recycler (mis. `PM-41001`, `XLZ2303`) kosong. | Laporan pemakaian cutting bit per shift/periode (qty pasang, patah/hilang, target harian m, stok minimum). |
| 9 | `calibration_records` | Maintenance & Kalibrasi Alat Ukur | Register kalibrasi (`api/calibrations.php`) kosong. | Daftar alat ukur/instrumen bengkel & proyek (nama alat, no. seri/ID, merk, jadwal kalibrasi, hasil, tindak lanjut). |
| 10 | `parts_weekly_snapshots` | Logistik & Stock Opname Mingguan | Rekonsiliasi selisih saldo mingguan (`weekly_balance_variance`) selalu NULL. | Data stock opname mingguan per gudang/yard (saldo fisik vs saldo sistem per minggu). |
| 11 | `work_order_service_requests` | Work Order Sublet / Bengkel Luar | Permintaan jasa bengkel rekanan/bubut/kalibrasi pump pada WO belum tercatat. | Daftar permintaan jasa bengkel luar terkait WO (vendor, jenis jasa, deskripsi, estimasi biaya, status). |
| 12 | `pm_forecast_adjustments` | Preventive Maintenance (PM-01/02) | Riwayat revisi jadwal & pergeseran forecast Long Standby/Breakdown belum ada catatan. | Catatan resmi pergeseran jadwal PM beserta alasan & periode standby/breakdown. |
| 13 | `spl_planner_reviews` | People & KPI (Review SPL) | Seluruh 617 record SPL belum memiliki status review planner. | Hasil verifikasi/review planner terhadap SPL lembur tim. |

#### Kelompok 2 — Tabel Integrasi Laporan & Audit Sistem (Terisi Otomatis Saat Transaksi Berjalan)
Tabel berikut kosong (0 baris) karena transaksi laporan/audit belum dijalankan melalui aplikasi web (bukan perlu diisi manual, tetapi perlu transaksi pilot):
- `report_asset_movement_integrations`, `report_fuel_integrations`, `report_goods_receipt_integrations`, `report_inspection_integrations`, `report_pm_integrations`, `report_purchase_order_integrations`, `report_work_order_integrations`
- `archive_audit_trail`, `head_kpi_audit_trail`, `input_revision_idempotency`, `purchase_order_decision_audit`, `spb_void_audit`

---

### B.2. Fitur / Data yang Ditampilkan di UI atau Diminta Rapat Tetapi Belum Punya Tabel / Kolom di SQL & PHP

| No | Domain / Fitur | Kondisi di Kode Saat Ini | Kebutuhan Skema SQL + Data Riil |
|---:|---|---|---|
| 1 | **Tangki BBM & Sounding Fisik (`FRM-STK-02`)** | `dashboard.view.php:12667` (`globalTanks = []`), modal sounding hanya simpan di RAM browser. | Butuh tabel `fuel_tanks` & `fuel_tank_soundings` + API PHP + data riil daftar tangki (kode, lokasi, kapasitas L, stok sistem, hasil sounding fisik harian). |
| 2 | **Master Standar Baseline BBM per Model Unit** | Hardcoded 4 baris HTML di `dashboard.view.php:1529-1570`. | Butuh tabel `fuel_consumption_baselines` + data standar L/HM atau Km/L resmi BRA untuk seluruh 11 kategori / model unit (termasuk batas warning & anomali kebocoran). |
| 3 | **CAN-Bus Engine Telemetry (RPM, Coolant Temp, Oil Press, Voltage)** | `api/unit_properties.php:454` hardcoded `'canbus' => null` (`"Data belum tersedia"`). | Butuh tabel `telematics_canbus_logs` + integrasi API GPS/Telematika (Cartrack / KOMTRAX) jika unit punya sensor CAN-Bus, atau dokumentasi unit mana yang mendukung sensor. |
| 4 | **Oil Analysis / Uji Lab Oli (SOS)** | `api/unit_properties.php:453` hardcoded `'oil_analysis' => []` (`"Data belum tersedia"`). | Butuh tabel `oil_analysis_logs` + hasil lab uji oli berkala (Trakindo SOS / UT / Pertamina) per unit & kompartemen (Engine, Hydraulic, Transmission, Final Drive). |
| 5 | **Laporan Laba-Rugi Kas (P&L), Pendapatan Proyek & Cicilan Leasing 11 Bank** | Hardcoded di `dashboard.view.php:13582-13626` (`globalProgressData`) hanya Agu–Okt 2026. | Butuh tabel `project_revenues_monthly`, `leasing_obligations`, `payroll_monthly_summary`, `equipment_dp_schedule` + data riil Jan–Des 2026. |
| 6 | **Komparasi Harga Vendor (Ban, Oli, Spare Part) & Sewa Alat Eksternal** | Hardcoded di `dashboard.view.php:13658-13687` (`globalVendorPrices`, `globalFleetRekap.rentals`). | Butuh tabel `vendor_price_catalog` & `external_equipment_rentals` + daftar harga penawaran vendor resmi terbaru & kontrak alat sewa pihak ketiga. |
| 7 | **Master PM Kitting (Paket Filter/Oli per Model & Interval Service)** | Hardcoded di `scripts/dashboard.js:20241-20402` (`kitReferences`). | Butuh tabel `pm_kit_templates` & `pm_kit_items` + BOM paket servis 250/500/1000/2000 HM per model alat (PC200, CAT 320, D85ESS, Hino FM260, Mercy Axor, Bomag, dll.). |
| 8 | **Data Master Tambahan sesuai Notulensi 4–5 Des 2026** | Belum ada kolom/tabel khusus di SQL saat ini. | (a) **Master Dropdown Penyebab Kerusakan & Tindakan Perbaikan** (seragam + opsi Lainnya); (b) **Alasan Unit Tidak Aktif Harian** (*idle reason*); (c) **Status Kepemilikan GPS & ID Device Cartrack** per unit; (d) **Polis Asuransi & Dokumen Faktur/BPKB** (nomor, tanggal terbit, expiry, file scan); (e) **Lock Target Selesai WO** & audit perubahan deadline; (f) **Standard Outsource Job Rates** (saat ini hardcoded di Settings). |
| 9 | **Template Laporan (14 Template Belum Ada di `report_templates`)** | Frontend `scripts/dashboard.js` punya **22 template**, tapi SQL `report_templates` hanya punya **9 baris** (dan `SPL` duplikat). | Sinkronisasi 14 template laporan (BAPP, BAST MDE-1, BAST Unit, BK, MDE-02, Kalibrasi LPK, P2H Roller, BAPE, PPB, R&O, SPPU, Maintenance Board, Cutting Bit, Monitoring Pengadaan, Parts Weekly) ke SQL. |
| 10 | **View SQL & Tabel Audit yang Hilang dari Dump** | `api/assets.php:87` melakukan `LEFT JOIN v_asset_latest_operational_snapshot` yang **tidak ada** di `u646470441_ServicePlanBRA.sql`; `api/costs.php:51` membuat tabel `valuation_access_audit` secara runtime. | Pastikan view dari `scripts/migrate_batch16_fleet_governance_views.sql` dan DDL `valuation_access_audit` masuk ke master dump SQL. |

---

## 4. Kategori C — Tabel SQL yang Sudah Terisi Tetapi Belum Lengkap / Cakupan Terputus

Berikut audit kelengkapan **kolom** dan **cakupan periode waktu** pada seluruh tabel aktif di `scripts/u646470441_ServicePlanBRA.sql`:

### C.1. Master Aset (`assets` — 437 total, 370 aktif, 67 inaktif)

| Field / Atribut | Kosong / Nol (pada 370 Aset Aktif) | Persentase Kosong | Keterangan |
|---|---:|---:|---|
| `legal_stnk_expiry` & `stnk_pdf_url` | **370 / 370** | **100,0%** | Seluruh unit (DT, LV, Trado, Prime Mover, WT) belum punya tgl kadaluarsa & scan STNK. |
| `legal_kir_expiry` & `kir_pdf_url` | **370 / 370** | **100,0%** | Seluruh kendaraan niaga belum punya tgl kadaluarsa & scan KIR. |
| `standby_action_plan`, `standby_start_date`, `standby_target_date` | **370 / 370** | **100,0%** | 51 unit berstatus `STANDBY` tidak punya tanggal mulai standby & action plan redeployment. |
| `vehicle_type` | **370 / 370** | **100,0%** | Belum diisi untuk satu unit pun. |
| `legal_silo_expiry`, `silo_pdf_url`, `service_manual_pdf_url` | **369 / 370** | **99,7%** | Hanya 1 unit yang terisi; alat berat wajib punya SILO/SIA & buku manual servis. |
| `last_latitude`, `last_longitude`, `gps_updated_at` | **361 / 370** | **97,6%** | Hanya 9 unit yang punya koordinat GPS (itu pun beku di `2026-08-04`). |
| `telematics_last_comm` | **367 / 370** | **99,2%** | Hampir seluruh armada belum terhubung komunikasi telematika. |
| `bpkb_location`, `stnk_location`, `invoice_location`, `asset_age`, `capacity` | **329–345 / 370** | **88,9%–93,2%** | Lokasi penyimpanan fisik BPKB/STNK/Faktur, umur aset, dan kapasitas (ton/m³/bucket) hampir kosong. |
| `chassis_number` (No. Rangka) | **298 / 370** | **80,5%** | Dibutuhkan untuk identitas resmi aset & klaim spare part dealer. |
| `serial_number` (No. Seri / No. Mesin) | **289 / 370** | **78,1%** | Kritis untuk pemesanan part OEM & mapping telematika KOMTRAX/Cartrack. |
| `dealer` | **263 / 370** | **71,1%** | Nama dealer pemasok (UT, Trakindo, Hino, Mercy, Kobexindo, dll.) belum lengkap. |
| `next_service_due_hm_km`, `last_service_date`, `last_service_hm_km`, `daily_usage_coefficient` | **258–275 / 370** | **69,7%–74,3%** | Akibatnya `api/pm.php` terpaksa memakai asumsi fallback `150 KM/hari` atau `7 HM/hari`. |
| `last_hm_km = 0` | **241 / 370** | **65,1%** | Termasuk **147 unit berstatus `OPERATING`** dan **56 unit `READY`** yang HM/KM-nya masih `0`! |
| `current_operator_name` | **189 / 370** | **51,1%** | Lebih dari separuh aset aktif belum tercatat operator/driver penanggung jawabnya. |
| `make_model` generik / rusak | **146 / 370** | **39,5%** | 142 model auto-generated/placeholder + 4 NULL. |
| `year_manufacture` | **79 / 370** | **21,4%** | Tahun pembuatan unit belum terisi. |
| `license_plate` | **55 / 370** | **14,9%** | Perlu dilengkapi khusus untuk unit berpelat nomor (DT, LV, Trado, Prime Mover, WT). |
| `asset_gallery_photos` | **Hanya 19 foto** | **~95% tanpa foto** | Hampir seluruh unit belum memiliki foto tampak depan/belakang/samping/unit ID. |

### C.2. Work Orders (`work_orders` — 1.247 baris)

- **Kesenjangan Periode Waktu:** Terdapat data untuk Okt 2025 – Feb 2026 (1.168 WO) dan Jul – Okt 2026 (79 WO), tetapi **KOSONG TOTAL (0 WO) pada Maret, April, Mei, Juni 2026** serta **November – Desember 2026**.
- **Kolom 100% Kosong (1.247/1.247):** `before_photo_url`, `after_photo_url`, `mitigation_action`, `verification_supervisor_id`, `created_by`.
- **Kolom >93% Kosong:** `estimated_completion_at` (99,9% NULL — padahal target selesai wajib & dikunci sesuai Notulensi 4–5 Des!), `parts_requirement_note` (94,1% NULL), `repair_started_at` (93,7% NULL), `location_id` (93,5% NULL).
- **Kolom Parsial:** `current_hm_km` (30,8% NULL), `hull_number` & `equipment_type` (29,2% NULL), `assigned_mechanic` (56 baris kosong / `"Belum ada PIC"`), 27 WO berstatus `Closed` dengan `downtime_minutes = 0`.
- **`work_order_timeline` (1.251 baris):** `from_status` 99,9% NULL; `actor_user_id` & `actor_name` 99,6% NULL.

### C.3. Spare Part, Gudang & Pengadaan (`parts`, `inventory_transactions`, `purchase_requests`)

- **`parts` (1.681 item):**
  - `unit_cost = 0`: **1.669 / 1.681 item (99,3%) tidak memiliki harga satuan!** Hanya 12 part yang memiliki harga — membuat kalkulasi otomatis nilai persediaan dan biaya spare part per WO tidak akurat.
  - `stock_qty = 0`: **1.279 / 1.681 item (76,1%)** bersaldo nol (perlu konfirmasi stok opname terbaru per Des 2026).
  - `GEN-*` auto-SKU: **856 item** memakai kode buatan sistem (bukan OEM/kode internal gudang permanen).
  - `category = 'Other'`: **986 item (58,7%)** belum diklasifikasi kategori spesifiknya.
- **`inventory_transactions` (637 transaksi):** **Hanya mencakup 26 Des 2025 – 27 Jan 2026!** Mutasi barang masuk/keluar (BHW-IN & BHW-OUT) **Februari – Desember 2026 belum ada sama sekali**. `asset_id` kosong 51,5% & `wo_id` kosong 76,1%.
- **`purchase_requests` (2 SPB) & `purchase_request_items` (2 item):** Hanya 2 data percobaan Okt 2026, dan seluruh kolom link/konversi (`part_id`, `pm_plan_id`, `transaction_uom`, `base_quantity`, `fulfilled_quantity`, `fulfilment_pic_user_id`, `fulfilled_at`) **100% NULL/0**.

### C.4. Preventive Maintenance, Greasing & Battery (`pm_plans`, `grease_logs`, `battery_logs`, `asset_service_history`)

- **`pm_plans` (113 baris):** Hanya mencakup sebagian kecil dari 370 aset aktif; `original_estimated_date` & `revised_estimated_date` 99,1% NULL; `generation_key` 100% NULL.
- **`grease_logs` (25 baris):** **Hanya mencakup 8–30 Januari 2026** (23 unit dump truck). Tidak ada data Feb–Des 2026 dan tidak ada unit alat berat non-DT.
- **`battery_logs` (12 baris):** **Hanya mencakup 20 Des 2025 – 23 Jan 2026**. Tidak ada data Feb–Des 2026.
- **`asset_service_history` (114 baris):** `mechanic_pic` & `jo_report_number` kosong 44,7% (51/114 baris).

### C.5. Produktivitas, Kontrak Sewa & Telematika (`telematics_logs`, `contract_assignments`, `report_operation_logs`, `asset_operational_snapshots`)

- **`telematics_logs` (72 baris):** Hanya mencakup **18 unit Komatsu (KOMTRAX)** untuk **4 bulan** (`Januari`, `Juli`, `Agustus`, `September 2026`). **Bolong Feb–Jun 2026 & Okt–Des 2026**, serta **352 unit lainnya (non-Komatsu / CAT / Hino / Mercy / Bomag / XCMG)** tidak punya data telematika sama sekali!
- **`contract_assignments` (184 kontrak):** **100% hanya periode `2026-01-01` s.d. `2026-01-31`** (Januari 2026). Tidak ada data kontrak proyek Feb–Des 2026 (termasuk kontrak aktif 2027).
- **`report_operation_logs` (LHO — 342 baris):** **100% hanya Januari 2026** (`2026-01-01` s.d. `2026-01-31`). Tidak ada LHO Feb–Des 2026.
- **`asset_operational_snapshots` (986 baris):** Hanya mencakup 13 hari (`2026-10-26` s.d. `2026-11-09`) khusus Dump Truck (dan tabel ini belum dihubungkan langsung ke endpoint monitoring harian).

### C.6. Biaya & Valuasi (`cost_financial_monthly`, `asset_cost_transactions`, `unit_valuations`)

- **`cost_financial_monthly` (17 baris):**
  - Ada **duplikasi/konflik data Januari 2026**: `month_label = 'Januari'` (Budget Rp 750 Jt, Actual Rp 680,27 Jt) vs `month_label = 'Jan 2026'` (Budget Rp 773,88 Jt, Actual Rp 801,94 Jt).
  - Breakdown kategori (`Corrective`, `Preventive`, `SDM`, `Operasional`) hanya ada untuk Januari; **Feb–Des 2026 tidak punya breakdown kategori di SQL**.
  - `Nov 2026` & `Des 2026` bernilai `actual_amount = 0.00`.
- **`asset_cost_transactions` (65 baris):** 60 baris di Januari 2026, 1 baris di Juli, 4 baris di Agustus (`0` baris di Feb–Jun & Sep–Des 2026). 40% belum terhubung ke `wo_id`.
- **`unit_valuations` (9 baris):** Hanya mencakup **9 dari 437 aset (2,1%)**, dan pada ke-9 baris tersebut `monthly_rental_rate = 0.00` & `monthly_leasing_installment = 0.00` (100% nol!).

### C.7. People, Absensi, Lembur & KPI (`employee_attendance_monthly`, `employee_attendance_daily`, `spl_overtime_records`, `head_kpi_assessments`, `planner_evaluations`)

- **`employee_attendance_monthly` (160 baris):** Periode yang ada hanya `2026-01` (20 dari 27 baris dummy!), `2026-06`, `2026-07`, `2026-08`, `2026-09`, `2026-10`. **Kosong pada `2026-02`, `2026-03`, `2026-04`, `2026-05`, `2026-11`, `2026-12`**. Kolom `source_file` & `uploaded_by` 100% NULL; `total_work_days` nol pada 56,3% baris.
- **`employee_attendance_daily` (4.066 baris):** Hanya `2026-05-21` s.d. `2026-10-20` (dan tabel ini belum pernah di-query oleh `api/*.php`!).
- **`spl_overtime_records` (617 baris):** Mencakup `2026-03-27` s.d. `2026-09-20` (**kosong Jan–Mar 26 & Okt–Des 2026**). `wo_id` kosong **99,0% (611/617)** dan `target_description` kosong **100% (617/617)**.
- **`head_kpi_assessments` (10 baris) & `planner_evaluations` (5 baris):** Hanya periode `2026-01` (DRAFT, belum di-approve, `location_id = NULL`). Kosong untuk **Feb–Des 2026**.

### C.8. HSE / Accident (`accidents` — 2 baris) & Approvals (`approvals` — 2 baris)

- **`accidents` (2 baris):** Hanya 2 insiden (`CS-41001` Mei 2026 & `DT-00052` Jun 2026). Seluruh kolom terstruktur (`location_id`, `operator_tenure`, `weather`, `road_condition`, `lighting_condition`, `physical_damage`, `cause_factors_json`, `corrective_action`, `preventive_action`, `asset_status_before_hold`, `locked_at`) **100% NULL**, serta `estimated_repair_cost`, `estimated_downtime_days`, `total_financial_loss` **100% bernilai `0`**.
- **`approvals` (2 baris):** Hanya 2 record SPB percobaan Okt 2026.

---

## 5. Daftar Kebutuhan Data Riil yang Harus Dikumpulkan (Actionable Data Request Matrix)

Gunakan tabel di bawah ini sebagai **daftar permintaan data resmi** ke masing-masing PIC/Divisi di PT BRA agar seluruh data dummy bisa dihapus dan sistem siap *trial* (±18 Desember 2026) & *go-live* (1 Januari 2027).

> **Legenda Prioritas:**
> - **P0 (Blocker Trial / Go-Live):** Wajib lengkap sebelum 18 Desember 2026 agar sistem bisa diuji dengan data asli tanpa dummy.
> - **P1 (Operasional Utama):** Wajib lengkap sebelum 1 Januari 2027 agar KPI, Biaya, dan Audit berjalan akurat.
> - **P2 (Analitik & Pengayaan):** Dapat dilengkapi bertahap pasca *go-live*.

---

### 5.1. Divisi Asset & Admin Equipment (PIC: Bu Widya Apriani, Samsul Bahri, PIC Aset)

| Kode | Data yang Diminta | Cakupan / Volume | Format & Kolom Wajib | Target Tabel / Modul | Prioritas |
|---|---|---|---|---|---|
| **REQ-AST-01** | **Master Identitas Lengkap Seluruh Aset Aktif** | 370 aset aktif (perbaiki 142 model generik & 289–298 SN/No. Rangka kosong) | Excel/CSV: `asset_id`, `hull_number`, `make_model` (eksak), `year_manufacture`, `serial_number`, `chassis_number`, `license_plate`, `vehicle_type`, `capacity`, `dealer`, `warranty`, `project_name`, `current_location`, `status` | `assets` | **P0** |
| **REQ-AST-02** | **Verifikasi 45 Placeholder DT ex-PHR** | 45 unit (`DT-00119` dst.) | Daftar konfirmasi: unit mana yang benar-benar sudah demobilisasi/dijual (hapus/arsip permanen) vs masih dimiliki BRA | `assets`, `archived_items` | **P0** |
| **REQ-AST-03** | **Daftar Legalitas & Dokumen Aset (STNK, KIR, SILO, BPKB, Asuransi, Faktur)** | 370 aset aktif (0% STNK/KIR saat ini) | Excel + folder scan PDF: `asset_id`, `no_bpkb`, `lokasi_simpan_bpkb`, `lokasi_simpan_stnk`, `lokasi_simpan_faktur`, `tgl_exp_stnk`, `tgl_exp_kir`, `tgl_exp_silo`, `no_polis_asuransi`, `tgl_exp_asuransi`, link/file PDF | `assets` (+ tabel dokumen legal baru) | **P0** |
| **REQ-AST-04** | **Foto Fisik Unit & Buku Manual Servis** | 370 aset aktif (baru ada 19 foto) | Folder foto per `asset_id` (tampak depan, belakang, samping, plat/SN) & PDF Service Manual per model alat | `asset_gallery_photos`, `assets.service_manual_pdf_url` | **P1** |
| **REQ-AST-05** | **Riwayat Mutasi Lokasi (BAST) & Pengiriman Ekspedisi (BAPE)** | Transaksi mutasi 2026 (saat ini 0 baris) | Excel/PDF: `asset_id`, `from_location`, `to_location`, `bast_number`, `movement_date`, `requested_by`; & `bape_number`, `carrier_name`, `transport_plate`, `shipment_date` | `asset_movements`, `asset_shipments` | **P1** |
| **REQ-AST-06** | **Daftar Kontrak Sewa Unit Aktif (Feb–Des 2026 & 2027)** | Seluruh unit terkontrak (saat ini hanya Jan 2026) | CSV (template `api/contracts.php?format=template`): `asset_id`, `contract_number`, `project`, `site`, `start_date`, `end_date`, `target_hours`, `monthly_rental_rate` | `contract_assignments` | **P0** |
| **REQ-AST-07** | **Action Plan Unit Standby** | 51 unit berstatus `STANDBY` | Excel: `asset_id`, `standby_start_date`, `alasan_standby`, `standby_action_plan`, `standby_target_date` | `assets` | **P1** |
| **REQ-AST-08** | **Template Final XLSX Laporan Update Dump Truck** | 1 file template | Contoh file XLSX final yang disetujui Bu Widya (`PROD-01`) | `api/productivity.php`, `api/exports.php` | **P1** |

---

### 5.2. Divisi GPS, Telematika & Lokasi Proyek (PIC: Tim Equipment, Mas Cahya / Proyek, Tim IT)

| Kode | Data yang Diminta | Cakupan / Volume | Format & Kolom Wajib | Target Tabel / Modul | Prioritas |
|---|---|---|---|---|---|
| **REQ-GPS-01** | **Inventarisasi GPS / Cartrack per Unit & Kredensial API** | 370 aset aktif (baru 9 unit punya koordinat beku) | Excel: `asset_id`, `has_gps (Y/N)`, `provider (Cartrack/KOMTRAX/Lainnya)`, `gps_device_id / imei`, `sim_status` + Dokumentasi & API Key Cartrack | `assets`, `telematics_gps_logs` | **P0** |
| **REQ-GPS-02** | **Koordinat GPS Riil & Info Resmi Seluruh Lokasi/Site/Proyek** | 38 lokasi + proyek baru (Lahat, Morowali/Bahodopi, RWI, Matting Board, dll.) | Excel: `location_name` (bersih tanpa duplikat), `location_type`, `region`, `latitude`, `longitude`, `radius_geofence_m`, `pic_name`, `pic_phone` (asli, bukan `xxx`), `radio_channel` (asli atau kosongkan) | `locations` (mengganti `MASTER_SITE_LOCATIONS` hardcoded) | **P0** |
| **REQ-GPS-03** | **Data Telematika KOMTRAX & Telematika Non-Komatsu (Feb–Jun & Okt–Des 2026)** | 18 unit Komatsu (bulan bolong) + unit merk lain yang punya telematika | Ekspor Excel/CSV bulanan: `asset_id`, `serial_number`, `period_month`, `smr_hours`, `working_days`, `working_hours`, `actual_working_hours`, `fuel_consumed_liters`, `idling_ratio`, `last_comm_date` | `telematics_logs` | **P1** |
| **REQ-GPS-04** | **Parameter Resmi Deteksi Unit Diam (Idle) & Overwork** | 1 dokumen kebijakan | Ambang batas jam/hari tidak bergerak untuk alarm idle, ambang jam kerja harian/bulanan untuk *overwork*, serta target resmi **Mechanical Availability (MA)** | `operational_settings`, `ProductivityCalculator.php` | **P0** |
| **REQ-GPS-05** | **Ketersediaan Sensor CAN-Bus & Uji Lab Oli (SOS)** | Konfirmasi unit yang memiliki sensor/uji lab | Daftar unit yg punya CAN-Bus (RPM, Coolant, Oil Press, Volt) + rekap hasil lab oli (SOS) 2026 jika ada | `api/unit_properties.php` | **P2** |

---

### 5.3. Divisi Maintenance, Planner & Workshop (PIC: Dany Agung, Dheny Meilisna, Samsul Bahri, Fajar, Mekanik)

| Kode | Data yang Diminta | Cakupan / Volume | Format & Kolom Wajib | Target Tabel / Modul | Prioritas |
|---|---|---|---|---|---|
| **REQ-MNT-01** | **Master Dropdown Standar Penyebab Kerusakan & Tindakan Perbaikan** | 1 daftar master resmi (Notulensi 4 Des §8) | Daftar kategori & sub-kategori: (1) *Root Cause / Penyebab Kerusakan*, (2) *Repair Action / Hal yang Diperbaiki*, (3) *Alasan Unit Tidak Aktif Harian* | Master lookup baru + `work_orders` | **P0** |
| **REQ-MNT-02** | **Update HM/KM Aktual & Operator Terkini Seluruh Unit Aktif** | 241 unit aktif yg HM/KM = 0 & 189 unit tanpa nama operator | Excel: `asset_id`, `last_hm_km`, `meter_unit (HM/KM)`, `tanggal_baca`, `current_operator_name`, `shift` | `assets`, `asset_operator_history` | **P0** |
| **REQ-MNT-03** | **Data Work Order & Breakdown Periode Bolong (Mar–Jun & Nov–Des 2026)** | 6 bulan kosong WO + kelengkapan `estimated_completion_at` & foto WO aktif | Excel/CSV: `wo_id`, `asset_id`, `trouble_at`, `repair_started_at`, `estimated_completion_at`, `closed_at`, `downtime_minutes`, `location`, `issue_description`, `root_cause`, `repair_action`, `assigned_mechanic`, `status`, foto before/after | `work_orders` | **P0** |
| **REQ-MNT-04** | **Baseline Jadwal PM Seluruh Unit Aktif & Master PM Kitting (BOM)** | 258 unit aktif yg belum masuk jadwal PM + BOM filter/oli per model | (a) Excel PM: `asset_id`, `last_service_date`, `last_service_hm_km`, `service_interval_val`, `service_interval_unit`, `daily_usage_rate`; (b) Excel Kitting: `model_unit`, `interval (250/500/1000/2000)`, `part_number`, `qty`, `uom` | `assets`, `pm_plans` (+ tabel `pm_kit_items`) | **P0** |
| **REQ-MNT-05** | **Data Inspeksi Harian (P2H) & Daftar Template Checklist Resmi** | 0 baris di `inspections` saat ini | Contoh riwayat P2H terbaru + verifikasi checklist P2H per tipe alat (Excavator, DT, Dozer, Grader, Vibro, LV, Spreader) | `inspections` | **P0** |
| **REQ-MNT-06** | **Log Jam Kerja Mekanik per WO (`wo_time_logs`) & Aturan Regu/Shift** | 0 baris di `wo_time_logs`; mengganti grafik dummy *Apeng/Maman/Soleh* | Daftar mekanik aktif per regu/shift (`WO-01`/`WO-02`) + catatan jam kerja aktual per WO (`wo_id`, `mechanic`, `start_time`, `end_time`, `normal_hours`, `overtime_hours`, `waiting_reason`) | `wo_time_logs` | **P1** |
| **REQ-MNT-07** | **Data Inspeksi Ban Riil, Greasing, Baterai & Cutting Bit (Feb–Des 2026)** | Mengganti 3.327 baris ban sintetis + isi periode bolong | (a) Inspeksi Ban: `asset_id`, `tire_position`, `serial_no_asli`, `tread_depth_mm`, `pressure_psi`, `physical_condition`, `wear_pattern`, `action`, `inspector`, `date`; (b) Greasing Feb–Des; (c) Battery Feb–Des; (d) Cutting Bit unit Milling/Recycler | `tire_inspections`, `grease_logs`, `battery_logs`, `cutting_bit_logs` | **P1** |
| **REQ-MNT-08** | **Laporan Harian Operasi Alat (LHO) Feb–Des 2026** | Saat ini hanya Jan 2026 (342 baris) | Excel/LHO bulanan: `operation_date`, `asset_id`, `operator_name`, `site`, `start_time`, `end_time`, `work_hours`, `hm_start`, `hm_end`, `fuel_liters`, `weather` | `report_operation_logs` | **P1** |
| **REQ-MNT-09** | **Data Kalibrasi Alat Ukur & Sublet Bengkel Luar** | 0 baris di `calibration_records` & `work_order_service_requests` | Daftar alat ukur bengkel/site + jadwal/hasil kalibrasi; daftar pekerjaan sublet/bubut/overhaul eksternal + tarif standar jasa outsource resmi | `calibration_records`, `work_order_service_requests` | **P2** |

---

### 5.4. Divisi Logistik, Gudang & Procurement (PIC: Guswan Arizal, Fadly, Ahnaf, Bu Widya)

| Kode | Data yang Diminta | Cakupan / Volume | Format & Kolom Wajib | Target Tabel / Modul | Prioritas |
|---|---|---|---|---|---|
| **REQ-LOG-01** | **Master Harga Satuan (`unit_cost`) & Klasifikasi Kategori Suku Cadang** | **1.669 dari 1.681 item berharga Rp 0**; 986 item berkategori `Other` | Excel: `part_number` (mapping juga 856 kode `GEN-*` jika punya SKU asli), `part_name`, `category` (Filter/Engine/Hydraulic/Tire/Battery/dll.), `abc_class`, `unit_cost` (Rp), `min_stock_qty`, `location_warehouse` | `parts` | **P0** |
| **REQ-LOG-02** | **Stock Opname Saldo Terkini (Desember 2026)** | 1.681 item (76,1% saat ini bersaldo 0) | Excel stock opname per gudang/yard (`part_number`, `stock_qty_fisik`, `tanggal_opname`, `yard`) | `parts`, `parts_weekly_snapshots` | **P0** |
| **REQ-LOG-03** | **Data Transaksi SPB, PO/PPB & Monitoring Pengadaan Aktif** | Saat ini hanya 2 SPB percobaan & **0 PO/PPB** (`SPB-03`) | Excel: `spb_id`, `ppb_id/po_no`, `wo_id`, `pm_plan_id`, `asset_id`, `part_number`, `qty`, `uom`, `unit_price`, `vendor`, `requester`, `pic_procurement`, `order_date`, `eta`, `last_update_at`, `status` (untuk mengganti donut dummy *12/7/8/15/6* di Executive Dashboard & mengisi SLA 2 hari) | `purchase_requests`, `purchase_request_items`, `purchase_orders`, `purchase_order_items`, `procurement_monitoring_logs` | **P0** |
| **REQ-LOG-04** | **Mutasi Gudang BHW-IN & BHW-OUT (Feb–Des 2026)** | Saat ini hanya 26 Des 2025 – 27 Jan 2026 | Excel bulanan barang masuk & keluar gudang lengkap dengan `no_bukti`, `tanggal`, `part_number`, `qty`, `counterparty/vendor`, `asset_id`, `wo_id` | `inventory_transactions` | **P1** |
| **REQ-LOG-05** | **Katalog Komparasi Harga Vendor Resmi (Ban, Oli, Filter, Fast Moving)** | Mengganti 17 baris hardcoded di `dashboard.view.php:13669` | Excel: `category`, `vendor_name`, `item_name`, `area`, `unit_price`, `uom`, `top_terms`, `valid_until`, `status_rekomendasi` | Tabel baru `vendor_price_catalog` | **P1** |

---

### 5.5. Divisi Fuel / BBM Site (PIC: Fuelman, Logistic Head, Pengawas Site)

| Kode | Data yang Diminta | Cakupan / Volume | Format & Kolom Wajib | Target Tabel / Modul | Prioritas |
|---|---|---|---|---|---|
| **REQ-FUEL-01** | **Log Pengisian Solar (BBM) Riil per Unit** | Mengganti **262 baris 100% dummy** (`2026-08-05`) | Excel/CSV: `refuel_date`, `asset_id`, `tank_code`, `flowmeter_start`, `flowmeter_end`, `liters_issued`, `current_hm_km`, `driver_name`, `fuelman_name`, `location`, `notes` | `fuel_logs` | **P0** |
| **REQ-FUEL-02** | **Master Tangki Storage BBM & Log Sounding Fisik** | Saat ini `globalTanks = []` (kosong total, tidak ada tabel SQL) | Excel: (a) Master Tangki: `tank_code`, `tank_name`, `location`, `capacity_liters`, `initial_stock_liters`; (b) Log Sounding harian: `tank_code`, `sounding_date`, `system_balance_l`, `physical_sounding_l`, `pic_name` | Tabel baru `fuel_tanks` & `fuel_tank_soundings` | **P0** |
| **REQ-FUEL-03** | **Standar Baseline Konsumsi BBM & Harga Acuan Solar Resmi** | Mengganti 4 baris HTML hardcoded & konflik Rp 12.000 vs Rp 14.500 | Excel: `category`, `make_model`, `meter_type (L/HM atau Km/L)`, `baseline_target`, `min_limit`, `warning_limit`, `anomaly_red_limit` + konfirmasi harga acuan solar industri terkini (Rp/Liter) | Tabel baru `fuel_consumption_baselines` + `operational_settings` | **P0** |

---

### 5.6. Divisi Finance, Accounting & Asset Valuation (PIC: Finance / Accounting, Bu Widya)

| Kode | Data yang Diminta | Cakupan / Volume | Format & Kolom Wajib | Target Tabel / Modul | Prioritas |
|---|---|---|---|---|---|
| **REQ-FIN-01** | **Rekonsiliasi LPJ & Budget vs Actual Bulanan 2026 (Jan–Des 2026)** | Memperbaiki konflik 2 baris Januari + isi **Nov–Des 2026** (saat ini `0`) + breakdown 12 pos biaya per bulan | Excel: `month_year`, `cost_category_code (A.2, A.3, A.4, A.5, B.1, B.2, C.1, C.2, D.1–D.4)`, `budget_amount`, `actual_cash`, `actual_debt`, `total_actual` | `cost_financial_monthly` (mengganti `globalLpjReports` & `global12Categories` hardcoded + grafik tren 2024–2025 di Executive Dashboard) | **P1** |
| **REQ-FIN-02** | **Ledger Biaya Aktual per Unit & per WO (Feb–Des 2026)** | Saat ini hanya 65 transaksi (60 di Jan, 1 di Jul, 4 di Agu) | Excel: `transaction_date`, `asset_id`, `wo_id`, `cost_category`, `vendor_name`, `reference_no (PO/SPPU/Invoice)`, `amount`, `description` | `asset_cost_transactions` | **P1** |
| **REQ-FIN-03** | **Valuasi Aset Lengkap (Harga Beli, Nilai Buku, Harga Pasar, Tarif Sewa, Cicilan)** | Saat ini hanya **9 dari 437 aset** di `unit_valuations` dengan `monthly_rental_rate = 0` & `monthly_leasing_installment = 0`; summary Rp 173,8 M hardcoded di `api/costs.php:86` | Excel: `asset_id`, `purchase_price`, `book_value`, `market_price_min`, `market_price_max`, `offered_price`, `monthly_rental_rate`, `monthly_leasing_installment`, `total_repair_cumulative` (juga untuk 111 Dump Truck lengkap, bukan hanya Top 20) | `unit_valuations` | **P1** |
| **REQ-FIN-04** | **Data Laba-Rugi Kas (P&L), Pendapatan per Proyek, Cicilan 11 Lembaga Leasing & Sewa Alat Eksternal** | Saat ini hardcoded hanya Agu–Okt 2026 di `dashboard.view.php:13582-13666` | Excel bulanan Jan–Des 2026: (a) Pendapatan per proyek; (b) Daftar cicilan per lembaga pembiayaan (ORIX, CSUL, BRI, Mitsui, BFI, Mandiri, MNC, Hexindo, SBF, BCA, Traknus) skema 3Th & 5Th; (c) Payroll mekanik & HO; (d) Jadwal DP unit baru; (e) Daftar sewa alat pihak ketiga | Tabel baru modul Finance/P&L | **P2** |

---

### 5.7. Divisi HRD, Admin Yard & Manajemen (PIC: Rani Simanungkalit, Dany Agung, Dheny Meilisna)

| Kode | Data yang Diminta | Cakupan / Volume | Format & Kolom Wajib | Target Tabel / Modul | Prioritas |
|---|---|---|---|---|---|
| **REQ-HRD-01** | **Daftar Final Akun Pengguna Aktif & Pemetaan Role + Lokasi** | Bersihkan 4 akun QA/dummy, ganti akun generik (`mekanik`, `welder`, `safety`), gabung duplikat Samsul Bahri | Excel: `full_name`, `username`, `role_name`, `assigned_location`, `department`, `shift/regu`, `is_active (1/0)` | `users`, `user_roles` | **P0** |
| **REQ-HRD-02** | **Rekap Absensi & Lembur Bulanan Resmi (Jan–Mei & Nov–Des 2026)** | Mengganti 20 baris dummy Jan 2026 + melengkapi 6 bulan kosong | Excel/CSV per periode: `employee_name`, `user_id/nik`, `role`, `department`, `location`, `period_start`, `period_end`, `kj_days`, `kl_days`, `off_days`, `cuti`, `sakit`, `izin`, `mangkir`, `total_overtime_hours` | `employee_attendance_monthly`, `employee_attendance_daily` | **P1** |
| **REQ-HRD-03** | **Data SPL Lembur (Jan–Mar & Okt–Des 2026) + Link ke Nomor WO** | Saat ini hanya 27 Mar – 20 Sep 2026 & 99% `wo_id` NULL | Rekap SPL lengkap dengan `spl_number`, `spl_date`, `employee_name`, `wo_id`, `duration_hours`, `activity_description`, `target_description`, status approval | `spl_overtime_records`, `spl_planner_reviews` | **P1** |
| **REQ-HRD-04** | **Penilaian Resmi Head KPI & Evaluasi Planner (Feb–Des 2026)** | Saat ini hanya `2026-01` berstatus DRAFT untuk 1 Head & 1 Planner | Skor 10 indikator KPI Head of Equipment (Dany Agung & Dheny Meilisna) dan 5–7 kompetensi Maintenance Planner per bulan/kuartal beserta persetujuan resmi | `head_kpi_assessments`, `planner_evaluations` | **P2** |

---

### 5.8. Divisi HSE / K3L (PIC: M. Fajar DC, Amirudin, Koeswanto)

| Kode | Data yang Diminta | Cakupan / Volume | Format & Kolom Wajib | Target Tabel / Modul | Prioritas |
|---|---|---|---|---|---|
| **REQ-HSE-01** | **Kelengkapan Detail Insiden & Register Kecelakaan Kerja 2026** | Lengkapi 2 insiden eksisting (`CS-41001`, `DT-00052`) + seluruh insiden/near-miss lain 2026 | Excel/Form: `accident_id`, `asset_id`, `location_name`, `incident_datetime`, `operator_name`, `operator_tenure`, `weather`, `road_condition`, `lighting_condition`, `physical_damage`, `estimated_repair_cost`, `estimated_downtime_days`, `total_financial_loss`, `cause_factors`, `corrective_action`, `preventive_action`, status rilis hold | `accidents` | **P1** |

---

### 5.9. Manajemen & Pemilik Data (Keputusan Kebijakan / Tata Kelola)

| Kode | Keputusan / Manifest yang Dibutuhkan | PIC | Prioritas |
|---|---|---|---|
| **REQ-GOV-01** | **Matriks Penerima Notifikasi per Kategori** (7 kategori: Availability, Maintenance, PM H-3/H-1, Pengadaan >2 hari, GPS Idle/Geofence, Fuel Anomali, Produktivitas/Overwork) | Manajemen & Bu Widya | **P0** |
| **REQ-GOV-02** | **SLA Resmi & Aturan Penguncian Deadline WO** (batas waktu respon, batas maksimal repair per kategori alat, siapa yang berwenang mengubah deadline yang sudah di-lock) | Manajemen & Head of Equipment | **P0** |
| **REQ-GOV-03** | **Manifest Rekonsiliasi Data Import (`DATA-03`)** (nama batch, file sumber, jumlah baris ekspektasi, primary key, saldo kontrol dari setiap pemilik file) | Seluruh Pemilik File Sumber | **P1** |

---

## 6. Temuan Bug & Inkonsistensi Teknis SQL/PHP — `[SELESAI DIPERBAIKI - 5 DES 2026]`

Seluruh **7 masalah teknis langsung di kode SQL/PHP/JS** di bawah ini telah selesai diperbaiki dan diverifikasi (skrip migrasi database: `scripts/migrate_fix_7_technical_bugs_20261205.sql`):

1. **✅ View `v_asset_latest_operational_snapshot` & tabel `valuation_access_audit`:** Diverifikasi view tersedia di `scripts/u646470441_ServicePlanBRA.sql`, ditambahkan fallback subquery inline otomatis pada `api/assets.php` (`assets_latest_snapshot_join_sql`) agar tahan terhadap lingkungan DB tanpa privilege `VIEW`, serta ditambahkan DDL `valuation_access_audit` ke dump SQL.
2. **✅ Bug kolom & variabel di `api/inspections.php`:** Ditambahkan `$insId = (int) $db->lastInsertId();` dan diperbaiki query menjadi `SELECT current_location_id FROM assets WHERE asset_id = :aid LIMIT 1`.
3. **✅ Konflik harga acuan solar:** Diekspos `window.APP_FUEL_PRICE_PER_LITER` & `window.getFuelPricePerLiter()` dari `operational_settings.cfg_fuel_price_per_liter` (default `14500`) di `dashboard.view.php`, serta seluruh perkalian hardcoded `* 12000` di `dashboard.view.php` dan `dashboard.html` telah diganti.
4. **✅ Duplikat template `SPL` di `report_templates`:** 98 baris `report_records` pada `template_id = 163` (`spl-overtime`) dikonsolidasikan ke template kanonis `template_id = 167` (`spl`), baris duplikat 163 dihapus dari `report_templates`, dan `core/ReportIntegration.php` dibuat menerima `'spl'` maupun `'spl-overtime'` secara defensif.
5. **✅ Mojibake pada `head_kpi_assessments` & koordinat `#849 Lahat Project`:** Seluruh 8 simbol rusak `???` di `head_kpi_assessments` diperbaiki ke UTF-8 `≤` / `≥`, dan `#849 Lahat Project` di `locations` dikoreksi dari koordinat Duri Riau ke `Lahat, Sumsel (-3.7850000, 103.5416000)`.
6. **✅ Hapus fallback koordinat hash fiktif & 8 unit demo acak:** Dihapus generator offset hash `crc32()` di `api/unit_properties.php` & `scripts/unit-properties.js` (lokasi tak terpetakan kini mengembalikan `null` dengan pesan jujur), serta dihapus fallback `allAssets.slice(0, 8)` di `scripts/site-properties.js`.
7. **✅ Ekspos 3 tabel SQL yang sebelumnya belum terbaca API:** Ditambahkan `GET api/people_kpi.php?action=attendance_daily` (`employee_attendance_daily`), `GET api/assets.php?operational_snapshots=1` + `operational_snapshots` di `api/unit_properties.php` (`asset_operational_snapshots`), serta `GET api/logistics.php?type=stock_imports` (`stock_gudang_imports`).

---

## 7. Urutan Eksekusi Pembersihan & Pengisian Data yang Disarankan

1. **Tahap 1 — Sanitasi Database (Minggu 1, sebelum Trial):**
   - Hapus 4 akun QA/dummy (`#30, #31, #32, #87`), 20 baris dummy `employee_attendance_monthly` Jan 2026, 262 baris dummy `fuel_logs`, dan bersihkan jejak QA di `operational_settings`.
   - Perbaiki bug teknis §6 (view SQL, `api/inspections.php`, mojibake KPI, harga solar, duplikat lokasi).
2. **Tahap 2 — Ingest Data P0 (Sebelum 18 Desember 2026):**
   - Lengkapi Master Aset (`REQ-AST-01` s.d. `03`, `06`), Daftar User & Role (`REQ-HRD-01`), Harga & Stok Opname Part (`REQ-LOG-01`, `02`), Data SPB/PO aktif (`REQ-LOG-03`), HM/KM & PM Baseline (`REQ-MNT-02`, `04`), Master Dropdown WO (`REQ-MNT-01`), Log BBM & Tangki (`REQ-FUEL-01` s.d. `03`), serta Inventaris GPS/Cartrack & Koordinat Site (`REQ-GPS-01`, `02`).
   - Matikan seluruh array hardcoded di Executive Dashboard, Fuel Charts, P2H History, dan Settings Audit Trail agar 100% membaca dari MySQL.
3. **Tahap 3 — Ingest Data P1 & P2 (18–31 Desember 2026 / Paralel Go-Live):**
   - Lengkapi data historis bulan bolong (WO Mar–Jun & Nov–Des, Mutasi Gudang Feb–Des, LHO Feb–Des, Greasing/Battery/Tire/Cutting Bit riil, Absensi & SPL Feb–Mei & Nov–Des, LPJ & Valuasi Keuangan lengkap, serta HSE/Accident).
   - Pindahkan seluruh modul Biaya (`globalProgressData`, `globalVendorPrices`, `globalFleetRekap`, `globalValuations`) dari hardcoded JS ke tabel MySQL & API `api/costs.php`.
