# Asesmen Status Implementasi Berdasarkan Notulensi Pertemuan

> **Tanggal asesmen:** 4 Desember 2026  
> **Proyek:** ServicePlan-BRA / FleetMonitor  
> **Basis asesmen:** dokumen kebutuhan, dokumen pencocokan laporan keuangan, kode aplikasi, automated test, dan database Laragon aktif  
> **Kode status:** `SELESAI` · `SEBAGIAN` · `BELUM` · `PERLU KEPUTUSAN/UAT`

## 1. Dokumen Referensi

1. [`DEKOMPOSISI_KEBUTUHAN_KLIEN_DAN_BACKLOG_IMPLEMENTASI_2026-10-31.md`](DEKOMPOSISI_KEBUTUHAN_KLIEN_DAN_BACKLOG_IMPLEMENTASI_2026-10-31.md)
2. [`LAPORAN-KEUANGAN/00_README_dan_Pencocokan_Fitur_Web.md`](LAPORAN-KEUANGAN/00_README_dan_Pencocokan_Fitur_Web.md)
3. [`../TASK_TERBUKA_06112026.md`](../TASK_TERBUKA_06112026.md)
4. Kode aplikasi aktif pada `dashboard.view.php`, `scripts/dashboard.js`, `api/`, dan `core/`.
5. Database lokal Laragon `u646470441_ServicePlanBRA` setelah sinkronisasi 4 Desember 2026.

## 2. Kesimpulan Eksekutif

Secara kode, sebagian besar revisi sudah mulai atau selesai diimplementasikan. Namun aplikasi belum dapat dinyatakan selesai secara operasional karena database Laragon aktif tertinggal dari klaim pada dokumen status.

Perbedaan utama antara dokumentasi dan database aktual adalah sebagai berikut.

| Objek | Klaim dokumentasi | Kondisi database Laragon aktif |
|---|---:|---:|
| Master part | 1.681 part | 721 part |
| Part terklasifikasi | Genuine/Non-Genuine dan kelompok part tersedia | Seluruh 721 part masih `UNVERIFIED`; 0 memiliki `part_group` |
| UOM part | Base UOM, transaction UOM, dan faktor konversi tersedia | 0 part memiliki konfigurasi UOM/faktor konversi lengkap |
| Master aset | 367 aset dan 0 nomor lambung kosong | 342 aset; 221 nomor lambung kosong |
| Absensi/lembur | Data Januari–Oktober tersedia | 27 baris, seluruhnya periode Januari 2026 |
| Penyesuaian forecast PM | Fitur selesai | 0 penyesuaian pada `pm_forecast_adjustments` |
| Jadwal PM hasil generator | Preview/publish tersedia | 0 record menggunakan `generation_key` |
| WO multi-mekanik | Fitur tersedia | 0 WO memiliki lebih dari satu mekanik pada struktur multi-PIC |
| Link SPB ke WO | Alur tersedia | 1 dari 6 SPB terhubung ke WO |
| Link item SPB ke PM | Struktur tersedia | 0 item SPB terhubung ke PM |

Penyebab utama gap deployment adalah proses sinkronisasi normal mempertahankan database dan hanya menjalankan sebagian migrasi. Migrasi data master part Dany/Fadly, normalisasi aset Samsul, dan batch absensi lanjutan belum menjadi bagian dari alur sinkronisasi normal.

## 3. Asesmen Enam Revisi Utama

