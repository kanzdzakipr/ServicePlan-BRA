# Pemetaan SOP BRA-CEM-039 ke Fitur ServicePlan-BRA & Daftar Gap (B8)

**Kode SOP:** `BRA-CEM-039` Revisi `00` (17 November 2026) — *Prosedur Rencana Pengelolaan Pemeliharaan Peralatan*  
**Sumber:** [07_Prosedur_Rencana_Pengelolaan_Pemeliharaan_Peralatan.md](../material/Laporan_Divisi_Equipment_dan_Aset_November_2026/07_Prosedur_Rencana_Pengelolaan_Pemeliharaan_Peralatan.md) (PDF hlm. 174–182)  
**Fixture Terstruktur:** [sop_bra_cem_039_matrix.json](../scripts/data/nov2026_report_b8/sop_bra_cem_039_matrix.json)  
**Tanggal Audit:** 17 Desember 2026  
**Status:** Siap ditinjau & dikonfirmasi Pemilik Proses *(sesuai ketentuan B8: perubahan fitur untuk gap hanya dikerjakan setelah dikonfirmasi pemilik proses)*

---

## 1. Pemetaan Peran SOP (hlm. 177) ke Matriks RBAC ServicePlan-BRA (11 Role)

| Peran di SOP BRA-CEM-039 | Tanggung Jawab Utama (PDF hlm. 177–182) | Mapping Role RBAC Aktif (`AuthMiddleware`) | Cakupan | Gap Terkait |
| --- | --- | --- | --- | --- |
| **General Manager** | Menyetujui kebijakan maintenance dan KPI | `Administrator`, `Equipment Manager`, `Direksi` *(view-only KPI)* | Terpenuhi | — |
| **Maintenance Manager** | Mengontrol jadwal maintenance & menyetujui perbaikan pihak ketiga | `Equipment Manager` (`wo: RCUA`, `pm: RCUA`, `approval: RA`) | Sebagian | `GAP-02`, `GAP-06` |
| **ECC (Equipment Control Center)** | Monitoring HM, membuat daftar due service, monitoring KPI | `Maintenance Planner` & `Asset Manager` | Sebagian | `GAP-01`, `GAP-03` |
| **Planner** | Menyusun jadwal PM dan Work Order | `Maintenance Planner` (`wo: RCUA`, `pm: RCUA`, `logistics: RCU`) | Terpenuhi | `GAP-01`, `GAP-02` |
| **Supervisor Maintenance** | Mengatur mekanik & waktu pekerjaan, verifikasi penutupan WO | `Equipment Manager` / `Maintenance Planner` / `Mekanik Senior` | Sebagian | `GAP-03`, `GAP-05` |
| **Mekanik** | Melaksanakan PM sesuai checklist & pekerjaan WO | `Mekanik Senior`, `Mekanik Junior / Helper`, `Welder / Fabrikator` | Terpenuhi | `GAP-05` |
| **Operator** | Daily Inspection (*pre-trip*/P2H) & pelaporan HM | `Mekanik Junior / Helper` / `Inspector K3L / Safety` | Sebagian | `GAP-03`, `GAP-07` |
| **Warehouse** | Menyiapkan sparepart & consumable, pengeluaran barang, SPB/PO | `Logistic Head` (`logistics: RCUA`, `approval: RA`) | Terpenuhi | — |
| **Safety Officer (K3)** | Analisis bahaya/risiko & izin kerja perbaikan risiko tinggi (Pasal 5i) | `Inspector K3L / Safety` (`inspection: RCUA`, `hse: RCUA`) | Sebagian | `GAP-04` |
| **CEM Supt / Project Manager (User)** | Review & approve jadwal PM, mobilisasi unit dari/ke lapangan | `Equipment Manager` / `Asset Manager` | Sebagian | `GAP-02`, `GAP-03`, `GAP-08` |

---

## 2. Pemetaan 4 Alur Utama SOP ke Modul & Endpoint ServicePlan-BRA

