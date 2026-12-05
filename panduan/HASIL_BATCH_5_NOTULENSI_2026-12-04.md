# B5 — Gudang, transaksi stok, dan monitoring pengadaan

**Status 5 Desember 2026 · Implementasi awal terpasang di Laragon (`u646470441_ServicePlanBRA`) · Uji gate 2 cabang stok/pengadaan, parsial, reversal, rekonsiliasi part/UOM, SLA > 2 hari & auto-reopen WO lulus**

[Implementation plan](../IMPLEMENTATION_PLAN_NOTULENSI_2026-12-04.md) · [Migrasi B5](../scripts/migrate_b5_warehouse_procurement_20261205.sql) · [Service Gudang & Pengadaan](../core/WarehouseProcurementService.php) · [API Gudang & Pengadaan](../api/warehouse_procurement.php) · [Gate Test B5](../tests/b5_warehouse_procurement_gate.php)

## Ringkasan implementasi

1. **Alur 2 Cabang WO ↔ Gudang ↔ Pengadaan (`wo_stock_allocations`)**
   - **Cabang 1 (Stok Tersedia / Parsial):** `WarehouseProcurementService::evaluateAndAllocateWoStock()` mengecek saldo `parts.stock_qty` dengan kunci transaksi (`FOR UPDATE`), mencatat saldo awal → saldo akhir, dan mengeluarkan stok langsung (`STOCK_AVAILABLE`). Jika stok hanya cukup sebagian (`PARTIAL_STOCK`), stok yang ada dialokasikan penuh hingga saldo `0`, sedangkan sisa kekurangannya otomatis dialihkan ke Cabang 2.
   - **Reversal Stok:** `reverseStockAllocation()` membatalkan transaksi pengeluaran dengan alasan wajib dan mengembalikan saldo `parts.stock_qty` secara atomik serta mencatat `reversed_at`, `reversed_by`, dan `reversal_reason`.
   - **Cabang 2 (Stok Kurang → SPB → PO → Penerimaan → Penyerahan → WO Dibuka Kembali):** Kekurangan stok otomatis membuat SPB (`purchase_requests` + `purchase_request_items`), mencatat pelacakan pengadaan (`procurement_tracking`), dan mengubah status WO menjadi `Waiting Part`. Saat PO diterima melalui `receivePoAndHandoverToWo()`, PO berubah ke `Received`, SPB ke `Issued`, item SPB menjadi `Fulfilled`, barang diserahkan ke WO (`HANDED_OVER`), dan **WO otomatis dibuka kembali ke `In Progress`** apabila seluruh permintaan part aktif WO telah terpenuhi.
2. **Rekonsiliasi Part, Duplikat, Part Tanpa Nomor & UOM Cair**
   - `getPartReconciliationAudit()` mengidentifikasi item SPB yang belum tertaut ke `parts.part_id`, master part tanpa nomor/placeholder, duplikat nama part, serta anomali faktor konversi UOM kemasan cair (`Drum`/`Pail`).
   - `reconcileSpbItem()` menautkan item SPB ke `part_id` resmi dan menghitung ulang `base_quantity` menggunakan `PartUnitConversion::toBase()` (misalnya `1 Drum → 200 Liter`).
3. **Monitoring Pengadaan & Antrean Follow-Up SLA > 2 Hari (`procurement_tracking`, `procurement_followup_logs`)**
   - Menampilkan tabel monitoring per SPB/PO berisi WO, unit, PIC, barang, status, **umur status (`status_age_days`)** berbasis `TIMESTAMPDIFF(DAY, ..., NOW())`, target selesai, ETA, serta alasan keterlambatan.
   - Parameter SLA dapat dikonfigurasi (default **2 hari**). Pengadaan aktif yang stagnan `> SLA` atau melewati target otomatis masuk ke **Antrean Follow-Up**.
   - `logProcurementFollowup()` mencatat tindak lanjut pada `procurement_followup_logs`, memperbarui status/ETA/alasan, dan **mereset umur status kembali ke 0 hari**.
4. **Keamanan & Antarmuka ([api/security.php](../api/security.php), [dashboard.view.php](../dashboard.view.php))**
   - Endpoint `warehouse_procurement.php` terdaftar di `api/security.php` dengan izin `logistics.read` / `logistics.write`, proteksi CSRF pada POST, serta pemeriksaan `api_location_scope_clause`, `api_require_work_order_access`, dan `api_require_asset_access`.
   - Tombol **Monitoring Pengadaan (SLA > 2 Hari) & Alokasi WO** pada tab **Part & Logistik** membuka modal B5 dengan 3 tab: Monitoring & Follow-Up SLA, Alokasi Stok 2 Cabang & Reversal, serta Rekonsiliasi Part & UOM.

## Verifikasi teknis

- `php -l` lulus tanpa error untuk `core/WarehouseProcurementService.php`, `api/warehouse_procurement.php`, `api/security.php`, `dashboard.view.php`, dan `tests/b5_warehouse_procurement_gate.php`.
- Uji gate otomatis [tests/b5_warehouse_procurement_gate.php](../tests/b5_warehouse_procurement_gate.php) lulus **15/15** skenario:
  - Cabang 1 alokasi stok tersedia (`10 -> 6`, WO tetap `Open`).
  - Reversal pengeluaran stok (`6 -> 10`, status `REVERSED`).
  - Ketersediaan parsial (`stock 3`, minta `5` → alokasi `3`, kurang `2` → auto SPB + WO menjadi `Waiting Part`).
  - Deteksi stagnan `> 2 hari` (simulasi umur 4 hari masuk `followup_queue`), lalu follow-up mereset umur status ke `0 hari` dan mengeluarkannya dari antrean stagnan.
  - Penyelesaian Cabang 2 (`PO Approved → receivePoAndHandoverToWo` → PO `Received`, SPB `Issued`, WO otomatis kembali `In Progress`).
  - Audit & rekonsiliasi item SPB tanpa `part_id` ke master part dengan konversi `1 Drum = 200 Liter`.
  - Pembersihan seluruh data uji QA.
- Uji statis keamanan [tests/security_static.php](../tests/security_static.php) lulus **39/39**.
- Smoke Apache `GET /ServicePlan-BRA/api/warehouse_procurement.php?action=monitor` tanpa sesi mengembalikan HTTP `401`.

**Gate yang tersisa** · Uji transaksi pilot bersama Gudang, Pengadaan (Bu Widya), dan Maintenance, termasuk kesepakatan definisi SLA 2 hari (hari kalender vs. hari kerja) serta pembersihan daftar part duplikat/tanpa nomor pada master data produksi.