| No. | Revisi | Status aktual | Bukti dan gap |
|---:|---|---|---|
| 1 | People & KPI: hapus tulisan P. Martin dan D3 Akuntansi; tampilkan KPI Planner | `SELESAI` | String personal sudah tidak ditemukan pada kode aktif maupun database. KPI Planner memakai realisasi PM dan menampilkan `Tidak ada data` bila sumber kosong. |
| 2 | Pindahkan valuasi aset ke Keuangan dan hanya dapat dilihat Administrator | `SELESAI` | Permission `asset_valuation.read`, proteksi endpoint, penyaringan field, panel admin-only, dan 9 record valuasi tersedia. |
| 3 | Upload data absensi dan lembur mekanik | `SEBAGIAN` | UI upload, template CSV, preview, API, serta tabel bulanan sudah tersedia. Database aktif baru mempunyai 27 baris untuk Januari 2026; data Mei–Oktober belum terpasang. |
| 4 | Laporan otomatis sesuai format “Update Dumptruck 30.10.2026” menggunakan data WO | `SEBAGIAN` | Sebanyak 13 laporan, 986 snapshot, dan 75 aset terbaru sudah diintegrasikan. Produktivitas terhubung ke WO. Generator XLSX yang mengikuti format final Widya belum dibuat. |
| 5 | Fitur ekspor pada setiap menu | `SEBAGIAN` | Ekspor tersedia untuk WO, PM, part belum terpenuhi, KPI, HSE, P2H, produktivitas, kontrak, biaya tertentu, dan lokasi. Belum konsisten pada seluruh dataset operasional. Ekspor Biaya masih membuka endpoint JSON, bukan file CSV melalui engine terpusat. |
| 6 | Menu cancel agar kesalahan input dapat dibatalkan tanpa approval atasan | `SEBAGIAN` | Owner-cancel tersedia untuk WO dan SPB; void/reversal tersedia untuk laporan dan biaya; revisi tersedia untuk Master Asset. Belum menjadi pola seragam pada seluruh transaksi/menu. |

## 4. Asesmen Notulensi Cepat

| No. | Kebutuhan/temuan | Status | Hasil asesmen |
|---:|---|---|---|
| 1 | Monitoring sesuai job description Dheny | `SEBAGIAN` | Hak akses menu sudah dibedakan berdasarkan role, tetapi dashboard utama belum menyusun kartu dan prioritas kerja khusus berdasarkan job description. |
| 2 | Tabel asal data dan alur penyajian sampai WO | `SEBAGIAN` | KPI dan Produktivitas sudah menampilkan formula, periode, jumlah record, sumber tabel, dan WO. Metadata tersebut belum seragam pada seluruh kartu/tabel. |
| 3 | Genuine/Non-Genuine, Filter Udara/Filter Oli, SKU, dan perbaikan grid | `SEBAGIAN` | Engine klasifikasi, filter UI, badge, sticky header, pagination, dan horizontal scroll sudah dibuat. Database aktif belum menerima klasifikasi dan UOM hasil migrasi. |
| 4 | Approval dapat langsung print | `SELESAI` | Draft/Submitted dicetak dengan watermark `DRAFT · TIDAK RESMI`; Approved/Ordered/Issued/Closed dicetak sebagai dokumen resmi. |
| 5 | Reject SPB memiliki pilihan revisi atau batal | `SELESAI` | Status `Revision Required`, `Rejected`, `Cancelled`, owner-cancel, withdraw, serta revisi bernomor tersedia. |
| 6 | Surat menyurat tidak menghasilkan nomor/data ganda | `SELESAI` | Version chain, audit, idempotency key, dan larangan menggunakan kembali nomor yang sudah void telah tersedia. |
| 7 | Mekanik operasional menerima WO melalui web | `SEBAGIAN` | Alur dan akun mekanik tersedia. Pilot lapangan, regu/shift, SOP mobile, dan bukti adopsi belum dilakukan. |
| 8 | Tambahkan DT-003 ke tabel PM, cek kalender November dan interval 1.500–1.800 KM | `BELUM` | DT-00003 ditemukan sebagai Dump Truck, tetapi interval service, target KM, tanggal forecast, dan record `pm_plans` masih kosong. |
| 9 | Koreksi nama unit, nomor lambung, dan kategori Mercy menjadi Dump Truck | `SEBAGIAN` | Unit Mercedes/Mercy sudah dikategorikan sebagai Dump Truck. Sebanyak 221 dari 342 aset masih tidak memiliki nomor lambung. |
| 10 | Pastikan seluruh grid/data terunggah lengkap | `BELUM` | Belum tersedia manifest lengkap berisi file sumber, jumlah harapan, jumlah diterima, ditolak, duplikat, dan saldo kontrol per batch. |
| 11 | Edit/revisi langsung pada Preventive | `PERLU KEPUTUSAN/UAT` | UI/API revisi, alasan wajib, actor, tanggal lama/baru, dan audit sudah dibuat. Database aktif belum mempunyai transaksi penyesuaian nyata. |
| 12 | Long Standby/Breakdown menggeser estimasi tanggal service | `PERLU KEPUTUSAN/UAT` | Engine mempertahankan target meter dan hanya menggeser tanggal estimasi. Belum ada contoh penggunaan nyata pada database aktif. |
| 13 | Penambahan JO pada realisasi Preventive | `SEBAGIAN` | Field dan alur JO tersedia, tetapi 0 dari 2 riwayat service lokal memiliki nomor JO. |
| 14 | Otomasi jadwal service bulan berikutnya | `PERLU KEPUTUSAN/UAT` | Preview/publish dan `generation_key` idempoten tersedia. Belum pernah digunakan pada database aktif. |
| 15 | Update progres dalam WO | `SELESAI` | Sebanyak 364 WO mempunyai timeline/progres yang dapat dibaca. Rekapitulasi harian WO juga tersedia. |
| 16 | Request part terhubung ke logistik | `SEBAGIAN` | Alur kode tersedia, tetapi data nyata masih minim: hanya 1 dari 6 SPB terhubung ke WO. |
| 17 | Satu WO dapat memiliki lebih dari satu mekanik | `SEBAGIAN` | Backend mendukung maksimal 20 mekanik, tetapi database aktif belum mempunyai WO multi-mekanik. |
| 18 | Cocokkan spare part dengan SPB yang sudah ada | `SEBAGIAN` | Semua 4 item SPB lokal memiliki nomor part, tetapi linkage WO/PM/unit dan volume data transaksi belum memadai. |
| 19 | Satuan oli/benda cair diseragamkan menjadi liter | `SEBAGIAN` | Engine mendukung Drum 200 L, Drum 209 L, Pail 20 L, dan snapshot faktor transaksi. Database aktif belum mempunyai UOM/faktor konversi pada master part. |

