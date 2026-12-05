# Batch Implementation Plan Penuntasan Notulensi

**Proyek:** ServicePlan-BRA  
**Tanggal baseline:** 4 Desember 2026  
**Sumber asesmen:** `material/ASESMEN_STATUS_IMPLEMENTASI_NOTULENSI_2026-12-04.md`  
**Tujuan:** menuntaskan item yang belum selesai tanpa merusak data operasional Laragon yang sudah berjalan.

---

## 1. Baseline yang Sudah Diverifikasi

Sebelum rencana ini dibuat, repository telah disinkronkan ke Laragon melalui `scripts/sync_to_laragon.ps1`.

Hasil sinkronisasi:

- Kode aplikasi tersalin ke `C:\laragon\www\ServicePlan-BRA`.
- Database dipertahankan; tidak dilakukan full import, drop tabel, atau reseed.
- Migrasi tambahan yang saat ini terdaftar pada skrip sinkronisasi berhasil dijalankan.
- Arsip `material` tersinkron sebanyak 268 dokumen dengan 0 perbedaan hash.
- Aplikasi merespons pada `http://localhost/ServicePlan-BRA/dashboard.php` dengan HTTP 302 menuju autentikasi.

Baseline database setelah sinkronisasi:

| Indikator | Nilai | Makna untuk implementasi |
|---|---:|---|
| Master part | 721 | Data tersedia, tetapi belum diklasifikasikan secara operasional. |
| Part memiliki kelompok | 0 | Migrasi genuine/non-genuine dan kelompok filter belum diterapkan ke database aktif. |
| Part memiliki UOM | 0 | Normalisasi drum/liter belum diterapkan ke database aktif. |
| Master asset | 342 | Data tersedia untuk dinormalisasi. |
| Asset tanpa nomor lambung | 221 | Perlu rekonsiliasi dan persetujuan data, bukan sekadar pengisian otomatis. |
| Baris absensi | 27 | Baru satu periode yang tampak aktif. |
| Periode absensi | 1 | Data Mei–Oktober 2026 belum terbukti lengkap di database aktif. |
| Penyesuaian forecast PM | 0 | Fitur ada, tetapi belum dipakai/dibuktikan pada data operasional. |
| Jadwal PM hasil generator | 0 | Generator perlu pilot dan UAT. |
| WO dengan lebih dari satu mekanik | 0 | Kapabilitas ada, tetapi belum terbukti dalam alur operasional. |
| WO terhubung SPB | 1 | Integrasi ada namun sampel operasional masih sangat terbatas. |
| Item SPB terhubung master part | 0 | Rekonsiliasi SKU dan master part belum selesai. |

> Catatan penting: sinkronisasi kode **tidak sama** dengan penerapan seluruh skrip migrasi data. Beberapa skrip data yang sudah tersedia belum aman dimasukkan ke sinkronisasi otomatis karena belum memiliki dry-run, checksum sumber, dan jaminan idempotensi yang memadai.

---

## 2. Prinsip Pelaksanaan

1. **Tidak melakukan full re-import database** untuk deployment rutin.
2. **Backup wajib** sebelum perubahan skema atau migrasi data material.
3. Setiap migrasi harus mendukung minimal: preview/dry-run, apply eksplisit, pencatatan hasil, checksum sumber, dan pemeriksaan pengulangan.
4. Data QA menggunakan prefix khusus atau transaksi terisolasi; tidak mencampur data uji dengan data operasional.
5. Setiap batch ditutup dengan tes otomatis, rekonsiliasi data, dan bukti UAT sesuai peran.
6. Batch berikutnya hanya dimulai setelah release gate batch sebelumnya terpenuhi.
7. Perubahan sensitif—valuasi aset, biaya, pembatalan transaksi, approval, dan impor ledger—harus mengikuti RBAC dan audit trail.

---

## 3. Ringkasan Urutan Batch

