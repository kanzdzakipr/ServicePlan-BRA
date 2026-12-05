# B6 — Notifikasi, reminder, dan eskalasi

**Status 5 Desember 2026 · Implementasi awal terpasang di Laragon2 (`serviceplan_bra_20261204`) · Uji gate dengan jam terkontrol, idempotensi scheduler, eskalasi, penutupan otomatis, dan otorisasi objek tujuan lulus**

[Implementation plan](../IMPLEMENTATION_PLAN_NOTULENSI_2026-12-04.md) · [Migrasi B6](../scripts/migrate_b6_notifications_escalation_20261205.sql) · [Service Scheduler Notifikasi](../core/NotificationSchedulerService.php) · [API Scheduler Notifikasi](../api/notification_scheduler.php) · [Gate Test B6](../tests/b6_notifications_escalation_gate.php)

## Ringkasan implementasi

1. **Matriks aturan, event idempoten, & log kanal pengiriman (`notification_rules`, `notification_events`, `notification_delivery_log`)**
   - Menetapkan aturan penerima (role & cakupan lokasi), kanal (`IN_APP`, `PUSH_MOBILE`, `ALARM_CRITICAL`), dan jenjang eskalasi untuk 12 aturan di seluruh kategori: `PM` (`PM_H3`, `PM_H1`, `PM_H0`, `PM_OVERDUE`), `MAINTENANCE` (`WO_TARGET_MISSED`, `WO_DOC_VERIF_PENDING`), `PROCUREMENT` (`PROCUREMENT_STAGNANT`), `DOCUMENT` (`ASSET_DOC_EXPIRING`), `AVAILABILITY` (`AVAILABILITY_LOW_PA`), `GPS` (`GPS_SIGNAL_LOST`), `PRODUCTIVITY` (`PRODUCTIVITY_ALERT`), dan `FUEL` (`FUEL_ANOMALY`).
   - `NotificationSchedulerService::runScheduler()` memakai `dedup_key` unik per kejadian, sumber, dan jendela waktu sehingga eksekusi berulang tidak menggandakan notifikasi maupun penerima.
2. **Jam terkontrol, eskalasi berjenjang, & penutupan otomatis**
   - Mendukung parameter jam terkontrol (`now`) untuk menguji jendela `H-3`, `H-1`, `H`, `OVERDUE`, dan ambang eskalasi (`escalation_after_hours` → status `ESCALATED` + log kanal `ALARM_CRITICAL`).
   - Ketika kondisi sumber selesai/ditutup (PM `COMPLETED`, WO `Closed`/terverifikasi, pengadaan `Received`/`Issued`, warning `CLOSED`, atau dokumen diperpanjang > 30 hari), scheduler otomatis menutup event menjadi `RESOLVED` dan menandai penerima selesai.
3. **Otorisasi pembukaan objek tujuan & Antarmuka ([api/notification_scheduler.php](../api/notification_scheduler.php), [dashboard.view.php](../dashboard.view.php))**
   - `GET api/notification_scheduler.php?action=open_target` memeriksa akses WO/aset (`api_require_work_order_access` / `api_require_asset_access`) sebelum mengembalikan tautan tujuan (`404` jika di luar cakupan).
   - Panel notifikasi di header menyediakan tombol **Reminder & Eskalasi** untuk membuka modal `#b6EscalationModal` berisi filter kategori/status, status alarm kritis, tombol **Jalankan Scheduler** (dengan input jam terkontrol opsional), tombol **Buka Objek**, serta matriks aturan penerima/kanal/eskalasi.

## Verifikasi teknis

- `php -l` lulus tanpa error untuk `core/NotificationSchedulerService.php`, `api/notification_scheduler.php`, `api/security.php`, `dashboard.view.php`, dan `tests/b6_notifications_escalation_gate.php`.
- `tests/security_static.php` lulus **39/39** dan `scripts/validate_dashboard_html.php` lulus (`curly=0, paren=0, square=0`).
- Uji gate otomatis [tests/b6_notifications_escalation_gate.php](../tests/b6_notifications_escalation_gate.php) terhadap Apache Laragon2 lulus seluruh skenario:
  - Penolakan `401` untuk akses tanpa sesi.
  - Simulasi jam terkontrol `H-3` (`2026-12-07 08:00:00`) dan pengulangan di jam yang sama menghasilkan `0` duplikat.
  - Simulasi jam `H-1`, `H`, dan `OVERDUE` memicu jendela reminder PM dan menaikkan status eskalasi (`ESCALATED`).
  - Pembukaan objek tujuan oleh Mekanik Senior lokasi 15 berhasil (`200`) untuk WO lokasi 15 dan ditolak (`404`) untuk WO lokasi 849.
  - Penyelesaian kondisi sumber menutup 9 event notifikasi secara otomatis (`RESOLVED`) dan seluruh data uji QA dibersihkan.

**Gate yang tersisa** · Penyepakatan penerima/channel push mobile eksternal (FCM/APNs bila kanal disepakati untuk pilot) dan konfirmasi ambang kedaluwarsa dokumen aset bersama IT, Pimpinan, Equipment, dan PIC tiap kategori.