## 5. Asesmen Modul Keuangan

### 5.1 Yang sudah dikerjakan

- Budget resmi bulanan sebesar `Rp773.876.683` sudah masuk untuk Januari–Desember 2026.
- Realisasi Januari–Oktober 2026 sudah tercatat pada `cost_financial_monthly`.
- Panel Laba-Rugi, kontrak sewa alat eksternal, ranking biaya per alat, dan perbandingan harga vendor sudah ditambahkan pada UI.
- Valuasi aset sudah ditempatkan di area Keuangan dan dilindungi untuk Administrator.
- Database memiliki 9 record valuasi dengan total biaya repair sekitar `Rp2,856 miliar`.

### 5.2 Yang masih sebagian

- Panel Laba-Rugi, sewa eksternal, ranking, dan perbandingan vendor masih berasal dari array statis di `dashboard.view.php`, belum dari pipeline database yang dapat diperbarui melalui impor berikutnya.
- Rekonsiliasi nilai valuasi dan biaya repair terhadap sumber terbaru masih membutuhkan UAT Keuangan.
- Ekspor Biaya belum konsisten menggunakan `core/ExportService.php` dan `api/exports.php`.

### 5.3 Yang belum dikerjakan

- Buku besar belum diimpor penuh. Database lokal hanya mempunyai 5 transaksi aktif senilai sekitar `Rp48,8 juta`, dengan tanggal terakhir 9 Agustus 2026.
- Sumber Excel memiliki 28.320 transaksi sampai Oktober 2026; seluruh transaksi tersebut belum direkonsiliasi ke `asset_cost_transactions`.
- Belum tersedia laporan kontrol yang membandingkan jumlah baris, total nominal, unit, kategori, dan vendor antara Excel dan database.

## 6. Hasil Pengujian

| Area uji | Hasil |
|---|---:|
| KPI dan keterlacakan formula | 20/20 lulus |
| Produktivitas berbasis telematika/LHO/WO | 72/72 lulus |
| Integrasi Update Dump Truck | 19/19 lulus |
| Print SPB, aging part, rekap WO, dan keamanan CSV | 21/21 lulus |
| Revisi input SPB/WO/Master Asset | Lulus pemeriksaan statis |
| Privasi valuasi dan penghapusan data personal | Lulus |
| Grid Master Part | UI lulus; integritas database hanya 13/17 |