| Batch | Fokus | Dependensi | Kompleksitas | Release gate utama |
|---|---|---|---|---|
| B0 | Kerangka migrasi aman dan baseline | - | M | Dry-run, ledger migrasi, backup, dan idempotency test lulus. |
| B1 | Paritas database: part, UOM, aset, absensi | B0 | L | Rekonsiliasi tiap sumber lulus dan tidak ada duplikasi. |
| B2 | Manifest impor dan kontrol kelengkapan data | B0 | M | Setiap impor memiliki status, jumlah sumber, sukses, gagal, dan selisih. |
| B3 | PM/forecast operasional termasuk DT-003 | B1, B2 | L | Pilot DT-003, penundaan long standby, generator, dan JO lulus UAT. |
| B4 | WO multi-mekanik sampai SPB dan logistik | B1, B2 | L | Satu alur nyata WO→SPB→pemenuhan part selesai dan terlacak. |
| B5 | Ekspor, dashboard jobdesc, asal data, dan cancel | B1, B2 | L | Matriks ekspor dan pembatalan lulus untuk seluruh menu operasional. |
| B6 | Laporan Dump Truck final dalam XLSX | B2, B3, B4 | L | Format disetujui Widya dan angka sama dengan WO sumber. |
| B7 | Impor ledger biaya dan dashboard keuangan dinamis | B0, B2 | XL | 28.320 baris dan total kontrol lolos rekonsiliasi. |
| B8 | UAT lintas peran, SOP, video, dan rilis | B3–B7 | M | Tidak ada defect kritis dan sign-off pengguna tersedia. |

Alur ketergantungan:

```text
B0 ──┬── B1 ──┬── B3 ──┐
     │        ├── B4 ──┼── B6 ──┐
     │        └── B5 ──┤        │
     ├── B2 ───────────┘        ├── B8
     └── B7 ────────────────────┘
```

---

## 4. Rincian Implementasi per Batch

## B0 — Kerangka Migrasi Aman dan Baseline

### Sasaran

Menjadikan setiap migrasi data dapat dipreview, diterapkan satu kali secara deterministik, diaudit, dan dipulihkan apabila gagal.

### Pekerjaan

- Buat migrasi aditif untuk tabel kontrol, misalnya:
  - `migration_runs` untuk nama migrasi, versi, checksum, status, waktu, dan ringkasan hasil;
  - `import_batches` untuk sumber data, periode, checksum file, jumlah baris, dan status rekonsiliasi;
  - `import_batch_errors` untuk kesalahan per baris tanpa menghentikan seluruh proses bila kebijakan mengizinkan.
- Buat runner migrasi terkontrol, misalnya `scripts/run_pending_data_migrations.php`, dengan opsi:
  - `--dry-run` sebagai default;
  - `--apply` untuk eksekusi eksplisit;
  - `--migration=<id>` untuk pembatasan target;
  - penolakan otomatis jika checksum yang sama sudah sukses diterapkan.
- Refactor skrip berikut agar memakai runner dan transaksi bila memungkinkan:
  - `scripts/migrate_master_parts_dany_fadly.php`;
  - `scripts/migrate_normalize_assets_samsul.php`;
  - `scripts/migrate_batch22_attendance_schema_and_users.php`;
  - `scripts/migrate_batch23_attendance_q3_jul_ags.php`;
  - `scripts/migrate_batch24_attendance_q3_q4_sep_okt.php`;
  - `scripts/migrate_batch25_attendance_mei_juni.php`.
- Hilangkan batch key berbasis timestamp untuk sumber yang sama; gunakan identifier deterministik dari versi migrasi + checksum sumber.
- Tambahkan tahapan runner ke `scripts/sync_to_laragon.ps1` hanya setelah semua migrasi terkait lulus idempotency test. Sinkronisasi rutin tetap tidak boleh otomatis menjalankan migrasi data berisiko tanpa flag eksplisit.
- Simpan baseline tabel, jumlah baris, dan control total sebelum dan sesudah migrasi.

### Verifikasi

- Menjalankan dry-run dua kali menghasilkan rencana perubahan yang sama.
- Menjalankan apply kedua pada checksum yang sama tidak menambah atau mengubah data.
- Kegagalan di tengah proses tidak meninggalkan data parsial.
- Backup dan prosedur restore diuji pada salinan database.

### Kriteria selesai

- Semua migrasi data B1 dan B7 terdaftar dalam ledger migrasi.
- Tidak ada skrip produksi yang harus dijalankan manual tanpa jejak audit.
- Tes baru yang disarankan:
  - `tests/migration_runner_idempotency.php`;
  - `tests/migration_runner_rollback.php`;
  - `tests/sync_migration_manifest_static.php`.