| Kode Alur | Ruang Lingkup SOP (Halaman PDF) | Endpoint & Tabel ServicePlan-BRA yang Sudah Tersedia | Status Kesiapan |
| --- | --- | --- | --- |
| **PROC-A (Minor PM)** | Perawatan ringan 10 jam (harian), 50 jam (mingguan), 100–125 jam (2-mingguan); 14 langkah swimlane (hlm. 178–179) | `api/pm_plans.php` (`pm_plans`, `pm_forecast_adjustments`), `api/work_orders.php` (`work_orders`, `work_order_photos`, `work_order_mechanics`), `api/mechanic_tasks.php`, `api/daily_monitor.php` | Siap sebagian (`GAP-01, 02, 05, 08`) |
| **PROC-B (Major PM + Part)** | Perawatan berat 250 jam (bulanan), 750 jam (triwulanan), 1.500 jam (6-bulanan) + pengadaan & penggantian part (hlm. 178, 180) | `api/pm_plans.php`, `api/work_orders.php`, `api/warehouse_procurement.php` (`wo_stock_allocations`, `parts`, `inventory_transactions`), `api/spb_workflow.php` (`spb_requests`), `api/purchase_order_approval.php` (`purchase_orders`) | Siap sebagian (`GAP-01, 02, 05, 08`) |
| **PROC-C (Breakdown & Repair)** | Laporan kerusakan proyek, pemeriksaan ulang, perbaikan lapangan skala kecil vs bengkel skala besar, pihak ketiga, izin kerja K3, test fungsi (Pasal 5 & 10, hlm. 177, 181–182) | `api/daily_monitor.php` (`daily_unit_statuses`), `api/work_orders.php` (`wo_target_revisions`, `verify-close`), `api/warehouse_procurement.php`, `hse_accidents` | Siap sebagian (`GAP-04, 05, 06`) |
| **PROC-D (Pra-Mobilisasi & Operasi)** | Pemeriksaan pra-mobilisasi, monitoring izin/STNK/KIR/SILO, *pre-trip inspection* harian, *spot check*, baseline armada (Pasal 9 & 10a, hlm. 180–182) | `api/inspections.php` (`inspections`), `api/asset_files.php` (`asset_documents` S46), `api/kpi.php` (`telematics_logs`), `fleet_warnings` | Siap sebagian (`GAP-03, 07`) |

---

## 3. Daftar Gap untuk Konfirmasi Pemilik Proses (8 Item)

> **Catatan Tata Kelola:** Seluruh 8 gap di bawah ini **belum diterapkan** ke skema produksi sebelum disetujui pemilik proses terkait.

