# B4 — WO/JO, PM, dan mekanik mobile/offline

**Status 5 Desember 2026 · Implementasi awal terpasang di Laragon2 (`serviceplan_bra_20261204`) · Uji gate WO, revisi target, antrean offline idempoten, konflik versi, dan PM-WO/JO lulus**

[Implementation plan](../IMPLEMENTATION_PLAN_NOTULENSI_2026-12-04.md) · [Migrasi B4](../scripts/migrate_b4_wo_mechanic_offline_20261205.sql) · [Service Mekanik & Offline](../core/MechanicOfflineService.php) · [API Tugas Mekanik](../api/mechanic_tasks.php)

## Ringkasan implementasi

1. **Penguncian & revisi target selesai WO (`work_orders`, `wo_target_revisions`)**
   - Saat WO dibuat dengan `estimated_completion_at`, target dikunci (`target_locked = 1`, `target_locked_at`).
   - Perubahan target pada WO terkunci melalui `api/work_orders.php` atau `api/mechanic_tasks.php?action=revise_target` mewajibkan peran berwenang (`InputRevision::isPrivileged()`) dan alasan, lalu mencatat `old_target_at`, `new_target_at`, `reason`, `actor_user_id`, dan `actor_name` pada `wo_target_revisions`.
2. **Multi-mekanik, lead, progres, foto, dan verifikasi atasan**
   - Menambahkan kolom `lead_mechanic`, `progress_percent`, `during_photo_url`, `cause_category`, `action_category`, `supervisor_verified_at`, `supervisor_verification_notes`, dan `jo_number` pada `work_orders`, serta `linked_wo_id` dan `linked_jo_number` pada `pm_plans`.
   - `MechanicOfflineService::verifyAndClose()` memverifikasi penutupan WO oleh atasan berwenang.
3. **Tugas Saya (Mekanik Mobile/Offline) & antrean idempoten (`wo_offline_mutations`)**
   - `api/mechanic_tasks.php?action=my_tasks` menyediakan daftar tugas WO aktif, paket unit/QR offline (`offline_unit_bundle`), opsi dropdown Penyebab & Tindakan (+ Lainnya), serta daftar PM terhubung.
   - `sync_offline_batch` memproses antrean mutasi dengan kunci idempoten (`client_mutation_id`), deteksi konflik versi server (`expected_version` vs `input_revision_no`) + opsi resolusi (`force_resolve`), dan pemeriksaan cakupan lokasi/akses saat sinkronisasi.
   - UI **Tugas Saya (Offline)** pada [dashboard.view.php](../dashboard.view.php) menyimpan paket unit dan antrean mutasi di `localStorage` sehingga tetap bertahan setelah halaman dimuat ulang, serta menampilkan banner resolusi konflik bila versi server berubah.

## Verifikasi teknis

- `php -l` lulus tanpa error untuk `core/MechanicOfflineService.php`, `api/mechanic_tasks.php`, `api/work_orders.php`, `api/security.php`, dan `dashboard.view.php`.
- Uji gate otomatis terhadap `serviceplan_bra_20261204` lulus seluruh 7 skenario:
  - WO pilot dengan 2 mekanik + 1 lead dan target terkunci.
  - Penolakan revisi target oleh akun tidak berwenang (`403`) dan pencatatan audit revisi target oleh Planner berwenang.
  - Sinkronisasi batch offline: penerapan mutasi pertama (`v1 -> v2`), deduplikasi unggahan berulang (`client_mutation_id` sama terhitung satu kali), deteksi konflik versi (`VERSION_CONFLICT`), resolusi paksa (`v2 -> v3`), dan penolakan mutasi di luar izin (`FORBIDDEN`).
  - Verifikasi & penutupan atasan (`Closed`, `100%`, `v4`).
  - Penelusuran jadwal PM ke `linked_wo_id` & `linked_jo_number` serta ketersediaan paket offline unit/QR (370 unit aktif).
  - Pembersihan seluruh data uji QA.
- Smoke Apache `GET /ServicePlan-BRA/api/mechanic_tasks.php?action=my_tasks` tanpa sesi mengembalikan HTTP `401`.

**Gate yang tersisa** · Uji lapangan di HP oleh mekanik pilot (termasuk mode pesawat/reload browser) serta persetujuan daftar penyebab/tindakan dan aturan lead/regu oleh Maintenance & Planner.