---

## B1 — Paritas Database Operasional

### Sasaran

Menerapkan data yang sudah disiapkan tetapi belum masuk ke database Laragon aktif: klasifikasi part, UOM, normalisasi unit, dan absensi mekanik.

### B1.1 Master part, genuine/non-genuine, SKU, dan UOM

- Preview hasil parsing `material/STOCK_GUDANG.md`.
- Terapkan kelompok minimal: genuine/non-genuine, filter udara, filter oli, dan kelompok lain yang dapat dipertanggungjawabkan dari sumber.
- Normalisasi satuan cair ke liter dengan tetap menyimpan:
  - UOM sumber;
  - faktor konversi;
  - volume standar kemasan;
  - nilai hasil konversi.
- Jangan menggabungkan SKU hanya berdasarkan nama mirip; gunakan part number/vendor mapping atau masukkan ke antrean review.
- Rekonsiliasi item SPB yang belum memiliki relasi ke master part.

### B1.2 Master unit dan nomor lambung

- Jalankan preview `scripts/migrate_normalize_assets_samsul.php`.
- Ekspor daftar 221 asset tanpa nomor lambung untuk review pemilik data.
- Pisahkan hasil menjadi:
  - cocok pasti berdasarkan kode/alias yang tervalidasi;
  - kandidat cocok yang memerlukan persetujuan;
  - tidak dapat dicocokkan.
- Perbaiki kategori unit, termasuk kasus merek/model yang salah digunakan sebagai kategori dan penyebutan `Mercy` versus `Dump Truck`.
- Jangan membuat nomor lambung final dari heuristik tanpa persetujuan pengguna data.

### B1.3 Absensi dan lembur mekanik

- Terapkan skema absensi dan migrasi periode Mei–Oktober 2026 melalui runner B0.
- Rekonsiliasi per periode: jumlah mekanik, hari hadir, jam kerja, lembur, dan baris ditolak.
- Pastikan unggah ulang sumber yang sama tidak menggandakan data.
- Pastikan akses unggah hanya untuk role berwenang dan hasil agregasi KPI dapat dibaca sesuai jobdesc.

### Verifikasi

- Gunakan tes yang sudah ada:
  - `tests/client_feedback_parts_uom_fulfilment.php`;
  - `tests/client_feedback_master_part_grid_ux.php`;
  - tes RBAC People & KPI dan upload absensi yang relevan.
- Tambahkan rekonsiliasi SQL sebelum/sesudah dan laporan exception.

### Kriteria selesai

- Kelompok part dan UOM tidak lagi kosong pada database aktif.
- Setiap item SPB baru dapat dipetakan ke SKU atau masuk antrean exception.
- Asset tanpa lambung memiliki status rekonsiliasi yang jelas; tidak harus dipaksa menjadi nol jika sumber belum tersedia.
- Seluruh periode absensi target tercatat dan lolos kontrol jumlah.

---

## B2 — Manifest Impor dan Kontrol Kelengkapan Data

### Sasaran

Menjawab temuan “grid harus dicek kembali agar data ter-upload lengkap” dengan kontrol yang berlaku untuk semua modul impor.

### Pekerjaan

- Buat komponen bersama, misalnya `core/ImportReconciliation.php`.
- Untuk setiap proses upload/impor, catat:
  - nama dan checksum file;
  - modul dan periode;
  - jumlah baris sumber;
  - berhasil dibuat, diperbarui, dilewati, dan gagal;
  - alasan gagal per baris;
  - user dan waktu eksekusi.
- Tambahkan halaman/section status impor dengan filter modul, periode, status, dan batch.
- Sediakan unduhan exception CSV agar data dapat diperbaiki dan diunggah ulang.
- Terapkan minimal pada absensi, master part, master asset, PM, WO/part request bila ada impor, dan ledger biaya.

### Kriteria selesai

- Pengguna dapat membuktikan apakah sebuah file sudah masuk lengkap tanpa memeriksa tabel satu per satu.
- Tidak ada status “sukses” bila jumlah sumber tidak sama dengan hasil + exception yang tercatat.
- Re-upload file identik ditolak atau diproses idempotent dengan pesan yang jelas.

---

## B3 — PM, Forecast, Long Standby, dan DT-003

### Sasaran

