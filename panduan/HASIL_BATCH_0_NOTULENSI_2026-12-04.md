# Hasil B0 — Rekonsiliasi Laragon2 dan master data

**5 Desember 2026 · Commit acuan `90650e7` · Status staging lulus rekonsiliasi, kandidat pilot menunggu validasi Equipment**

[Implementation plan](../IMPLEMENTATION_PLAN_NOTULENSI_2026-12-04.md) · [Skrip rekonsiliasi](../scripts/reconcile_laragon_b0.php)

## Manifest

| Sumber | Periode atau snapshot | SHA-256 |
|---|---|---|
| `scripts/u646470441_ServicePlanBRA.sql` | Dump 4 Desember 2026 | `ACB5973B7D23941719B26BB20D9BFA2BE08C783D30426D91B16C2D095A1CBEE6` |
| `C:/laragon2/backups/ServicePlan-BRA/pre-sync-20261205-125834.sql` | Backup database lokal sebelum penggabungan | `E3A93C4392AA141049FD8090632592F5D1DFAFFA4B03C9AE15E834AEB2C93CA2` |

Kunci pencocokan memakai username, ID stabil aset dan WO, nomor SPB/PO, part number, ID laporan atau client key, serta kombinasi template key dan versi. Salinan restore berada di `serviceplan_bra_b0_restore_20261205`, staging di `serviceplan_bra_20261204`, dan aplikasi aktif masih menunjuk `u646470441_ServicePlanBRA`.

## Hasil penggabungan staging

| Objek | Hasil |
|---|---:|
| Laporan | 131 → 144 |
| Item dan audit laporan yang dibawa | 25 item, 230 entri audit |
| WO | 1.247 → 1.249, dengan 6 entri timeline lokal |
| Pengadaan | 5 SPB dan 7 item, 2 PO dan 4 item, 5 approval dan 2 keputusan PO |
| Relasi laporan | 1 WO, 2 SPB dan 2 PO |
| Biaya dan histori persediaan | 1 entri biaya pengadaan dan 1 mutasi dengan reversal yang sudah tercatat |
| Akun | 16 username lokal tersedia dengan hash password lokal. `martin_planner` mendapat ID 91 dan `maintenance_planner` mempertahankan ID 3 |
| Data baseline | 437 aset, 1.681 parts, 986 snapshot operasi, 1.065 item Batch 31 |

Uji restore membandingkan jumlah baris dan checksum tujuh tabel: users, assets, work_orders, report_records, report_items, inventory_transactions, dan app_data_migrations. Seluruhnya cocok. Preview transaksi di-rollback, penerapan staging berhasil, dan penerapan ulang keluar melalui marker `LOCAL_B0_RECONCILIATION_20261205` tanpa penulisan. Pemeriksaan setelah apply menemukan nol laporan lokal hilang, nol perbedaan hash untuk akun lokal, dan nol relasi laporan aktif tanpa induk WO, SPB, atau PO.

## Pengecualian dan keputusan pilot

| Pemeriksaan | Temuan | Tindak lanjut |
|---|---|---|
| Identitas aset | 0 kode atau lambung kosong, 0 kode ganda, 22 kelompok plat berulang pada aset berstatus aktif | Equipment menilai pasangan kendaraan dan membekukan ID unit pilot |
| Lokasi dan proyek | 0 ID lokasi kosong. Ada 119 proyek kosong, termasuk 60 dari 370 aset dengan `is_active=1` | PIC Proyek mengonfirmasi assignment dan menentukan daftar unit pilot |
| GPS | 428 aset tanpa koordinat valid pada master, termasuk 361 aset dengan `is_active=1` | Cocokkan dengan register device dan telematika di B2. Koordinat kosong belum menyatakan perangkat GPS tidak terpasang |
| PIC | 252 aset tanpa operator pada master | Equipment memvalidasi PIC operasional. Nama operator merupakan petunjuk, sementara PIC perlu persetujuan |
| Arsip | 67 penanda arsip aset, 0 aset aktif beririsan | Equipment mengonfirmasi klasifikasi arsip dan unit terjual untuk sampel pilot |
| Data lokal di luar penggabungan | Satu aset QA `DT-41006` berkode `QA-FINISH-ASSET-01` hanya ada di database lama. Lokasi ID 847 memiliki nama berbeda di kedua sumber | Data QA dan pemetaan yang belum disetujui tetap tersedia di database lama dan backup |
| Laporan LHO historis | 15 entri memiliki timestamp lokal lebih baru. Payload standar dan draft sama. Field data objek kosong pada sampel yang diperiksa | Versi dump dipertahankan di staging. Database lama menyimpan versi lokal |

**Syarat pengalihan** — Ada 181 kandidat awal yang memiliki kode, lambung, proyek, lokasi, dan operator terisi. Equipment menetapkan daftar unit pilot dan menerima pengecualian per unit. Lakukan HTTP smoke pada staging dengan akun yang berwenang dan sesi baru sebelum pengalihan, lalu ulangi setelah pengalihan. Simpan konfigurasi lama untuk pengalihan balik bila verifikasi gagal.
