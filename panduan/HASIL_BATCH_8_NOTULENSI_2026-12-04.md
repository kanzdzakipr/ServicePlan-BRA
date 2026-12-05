# B8 — Laporan, ekspor, role, dan tampilan

**Status 5 Desember 2026 · Implementasi awal terpasang di Laragon (`u646470441_ServicePlanBRA`) · Uji gate XLSX Update Dump Truck multi-sheet, konsistensi layar-ekspor Rekap Pimpinan/Unit, isolasi RBAC Keuangan, dan matriks 9 role lulus**

[Implementation plan](../IMPLEMENTATION_PLAN_NOTULENSI_2026-12-04.md) · [XLSX Writer](../core/XlsxWriter.php) · [Service Update Dump Truck](../core/DumpTruckExportService.php) · [Service Rekap & Role](../core/ExecutiveReportService.php) · [API Rekap Pimpinan](../api/executive_reports.php) · [API Ekspor](../api/exports.php) · [Gate Test B8](../tests/b8_reports_exports_rbac_gate.php)

## Ringkasan implementasi

1. **Generator XLSX Native "Update Dump Truck" ([core/XlsxWriter.php](../core/XlsxWriter.php), [core/DumpTruckExportService.php](../core/DumpTruckExportService.php))**
   - Membuat writer OOXML `.xlsx` multi-sheet murni PHP (berbasis `gzdeflate` + `crc32`, tanpa ketergantungan ekstensi `zip` atau Composer) lengkap dengan header bergaya, lebar kolom otomatis, auto-filter, dan sanitasi anti-*formula injection*.
   - Menghasilkan 3 sheet dalam satu workbook:
     - **Sheet 1 (`Update Dump Truck`)**: daftar unit Dump Truck aktif beserta proyek, kode/lambung, nomor polisi, lokasi, status aplikasi, WO terakhir, mekanik, progres, downtime (jam), keterangan, dan sumber data.
     - **Sheet 2 (`WO Dump Truck`)**: daftar WO aktual Dump Truck pada filter periode & proyek yang sama.
     - **Sheet 3 (`Ringkasan & Kontrol`)**: waktu ekspor, user pembuat, filter aktif, total kontrol unit per status (`OPERATING`, `READY`, `STANDBY`, `BREAKDOWN`, `INSPEKSI`), total WO, dan total downtime.
2. **Rekap Per Unit, Rekap Pimpinan & Standardisasi Ekspor ([core/ExecutiveReportService.php](../core/ExecutiveReportService.php), [api/executive_reports.php](../api/executive_reports.php), [api/exports.php](../api/exports.php))**
   - `ExecutiveReportService::buildUnitRecap()` dan `buildExecutiveRecap()` menggunakan query dan rumus PA/downtime (`work_orders.downtime_minutes / 60`) yang identik untuk layar, API, dan file ekspor CSV.
   - Menambahkan modul ekspor terstandar pada `api/exports.php`: `dump-truck-xlsx`, `dump-truck`, `unit-recap`, `executive-recap`, `assets`, `fuel-logs`, dan `inspections`, semuanya mematuhi filter `project` & `period` serta RBAC server-side (`cost.read`, `asset_valuation.read`, `work_orders.read`, `fuel.read`, `inspections.read`, `assets.read`).
   - Isolasi keuangan: akun tanpa izin `cost.read` tidak menerima kolom/total `total_cost`, `total_revenue`, maupun `net_margin` pada API maupun ekspor.
3. **Matriks Akses 9 Role, Kartu Jobdesc & Responsif ([api/security.php](../api/security.php), [dashboard.view.php](../dashboard.view.php))**
   - `ExecutiveReportService::getRoleAccessMatrix()` mendefinisikan matriks 9 role operasional (Pimpinan, Equipment/Planner, Proyek, Lapangan, Mekanik, Gudang, Pengadaan, Finance, Administrator) beserta kartu *jobdesc* dinamis sesuai izin akun aktif.
   - Tombol **Laporan & Ekspor (B8)** di bar View Monitor membuka modal 3 tab (*Rekap Pimpinan & Unit*, *Preview Update Dump Truck*, dan *Matriks Role & Jobdesc*) dengan tombol unduh 1-klik XLSX/CSV.
   - Penambahan aturan CSS responsif untuk desktop, iPad (`<= 1024px`), dan HP portrait/landscape (`<= 768px`) pada seluruh modal operasional.

## Verifikasi teknis

- `php -l` lulus tanpa error untuk `core/XlsxWriter.php`, `core/DumpTruckExportService.php`, `core/ExecutiveReportService.php`, `api/executive_reports.php`, `api/exports.php`, `api/security.php`, `dashboard.view.php`, dan `tests/b8_reports_exports_rbac_gate.php`.
- `scripts/validate_dashboard_html.php` lulus tanpa konflik Git.
- Uji gate otomatis [tests/b8_reports_exports_rbac_gate.php](../tests/b8_reports_exports_rbac_gate.php) lulus **18/18** skenario:
  - Workbook `.xlsx` valid (`PK\x03\x04`) berisi 3 sheet + `[Content_Types].xml` + `xl/workbook.xml`.
  - Proteksi *formula injection* (`=SUM(...)`, `+cmd`) terverifikasi.
  - Jumlah unit & WO pada Rekap Pimpinan sama persis dengan Rekap Per Unit dan jumlah baris CSV ekspor.
  - Isolasi RBAC menyembunyikan kolom/total biaya & pendapatan bagi akun non-Finance dan memfilter kartu *jobdesc* sesuai izin.
- Uji statis keamanan [tests/security_static.php](../tests/security_static.php) lulus **39/39**.
- Smoke Apache `GET /ServicePlan-BRA/api/executive_reports.php?action=executive_recap` dan `GET /ServicePlan-BRA/api/exports.php?module=dump-truck-xlsx` tanpa sesi keduanya mengembalikan HTTP `401`.

**Gate yang tersisa** · Validasi final tata letak/warna/sheet XLSX *Update Dump Truck* bersama Bu Widya serta uji perangkat fisik (Desktop, iPad, HP portrait & landscape) bersama perwakilan tiap role pada tahap trial B9.