Membuktikan fitur PM yang sudah tersedia pada data operasional dan menutup kebutuhan forecast dinamis hingga bulan berikutnya.

### Pekerjaan

- Validasi master DT-003: unit, nomor lambung, odometer terakhir, interval service, rata-rata KM, dan status operasi.
- Masukkan DT-003 ke tabel/rencana PM setelah data sumber disetujui.
- Uji kalender eksekusi November dan proyeksi sampai Desember serta bulan berikutnya.
- Terapkan penyesuaian long standby sebagai input operasional yang memengaruhi forecast, dengan alasan, user, waktu, dan nilai sebelum/sesudah.
- Uji alur:
  1. preview jadwal bulan berikutnya;
  2. review planner;
  3. publish/generate jadwal secara idempotent;
  4. pembentukan atau pengaitan JO;
  5. perubahan progres dari WO aktual.
- Pastikan edit langsung di preventive memiliki validasi dan audit trail.
- Tampilkan indikator forecast versus aktual service berkala untuk KPI planner.

### Komponen utama

- `api/pm.php`
- `api/pm_plans.php`
- `core/PmForecast.php`
- komponen kalender/PM pada dashboard

### Verifikasi

- Jalankan tes yang sudah ada:
  - `tests/client_feedback_pm_forecast.php`;
  - `tests/owner_editable_inputs_*` yang terkait;
  - tes integrasi PM/WO yang relevan.
- Tambahkan pilot test `tests/pm_dt003_pilot.php` menggunakan data QA atau transaksi terisolasi.

### Kriteria selesai

- DT-003 terlihat pada kalender sesuai data yang disetujui.
- Long standby menggeser forecast secara dapat dijelaskan dan dapat diaudit.
- Generator tidak membuat jadwal ganda saat dijalankan ulang.
- JO/WO yang terbentuk memiliki sumber PM yang jelas.

---

## B4 — WO Multi-Mekanik, SPB, dan Logistik End-to-End

### Sasaran

Membuktikan alur yang sudah dikembangkan benar-benar digunakan dari WO sampai pemenuhan part.

### Pekerjaan

- Uji pembuatan WO dengan lebih dari satu mekanik dan pastikan seluruh mekanik tampil pada detail, cetak, progres, dan histori.
- Uji update progres WO oleh mekanik yang berwenang.
- Pastikan request part dari WO menghasilkan atau terhubung ke SPB yang benar.
- Cocokkan item SPB dengan master part dan SKU hasil B1.
- Uji transisi status WO berdasarkan status permintaan dan pemenuhan part.
- Pastikan reject SPB tidak membuat dokumen ganda:
  - revisi mempertahankan nomor/relasi induk;
  - histori status tersimpan;
  - print hanya menggunakan versi aktif/terakhir yang sah.
- Validasi approval yang dapat langsung dicetak setelah status memenuhi syarat.

### Verifikasi

- Gunakan tes yang sudah ada:
  - `tests/work_order_ticket_fields.php`;
  - `tests/wo_creation_parts_integration.php`;
  - `tests/procurement_wo_integration_flow_test.php`;
  - `tests/work_order_spb_autotransition_integration.php`;
  - `tests/client_feedback_daily_recap_and_spb_print.php`;
  - `tests/client_feedback_unit_and_mechanic_status.php`.
- Lakukan satu pilot operasional dengan identitas transaksi yang dicatat untuk bukti UAT.

### Kriteria selesai

- Minimal satu WO valid memiliki dua atau lebih mekanik.
- Minimal satu WO valid menelusur sampai SPB, SKU, pemenuhan logistik, dan status akhir.
- Reject/revisi tidak menghasilkan double data.
- Dokumen cetak mencerminkan versi dan status yang benar.

---

## B5 — Ekspor, Dashboard Jobdesc, Asal Data, dan Cancel/Void

### Sasaran

Menutup kebutuhan lintas menu yang belum konsisten: ekspor, monitoring berdasarkan jobdesc, provenance data, dan pembatalan salah input.

### B5.1 Standardisasi ekspor

Endpoint ekspor saat ini baru terbukti mencakup `work-orders`, `pm-forecast`, `unfulfilled-parts`, `costs`, dan `asset-valuation`. Buat inventaris seluruh menu operasional dan tambahkan dataset yang belum tersedia.

