# B9 — Trial, retest, dan go-live

**Status 5 Desember 2026 · Kesiapan teknis, tracker trial/defect, sign-off Go-Live, SOP 9 role, runbook rollback, dan backup/restore drill terpasang di Laragon (`u646470441_ServicePlanBRA`) · Menunggu eksekusi trial formal lintas divisi (19–31 Des 2026) & sign-off pemilik proses untuk Go-Live 1 Jan 2027**

[Implementation plan](../IMPLEMENTATION_PLAN_NOTULENSI_2026-12-04.md) · [Migrasi B9](../scripts/migrate_b9_trial_golive_20261205.sql) · [Service Trial & Go-Live](../core/TrialReadinessService.php) · [API Trial & Go-Live](../api/trial_readiness.php) · [SOP & Runbook Go-Live](SOP_RINGKAS_PER_ROLE_DAN_GOLIVE_B9.md) · [Backup/Restore Drill](../scripts/b9_backup_restore_drill.ps1) · [Gate Test B9](../tests/b9_trial_e2e_readiness_gate.php)

## Ringkasan implementasi

1. **Tracker Trial Lintas Divisi, Defect/Retest & Go-Live Gate (`trial_run_logs`, `release_signoffs`)**
   - `TrialReadinessService` menyediakan pencatatan uji untuk 3 alur wajib (`FLOW_1` QR→Status→Warning→View Monitor, `FLOW_2` WO Multi-Mekanik→Offline→Verifikasi, `FLOW_3` WO→Gudang/SPB→PO→Biaya/Rekap) + `FLOW_4` (GPS/PM/BBM), lengkap dengan role, ID objek, perangkat, mode koneksi (`ONLINE`/`OFFLINE`/`POOR_SIGNAL`), hasil, severity, dan retest.
   - Menghitung status Go-Live Gate otomatis (`HOLD` jika ada defect `CRITICAL`/`HIGH` terbuka atau sign-off ditolak; `READY_FOR_GOLIVE` jika 0 defect kritis/tinggi, >= 3 alur lulus, dan seluruh 8 pemilik proses berstatus `APPROVED`; selain itu `CONDITIONAL`).
   - Terpasang di UI Dashboard (bar *View Monitor*) melalui tombol **Trial & Go-Live (B9)** dan terproteksi RBAC + CSRF di [api/security.php](../api/security.php).
2. **SOP 1 Halaman per Role, Outline Video Mekanik & Runbook Go-Live/Rollback ([SOP_RINGKAS_PER_ROLE_DAN_GOLIVE_B9.md](SOP_RINGKAS_PER_ROLE_DAN_GOLIVE_B9.md))**
   - Menyediakan SOP ringkas untuk 9 role operasional, skrip video panduan mekanik mobile/offline (3–5 menit), checklist pra-Go-Live, prosedur rollback darurat, PIC pendampingan, dan kanal laporan insiden pasca Go-Live (2–5 Januari 2027).
3. **Backup & Restore Drill Otomatis ([scripts/b9_backup_restore_drill.ps1](../scripts/b9_backup_restore_drill.ps1))**
   - Membuat dump penuh `mysqldump` dengan verifikasi SHA-256, merestore ke database uji sementara, mencocokkan jumlah baris 7 tabel inti (`users`, `assets`, `work_orders`, `parts`, `purchase_requests`, `purchase_orders`, `asset_cost_transactions`), lalu membersihkan database sementara secara otomatis.

## Verifikasi teknis

- `php -l` lulus tanpa error untuk `core/TrialReadinessService.php`, `api/trial_readiness.php`, `api/security.php`, `dashboard.view.php`, dan `tests/b9_trial_e2e_readiness_gate.php`.
- Uji gate otomatis [tests/b9_trial_e2e_readiness_gate.php](../tests/b9_trial_e2e_readiness_gate.php) lulus **8/8** skenario:
  - Pencatatan defect `CRITICAL` mengubah Go-Live Gate ke `HOLD`.
  - Retest `PASS` menutup defect, dikombinasikan dengan 3 alur lulus dan 8/8 sign-off mengubah Gate ke `READY_FOR_GOLIVE`.
  - Validasi lintas batch (XLSX Dump Truck B8 + Rekap Pimpinan B8 pada baseline live) lulus dan seluruh data uji QA dibersihkan.
- **Backup & Restore Drill** (`scripts/b9_backup_restore_drill.ps1`) lulus **7/7 tabel inti cocok 100%**:
  - Backup tersimpan: `C:\laragon\backups\ServicePlan-BRA\b9-drill-u646470441_ServicePlanBRA-20261205-155337.sql` (`37.527,76 KB`, SHA-256 `2AB903ECCD47125EF3E4E207DEEDF695483907DA5EE7A61B6B0375AE555D7331`).
  - Baris cocok: `users=52`, `assets=444`, `work_orders=1483`, `parts=1681`, `purchase_requests=6`, `purchase_orders=0`, `asset_cost_transactions=65`.
- Smoke Apache tanpa sesi pada seluruh endpoint B2–B9 (`gps.php`, `daily_monitor.php`, `mechanic_tasks.php`, `warehouse_procurement.php`, `notification_scheduler.php`, `finance_fuel.php`, `executive_reports.php`, `trial_readiness.php`) seluruhnya mengembalikan HTTP `401`.

**Gate yang tersisa (operasional)** · Eksekusi trial lapangan lintas divisi 19–31 Desember 2026, penutupan temuan lapangan, pengumpulan 8/8 sign-off pemilik proses, serta keputusan rilis Go-Live 1 Januari 2027.
