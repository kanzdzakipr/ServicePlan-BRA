# B7 — Biaya, pendapatan, BBM, dan histori unit

**Status 5 Desember 2026 · Implementasi awal terpasang di Laragon2 (`serviceplan_bra_20261204`) · Uji gate rekonsiliasi staging ledger, biaya vs pendapatan, BBM normal/anomali + investigasi PIC, dan isolasi izin Finance/valuasi lulus**

[Implementation plan](../IMPLEMENTATION_PLAN_NOTULENSI_2026-12-04.md) · [Migrasi B7](../scripts/migrate_b7_finance_fuel_history_20261205.sql) · [Service Biaya & BBM](../core/FinanceFuelService.php) · [API Biaya & BBM](../api/finance_fuel.php) · [Gate Test B7](../tests/b7_finance_fuel_history_gate.php)

## Ringkasan implementasi

1. **Biaya vs pendapatan, penelusuran WO/transaksi, & staging impor ledger**
   - Menambahkan tabel `asset_revenue_transactions`, `finance_ledger_batches`, dan `finance_ledger_staging`.
   - `FinanceFuelService::getCostVsRevenueSummary()` menggabungkan `asset_cost_transactions` (ditelusuri ke `wo_id`, `source_type`, `source_id`, kategori, periode) dan `asset_revenue_transactions` (unit/proyek/periode/kategori) tanpa transaksi reversal (`reversed_at IS NULL`), serta menghubungkannya ke View Monitor B3 (`DailyMonitorService`).
   - `stageLedgerImport()` memvalidasi setiap baris impor terhadap master unit, WO, kategori, tanggal, dan nominal (`> 0`), memisahkan baris `VALID` vs `EXCEPTION` agar `source_total_amount = valid_total_amount + exception_total_amount`. `signOffAndCommitBatch()` melakukan commit transaksional setelah sign-off Keuangan.
2. **Validasi fuel log, baseline per kelas unit, & investigasi kebocoran**
   - Menambahkan tabel `fuel_baseline_classes` (7 kelas unit default dengan satuan `HM`/`KM` dan pengali anomali) dan `fuel_leak_investigations`, serta kolom `meter_unit`, `fuel_unit`, `source_type`, `meter_delta`, `anomaly_reason`, dan `investigation_status` pada `fuel_logs`.
   - `recordFuelLog()` memvalidasi liter keluar, selisih meter/flowmeter, membandingkan konsumsi aktual terhadap baseline kelas unit, otomatis menandai anomali dan membuat temuan investigasi (`OPEN`). `saveFuelInvestigation()` menyimpan hasil pemeriksaan PIC (`LEAK_CONFIRMED`, `METER_ERROR`, `HEAVY_LOAD`, `FALSE_ALARM`).
3. **Histori unit & isolasi izin Finance/valuasi ([api/unit_properties.php](../api/unit_properties.php), [scripts/unit-properties.js](../scripts/unit-properties.js))**
   - Memperketat `api/unit_properties.php` agar `cost_transactions`, `total_direct_cost`, `revenue_transactions`, `total_revenue`, dan `wo.total_cost` hanya dikirim kepada pengguna berizin `cost.read`, dan `valuation` hanya untuk Administrator, sementara histori pergerakan, WO, PM, BBM, dan dokumen mengikuti izin masing-masing.
4. **Antarmuka ([dashboard.view.php](../dashboard.view.php))**
   - Menambahkan modal **Biaya vs Pendapatan & Staging Ledger (B7)** di `#view-biaya` dan modal **Baseline & Investigasi BBM (B7)** di `#view-fuel`.

## Verifikasi teknis

- `php -l` lulus tanpa error untuk `core/FinanceFuelService.php`, `api/finance_fuel.php`, `api/unit_properties.php`, `core/DailyMonitorService.php`, `api/daily_monitor.php`, `api/security.php`, `dashboard.view.php`, dan `tests/b7_finance_fuel_history_gate.php`. `node --check scripts/unit-properties.js` lulus.
- `tests/security_static.php` lulus **39/39** dan `scripts/validate_dashboard_html.php` lulus (`curly=0, paren=0, square=0`).
- Uji gate otomatis [tests/b7_finance_fuel_history_gate.php](../tests/b7_finance_fuel_history_gate.php) terhadap Apache Laragon2 lulus seluruh skenario:
  - Penolakan `401` tanpa sesi pada `api/finance_fuel.php`.
  - Staging impor 3 baris (biaya valid, pendapatan valid, dan 1 baris exception unit tidak dikenal) → `source_total_amount = valid_total_amount + exception_total_amount`, lalu sign-off Keuangan meng-commit 2 baris valid secara transaksional.
  - Pencatatan pendapatan langsung dan reversal.
  - 1 fuel log normal (`is_anomaly = false`) dan 1 fuel log anomali (`is_anomaly = true`, investigasi dibuat otomatis) → PIC menyimpan `LEAK_CONFIRMED` dan status log menjadi `CONFIRMED_LEAK`.
  - Isolasi izin Finance/valuasi: akun Mekanik Senior mendapat `403` di `api/finance_fuel.php?action=cost_vs_revenue` dan tidak menerima `cost_transactions`, `revenue_transactions`, maupun `valuation` pada `api/unit_properties.php`.
  - Pembersihan seluruh data uji QA.

**Gate yang tersisa** · Penyepakatan kontrol ledger impor produksi, format sumber pendapatan/biaya dan baseline konsumsi BBM per kelas unit bersama Keuangan, Equipment, Fuel PIC, dan Maintenance.