Standar ekspor:

- format CSV untuk tabel operasional; XLSX hanya ketika format multi-sheet/format bisnis membutuhkannya;
- filter ekspor sama dengan filter tampilan;
- nama file, periode, timestamp, dan user pembuat tercatat;
- kolom sensitif mengikuti RBAC;
- perlindungan formula injection pada CSV;
- control total untuk jumlah baris dan nilai numerik;
- ekspor biaya diarahkan ke layanan ekspor standar, bukan implementasi paralel yang berbeda.

Matriks minimal yang diperiksa:

- Dashboard/KPI;
- Monitoring;
- Master Asset;
- Inspection/P2H;
- Work Order;
- Preventive Maintenance;
- Condition Monitoring;
- Logistics/SPB/part request;
- Fuel;
- Productivity;
- Cost dan Asset Valuation;
- People & KPI;
- HSE/Reports;
- Approval dan Archive, bila berbentuk dataset.

### B5.2 Monitoring berdasarkan jobdesc

- Definisikan kartu KPI per role bersama owner proses.
- Prioritas planner:
  - rencana service;
  - aktual service;
  - ketercapaian service berkala;
  - overdue;
  - perubahan forecast;
  - WO/part yang menghambat jadwal.
- Pertahankan penghapusan identitas personal/pendidikan yang sudah diminta dari panel People & KPI.
- Setiap kartu harus dapat ditelusuri ke daftar transaksi pembentuknya.

### B5.3 Asal data dan alur penyajian

- Tambahkan metadata yang konsisten pada tabel/laporan:
  - `Sumber Data`;
  - `Dokumen/Modul Asal`;
  - `Nomor Referensi`;
  - `Terakhir Diperbarui`;
  - `Disajikan Sebagai`.
- Gunakan relasi nyata ke WO, PM, SPB, absensi, atau impor; jangan mengisi label statis tanpa referensi data.

### B5.4 Cancel/void

- Buat matriks entity yang boleh dibatalkan dan entity yang harus menggunakan revisi/reject.
- Cancel hanya untuk salah input dan tidak menghapus fisik data.
- Wajib alasan, user, waktu, nilai/status sebelumnya, serta pembalikan efek turunan bila ada.
- Transaksi yang sudah menimbulkan pemakaian stok, posting biaya, atau dokumen final harus memakai void/reversal dengan aturan lebih ketat.
- Uji bahwa cancel tidak memerlukan approval atasan hanya pada tahap yang memang disepakati bisnis.

### Kriteria selesai

- Seluruh menu operasional yang memiliki tabel/laporan mempunyai aksi ekspor atau alasan terdokumentasi mengapa tidak relevan.
- Pengguna melihat KPI sesuai jobdesc dan dapat drill-down ke sumber.
- Provenance terlihat pada layar dan ikut dalam ekspor.
- Tidak ada hard delete dari aksi cancel dan semua pembatalan dapat diaudit.

---

## B6 — Laporan Otomatis Dump Truck dalam XLSX

### Sasaran

Menghasilkan file otomatis dari data WO dengan format final yang sama dengan template bisnis “Update Dumtruck 30.10.2026”.

### Prasyarat keputusan

- Widya mengonfirmasi template final, nama sheet, header, urutan kolom, penggabungan sel, rumus, format tanggal, dan aturan status.
- Ditentukan apakah file membutuhkan XLSX native atau cukup CSV. Untuk format bisnis multi-sheet/berformat, gunakan XLSX native.
- Repository saat ini belum menunjukkan dependensi PhpSpreadsheet/SheetJS yang dapat langsung dipakai; pemilihan library harus dilakukan pada awal batch dan dikunci melalui dependency manifest.

### Pekerjaan

- Buat mapping terdokumentasi dari setiap kolom template ke field WO/asset/mekanik/part/status.
- Buat layanan khusus, misalnya `core/DumpTruckExportService.php`, yang memakai query dan aturan bisnis yang sama dengan layar.
- Tambahkan filter periode, unit, status, dan lokasi bila tersedia pada template.
- Sertakan control sheet atau metadata: waktu ekspor, filter, jumlah WO, dan sumber data.
- Tangani nilai kosong dan transaksi revisi/cancel secara eksplisit.
- Bandingkan hasil dengan sampel manual yang telah disetujui.