| ID | Area SOP | Prioritas | Kondisi Saat Ini di Kode | Usulan Perubahan Jika Disetujui | Pemilik Keputusan | Status |
| --- | --- | --- | --- | --- | --- | --- |
| **GAP-01** | Interval PM Minor vs Major (`hlm. 178`) | **Tinggi** | `pm_plans` hanya menyimpan 1 kolom `interval_hm` tanpa tier (`10/50/125/250/750/1500`) dan tanpa pembeda `HM/KM` vs `Calendar`. | Tambah `pm_category` (`MINOR`/`MAJOR`), `pm_tier_code`, `trigger_basis`, dan checklist per tier. | Maintenance Manager & Planner | `Menunggu Konfirmasi` |
| **GAP-02** | Approval Jadwal PM & Otorisasi `api/pm_plans.php` (`hlm. 179–180`) | **Tinggi** | `publish_next_month` / `POST` langsung membuat `PLANNED` tanpa tahap review/approve CEM Supt atau Maintenance Manager, dan `POST` belum menegakkan permission `pm.write`/`pm.approve`. | Tambah status `DRAFT_SCHEDULE → APPROVED_SCHEDULE` serta guard `AuthMiddleware::checkAccess('pm', 'C'/'A')`. | Maintenance Manager & CEM Supt | `Menunggu Konfirmasi` |
| **GAP-03** | Role Terpisah (`Operator`, `ECC`, `Supervisor`, `Project User`) (`hlm. 177`) | **Sedang** | Matriks RBAC memakai 11 role; empat jabatan SOP tersebut berbagi akun/role eksisting. | Konfirmasi apakah cukup dipetakan via alias jabatan atau perlu penambahan role baru di RBAC. | GM Asset & Equipment / HRD | `Menunggu Konfirmasi` |
| **GAP-04** | Gate Izin Kerja K3 / JSA untuk Perbaikan Risiko Tinggi (`Pasal 5i`) | **Tinggi** | Modul HSE fokus pada insiden/accident hold (`schema_s09`); WO risiko tinggi belum mewajibkan JSA/PTW & approval `Inspector K3L / Safety`. | Tambah `is_high_risk_k3`, `work_permit_no`, `safety_approved_by/at` sebelum WO risiko tinggi dieksekusi. | Inspector K3L & Maintenance Manager | `Menunggu Konfirmasi` |
| **GAP-05** | Test Fungsi (`Result OK?`) & Serah Terima Pengembalian Unit (`Pasal 5j`, `hlm. 179–180`) | **Tinggi** | `MechanicOfflineService::verifyAndClose` sudah mewajibkan 3 foto (`before`/`during`/`after`) + verifikasi atasan, tetapi belum ada form `Test Fungsi (PASS/FAIL)` + rework loop & tanda terima pengembalian unit ke User. | Tambah `function_test_result`, `rework_count`, dan `returned_to_field_at` / tanda terima User pada WO. | Maintenance Manager & Project User | `Menunggu Konfirmasi` |
| **GAP-06** | Approval Perbaikan Pihak Ketiga & Bengkel Eksternal (`Pasal 5f`, `10b`) | **Sedang** | Belum ada klasifikasi `FIELD_MINOR` / `WORKSHOP_MAJOR` / `THIRD_PARTY_VENDOR` dan approval manajer khusus vendor eksternal pada WO. | Tambah `repair_scope`, `third_party_approval_status`, dan tautan mutasi ke `asset_movements`. | Maintenance Manager & Procurement | `Menunggu Konfirmasi` |
| **GAP-07** | Inspeksi Pra-Mobilisasi, *Spot Check* & Gate Izin Kedaluwarsa (`Pasal 9a, 9e, 10a`) | **Sedang** | `asset_documents` (S46) menandai `EXPIRED` dan `inspections` mencatat P2H, tetapi belum ada tipe `PRE_MOBILIZATION` / `SPOT_CHECK` serta blokir mobilisasi saat SILO/KIR habis. | Tambah `inspection_type` dan peringatan/blokir otomatis saat mobilisasi unit dengan dokumen `EXPIRED`. | Tim CE / Asset Manager & K3L | `Menunggu Konfirmasi` |
| **GAP-08** | Notifikasi Penarikan Unit ke User Proyek & Unit Pengganti (`Pasal 10c`, `hlm. 179–180`) | **Rendah** | Rule notifikasi PM belum di-UAT dengan user proyek dan belum ada kolom opsional unit pengganti sementara (*standby replacement*). | Aktifkan rule notifikasi PM H-3/H-1 ke penerima proyek + field `replacement_asset_id` opsional. | Planner & Project Control | `Menunggu Konfirmasi` |

---

## 4. Hasil Simulasi Uji Dua Skenario & Otorisasi (`tests/b8_sop_bra_cem_039_mapping_test.php`)

1. **Skenario 1 — Siklus Minor PM (Jadwal → JO/WO → Mekanik & 3 Foto → Verifikasi Atasan → Histori Servis):** Lulus uji integrasi rollback-safe terhadap `pm_plans`, `work_orders`, `work_order_photos`, `MechanicOfflineService::verifyAndClose()`, dan status akhir `COMPLETED`.
2. **Skenario 2 — Siklus Major PM + Penggantian Part (250 HM → WO → Cek Stok & Alokasi Gudang / SPB → Validasi Akhir → Pengembalian Unit):** Lulus uji integrasi rollback-safe terhadap `pm_plans`, `WorkOrderSupport::checkPartsAvailability()`, `WarehouseProcurementService::evaluateAndAllocateWoStock()`, `MechanicOfflineService::verifyAndClose()`, dan pengembalian status unit `READY`.
3. **Uji Otorisasi RBAC:** Lulus verifikasi `tests/f0_user_authorization.php` (41/41 PASS) dan matriks `AuthMiddleware` (memastikan role tanpa wewenang seperti `Mekanik Junior / Helper` & `Direksi` tidak memiliki aksi `A` approval pada WO/PM/Logistik).