Kegagalan integritas Master Part bukan berasal dari komponen UI, melainkan karena data migrasi master part dan UOM belum diterapkan pada database Laragon aktif.

## 7. Keputusan dan Input Klien yang Masih Dibutuhkan

1. Template XLSX final “Update Dumptruck” dari Widya, termasuk urutan kolom, sheet, warna, dan legenda status.
2. Validasi Widya terhadap aturan print: draft memakai watermark dan approved menjadi dokumen resmi.
3. Daftar mekanik aktif per regu/shift dan penentuan mekanik lead versus anggota.
4. Contoh transaksi riil WO → SPB → logistik → fulfilment.
5. Validasi Samsul terhadap mapping nama unit dan nomor lambung yang masih kosong.
6. Parameter DT-003: meter terakhir, interval resmi 1.500/1.800 KM, laju KM harian, dan tanggal service terakhir.
7. Ambang resmi Long Standby dan Breakdown yang digunakan untuk forecast.
8. Faktor isi setiap kemasan cair; sistem tidak boleh menganggap semua drum berisi 200 liter.
9. Manifest setiap file impor: nama file, jumlah record harapan, primary key, aturan duplikat, dan saldo kontrol.

## 8. Prioritas Tindak Lanjut

### P0 — Sinkronisasi dan integritas data

1. Tambahkan `migrate_master_parts_dany_fadly.php` ke alur sinkronisasi Laragon.
2. Tambahkan `migrate_normalize_assets_samsul.php` ke alur sinkronisasi Laragon.
3. Terapkan batch absensi lanjutan Mei–Oktober 2026.
4. Jalankan backup dan rekonsiliasi sebelum serta sesudah migrasi.
5. Ulangi seluruh automated test dan bandingkan angka database dengan dokumen status.

### P1 — UAT operasi inti

1. Konfigurasikan DT-003 pada PM.
2. Uji revisi forecast Long Standby/Breakdown.
3. Uji preview dan publish jadwal bulan berikutnya.
4. Jalankan pilot WO dengan dua atau lebih mekanik.
5. Jalankan transaksi nyata WO → SPB → logistik → fulfilment.
6. Uji realisasi PM dengan JO dan pembentukan next plan.

### P2 — Reporting, ekspor, dan keuangan

1. Finalisasi template “Update Dumptruck” dan generator XLSX.
2. Lengkapi ekspor untuk seluruh dataset operasional yang relevan.
3. Perbaiki ekspor Biaya agar menggunakan engine CSV terpusat.
4. Impor dan rekonsiliasi 28.320 transaksi buku besar.
5. Pindahkan panel keuangan statis menjadi dataset database yang dapat diperbarui.

### P3 — Adopsi

1. Rekam video demo mekanik setelah UI pilot stabil.
2. Siapkan SOP satu halaman untuk menerima WO, memperbarui progres, meminta part, dan menutup WO.
3. Tetapkan PIC support dan periode pilot lapangan.

## 9. Kesimpulan Akhir

Backlog 31 Oktober 2026 sudah tidak sepenuhnya mencerminkan kondisi kode terkini karena banyak implementasi ditambahkan setelah tanggal tersebut. Sebaliknya, dokumen status 16 November 2026 terlalu optimistis bila dibandingkan dengan database Laragon aktif.

Status paling tepat saat ini adalah:

- **Kode aplikasi:** mayoritas fondasi dan alur utama sudah tersedia.
- **Database lokal:** belum menerima seluruh migrasi dan data yang diklaim selesai.
- **UAT operasional:** masih diperlukan untuk PM adaptif, WO multi-mekanik, penggunaan JO, fulfilment part, dan adopsi mekanik.
- **Pelaporan final:** format Update Dump Truck, ekspor lintas dataset, dan buku besar Keuangan masih perlu dituntaskan.

Aplikasi sebaiknya belum dinyatakan `100% selesai` sampai migrasi data, rekonsiliasi, dan UAT per role telah lulus.
