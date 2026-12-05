# B2 — Cartrack, posisi unit, dan peta

**Status 5 Desember 2026 · Implementasi awal terpasang di Laragon2 (`serviceplan_bra_20261204`) · Uji gate kontrak vendor dengan fixture lulus, koneksi live Cartrack menunggu kredensial vendor**

[Implementation plan](../IMPLEMENTATION_PLAN_NOTULENSI_2026-12-04.md) · [Migrasi B2](../scripts/migrate_b2_gps_cartrack_20261205.sql) · [Service GPS](../core/GpsTrackingService.php) · [API GPS](../api/gps.php)

## Ringkasan implementasi

1. **Skema & kontrak data Cartrack**
   - Menambahkan tabel `gps_device_mappings`, `gps_sync_state`, dan `gps_retry_queue` serta memperluas `telematics_gps_logs` (`vendor_code`, `device_id`, `event_uid`, `source_type`, `received_at`, `is_moving`, `notes`, `raw_payload_json`) dan `assets` (`gps_source_type`, `gps_received_at`, `gps_last_movement_at`, `gps_device_id`).
2. **Ingesti, deduplikasi, out-of-order, & pemulihan putus koneksi**
   - `GpsTrackingService::ingestEvents()` melakukan pemetaan device ke unit (`gps_device_mappings`), deduplikasi via `(vendor_code, event_uid)`, mencatat waktu kejadian (`recorded_at`) dan waktu diterima (`received_at`), serta menjaga agar event terlambat/luar urutan tidak menggeser posisi terbaru di `assets`.
   - `gps_last_movement_at` hanya diperbarui saat unit bergerak (`speed_kmh > 1.0` atau `is_moving = 1`), sehingga event diam/idling tidak menghapus waktu pergerakan terakhir.
   - `GpsTrackingService::syncFromCartrack()` dan `processRetryQueue()` menangani kegagalan koneksi vendor (`DEGRADED`/`OFFLINE`), menyimpan snapshot cache terakhir, mengantrekan payload ke `gps_retry_queue`, dan memutar ulang antrean saat koneksi pulih.
3. **Klasifikasi sinyal & UI peta**
   - Memisahkan 5 status dengan label sumber dan waktu berbeda: **GPS Live** (`<= 2 jam`), **GPS Basi** (`> 2 jam`), **Hilang Sinyal** (`> 24 jam`), **Posisi Manual** (`MANUAL`), dan **Tanpa GPS / Estimasi Lokasi** (`NO_GPS`).
   - Peta Dashboard (`dashboard.view.php`) menambahkan filter **Status Sinyal GPS**, ringkasan sinyal di kontrol cakupan peta, info waktu kejadian & gerak terakhir pada popup unit, serta modal **GPS & Follow-up Aset Tanpa GPS** (sinkronisasi, retry, pemetaan device Cartrack, dan input posisi manual).
   - Halaman Unit Properties (`scripts/unit-properties.js` & `api/unit_properties.php`) menampilkan badge status sinyal, sumber posisi, waktu kejadian, waktu diterima, dan waktu pergerakan terakhir.

## Verifikasi teknis

- `php -l` lulus tanpa error untuk `core/GpsTrackingService.php`, `api/gps.php`, `api/security.php`, `api/init.php`, `api/unit_properties.php`, dan `dashboard.view.php`. `node --check scripts/unit-properties.js` lulus tanpa error.
- Uji gate otomatis terhadap `serviceplan_bra_20261204` lulus seluruh 8 skenario: ensure schema, device mapping (`MG-00004`), deduplikasi event, proteksi out-of-order & `gps_last_movement_at`, klasifikasi 5 status sinyal/sumber, simulasi putus koneksi + fallback cache + retry recovery, pembacaan histori perjalanan, serta pembersihan data QA.
- Smoke Apache `GET /ServicePlan-BRA/api/gps.php?action=summary` tanpa sesi mengembalikan HTTP `401`.

**Gate yang tersisa** · Pengisian `CARTRACK_API_URL` dan `CARTRACK_API_TOKEN` dari vendor untuk uji live device pilot bersama IT/Equipment dan tim Proyek.