### Verifikasi

- Gunakan `tests/dumptruck_update_20261109_integration.php` dan `tests/productivity_integration.php` sebagai fondasi.
- Tambahkan golden-file test untuk struktur workbook dan control total, tanpa membandingkan metadata file yang berubah-ubah.

### Kriteria selesai

- Struktur workbook disetujui Widya.
- Jumlah baris, unit, jam, progres, dan status sama dengan WO sumber untuk periode uji.
- Ekspor ulang dengan filter sama memberikan isi bisnis yang sama.

---

## B7 — Impor Ledger Biaya dan Dashboard Keuangan Dinamis

### Sasaran

Menggantikan data biaya yang masih sangat terbatas dengan ledger terkontrol dari `raw-material/BIAYA/Equipment - Expenses & Report.xlsx`.

### Control total sumber

| Sumber/Sheet | Jumlah baris target | Total nilai target |
|---|---:|---:|
| Cashout | 28.320 | Rp20.757.421.479 |

### Pekerjaan

- Buat importer staging, bukan insert langsung ke ledger produksi.
- Catat checksum workbook, sheet, baris sumber, dan natural key transaksi.
- Buat mapping account/kategori/unit/vendor/tanggal/nilai serta exception untuk data tidak valid.
- Terapkan validasi:
  - tanggal dan periode;
  - nilai debit/kredit atau cashout;
  - unit/asset;
  - duplikasi;
  - nilai negatif/zero sesuai aturan bisnis.
- Rekonsiliasi jumlah baris dan total nominal per bulan, unit, dan kategori.
- Publish dari staging ke ledger hanya setelah sign-off control total.
- Ubah seluruh panel biaya/valuasi menjadi query dinamis dari database.
- Pastikan nilai valuasi aset hanya terlihat oleh admin seperti keputusan notulensi.
- Terapkan RBAC yang sama pada layar, API, ekspor, dan print.

### Verifikasi

- Jalankan tes biaya, asset valuation, RBAC, dan export yang sudah tersedia.
- Tambahkan tes importer:
  - checksum/idempotensi;
  - duplikasi natural key;
  - control total bulanan;
  - rollback publish;
  - pembatasan admin.

### Kriteria selesai

- 28.320 baris sumber dapat dijelaskan sebagai published + exception tanpa selisih tersembunyi.
- Total sumber Rp20.757.421.479 sama dengan published + exception bernilai yang terdokumentasi.
- Impor ulang file sama tidak menggandakan ledger.
- Semua kartu biaya dan valuasi memakai data database, bukan angka statis.

---

## B8 — UAT, SOP, Video, dan Release Gate Akhir

### Sasaran

Memastikan fitur bukan hanya tersedia secara teknis, tetapi dipahami dan digunakan oleh pengguna operasional.

### Skenario UAT per peran

| Peran | Skenario minimum |
|---|---|
| Planner | Pantau KPI, edit forecast long standby, generate PM, hubungkan JO/WO, ekspor laporan. |
| Mekanik | Lihat penugasan, update progres WO, terlibat dalam WO multi-mekanik. |
| Logistik | Terima request part, cocokkan SKU, proses/revisi SPB, penuhi permintaan WO. |
| Admin People & KPI | Upload absensi/lembur, cek exception, lihat agregasi. |
| Admin Keuangan | Import/reconcile ledger, lihat biaya/valuasi, ekspor laporan. |
| Atasan/Approver | Review dokumen, reject/revisi tanpa duplikasi, print versi sah. |

### Pekerjaan

- Jalankan full regression test dan smoke test browser.
- Uji tampilan desktop dan mobile untuk grid yang padat.
- Uji seluruh role termasuk akses langsung ke API, bukan hanya penyembunyian menu.
- Siapkan SOP singkat per alur dan video untuk:
  - absensi/lembur;
  - PM forecast dan long standby;
  - WO multi-mekanik;
  - SPB/logistik;
  - ekspor;
  - cancel/void;
  - impor dan rekonsiliasi biaya.
- Catat sign-off, defect, owner perbaikan, dan hasil retest.
- Setelah seluruh gate lulus, jalankan sinkronisasi Laragon final dan simpan bukti versi commit, schema, serta control total.

### Kriteria selesai

