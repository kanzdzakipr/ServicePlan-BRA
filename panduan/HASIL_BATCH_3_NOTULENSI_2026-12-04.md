# B3 — Status harian, warning, dan View Monitor

**Status 5 Desember 2026 · Implementasi awal terpasang di Laragon2 (`serviceplan_bra_20261204`) · Uji gate dataset contoh lulus, persetujuan rumus PA & cutoff rekap pagi menunggu pemilik proses**

[Implementation plan](../IMPLEMENTATION_PLAN_NOTULENSI_2026-12-04.md) · [Migrasi B3](../scripts/migrate_b3_daily_status_warnings_20261205.sql) · [Service Daily Monitor](../core/DailyMonitorService.php) · [API Daily Monitor](../api/daily_monitor.php)

## Ringkasan implementasi

1. **Skema & pencatatan status harian (`daily_unit_statuses`)**
   - Mencatat status harian (`OPERATING`, `READY`, `STANDBY`, `NO_JOB`, `BREAKDOWN`, `MAINTENANCE`, `WAITING_PART`, `INSPEKSI`) beserta alasan nonaktif (`NO_JOB`, `STANDBY_PLANNED`, `BREAKDOWN`, `MAINTENANCE`, `WAITING_PART`, `OTHER`), jam efektif, jam standby, dan jam downtime.
   - Menghasilkan rekap pagi per proyek, daftar unit **missing report**, dan antrean tindak lanjut.
2. **Evaluasi warning & jejak perubahan (`fleet_warnings`, `fleet_warning_audits`)**
   - Menggabungkan status harian, GPS (`GpsTrackingService`), dan PA (`KpiCalculator`) untuk memicu warning `MISSING_REPORT`, `NO_MOVEMENT`, `LONG_STANDBY`, `OVERWORK` (`> 12 jam`), `GPS_LOST` (`> 24 jam`), dan `LOW_PA` (`< 90%`).
   - PIC dapat mengonfirmasi alasan (`CONFIRMED`) dan menutup warning (`CLOSED`) dengan jejak audit (`fleet_warning_audits`) berisi aktor, status sebelum/sesudah, alasan, dan waktu.
3. **View Monitor Pimpinan ([dashboard.view.php](../dashboard.view.php))**
   - Menampilkan ringkasan unit aktif/nonaktif, **Unit PA < 90%** dengan penelusuran rumus (`numericFormula`), periode, dan sumber data (`daily_unit_statuses`, `work_orders.downtime_hours`, `telematics_logs`), daftar WO/pengadaan terlambat, status **Biaya-Pendapatan: Menunggu integrasi B7**, serta status data kosong secara eksplisit.

## Verifikasi teknis

- `php -l` lulus tanpa error untuk `core/DailyMonitorService.php`, `api/daily_monitor.php`, `api/security.php`, dan `dashboard.view.php`.
- Uji gate otomatis terhadap `serviceplan_bra_20261204` (subset proyek `WUR EW`, 189 unit) lulus seluruh skenario:
  - Batas PA `89,90%` (`MG-00004`) masuk daftar **Unit PA < 90%** dan memicu warning `LOW_PA`, sedangkan `90,00%` (`EXC-00007`) tidak masuk daftar `< 90%`.
  - Warning `MISSING_REPORT`, `LONG_STANDBY`, `OVERWORK`, `GPS_LOST`, dan `LOW_PA` terbentuk sesuai kondisi dataset contoh.
  - Alur konfirmasi dan penutupan warning oleh PIC menghasilkan 2 entri audit pada `fleet_warning_audits`.
  - Rekap pagi per proyek cocok dengan total unit (189 unit) dan seluruh data QA dibersihkan setelah uji.
- Smoke Apache `GET /ServicePlan-BRA/api/daily_monitor.php?action=view_monitor` tanpa sesi mengembalikan HTTP `401`.

**Gate yang tersisa** · Persetujuan pemilik proses (Equipment, Proyek, Planner, Pimpinan) atas rumus/penyebut PA, perlakuan downtime beririsan, ambang batas no-movement/standby/overwork, serta jam cutoff rekap pagi.