- Tidak ada defect severity kritis/tinggi yang masih terbuka.
- Seluruh skenario minimum memiliki bukti lulus dan nama pemberi sign-off.
- SOP/video dapat diakses pengguna.
- Backup, versi kode, versi migrasi, dan hasil rekonsiliasi rilis tercatat.

---

## 5. Matriks Penelusuran Item Notulensi ke Batch

| Item notulensi/asesmen | Batch penyelesaian |
|---|---|
| Upload absensi dan lembur mekanik | B0, B1, B2 |
| Genuine/non-genuine, filter, SKU, dan liter | B1 |
| Nama unit dan nomor lambung | B1 |
| Grid/upload harus lengkap | B2 |
| DT-003 dan kalender eksekusi | B3 |
| Long standby menggeser forecast | B3 |
| Edit preventive, otomasi jadwal, JO | B3 |
| WO dapat memiliki lebih dari satu mekanik | B4 |
| Request part terhubung logistik/SPB | B4 |
| Reject/revisi SPB tidak membuat data ganda | B4, B5 |
| Approval dapat langsung print | B4 |
| Ekspor di setiap menu | B5 |
| Monitoring sesuai jobdesc | B5 |
| Asal data dan alur penyajian | B5 |
| Cancel data tanpa approval atasan pada tahap yang disepakati | B5 |
| Laporan otomatis Dump Truck dari WO | B6 |
| Ledger biaya dan panel keuangan dinamis | B7 |
| Valuasi aset hanya admin | B7 |
| Pengguna mengikuti alur web/SOP | B8 |

---

## 6. Definition of Done Umum

Sebuah item hanya boleh dinyatakan selesai apabila seluruh syarat berikut terpenuhi:

- Kode dan migrasi sudah berada di repository serta tersinkron ke Laragon.
- Tes otomatis terkait lulus.
- Rekonsiliasi data tidak memiliki selisih yang tidak dijelaskan.
- RBAC diuji pada UI dan API.
- Audit trail tersedia untuk perubahan sensitif.
- UAT browser dilakukan dengan role yang tepat.
- Dokumentasi penggunaan diperbarui.
- Tidak ada data uji yang tertinggal pada data operasional.
- Bukti hasil, control total, dan keputusan bisnis disimpan di `material/`.

---

## 7. Keputusan yang Dibutuhkan dari Pemilik Proses

Keputusan berikut tidak menghentikan B0–B2, tetapi harus tersedia sebelum batch terkait ditutup:

1. **Widya:** template final laporan “Update Dumtruck 30.10.2026” dan aturan setiap kolom.
2. **Samsul/Planner:** data final DT-003, interval 1.500–1.800 km, odometer, rata-rata KM, serta kebijakan long standby.
3. **Dany Agung/Logistik:** aturan final reject versus revisi SPB dan versi yang boleh dicetak.
4. **Admin Gudang:** otoritas mapping SKU ambigu, genuine/non-genuine, dan faktor konversi kemasan cair.
5. **Admin Keuangan:** mapping ledger, natural key transaksi, perlakuan duplikasi, dan control total resmi.
6. **Owner aplikasi:** daftar entity yang boleh cancel langsung dan entity yang wajib void/reversal.

---

## 8. Urutan Eksekusi yang Direkomendasikan

1. Kerjakan B0 sampai runner migrasi dan backup/restore lulus.
2. Jalankan B1 dan B2 dalam release yang sama, tetapi dengan migrasi per domain yang dapat dihentikan terpisah.
3. Jalankan B3, B4, dan B5 setelah data dasar stabil; ketiganya dapat dikembangkan paralel oleh area berbeda, tetapi UAT memakai baseline yang sama.
4. Mulai pemetaan B6 sejak template diterima, lalu finalkan setelah alur WO/SPB stabil.
5. Jalankan B7 sebagai release keuangan terpisah karena volume, sensitivitas, dan kebutuhan rollback lebih tinggi.
6. Tutup dengan B8 dan sinkronisasi Laragon final.

Rencana ini sengaja menempatkan kontrol migrasi dan rekonsiliasi di depan pengembangan fitur. Dengan demikian, status “fitur sudah ada” dapat dinaikkan menjadi “fitur sudah terbukti pada data operasional” tanpa mengorbankan keselamatan database.
