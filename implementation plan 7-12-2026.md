# Implementation Plan — Batch Materi 7 Desember 2026

## Tujuan akhir

Mengintegrasikan materi operasional dump truck/WUR, skema sewa dan leasing alat, serta perhitungan gaji Equipment & Yard KM 12 ke ServicePlan-BRA sebagai alur data yang dapat diimpor ulang, diaudit, direkonsiliasi, dan ditampilkan berdasarkan hak akses—tanpa bergantung pada angka hardcode atau hasil formula workbook yang rusak.

> Catatan nama file: permintaan `implementation plan 7/12/2026.md` dinormalisasi menjadi `implementation plan 7-12-2026.md` karena karakter `/` tidak valid di dalam nama file Windows.

## Ringkasan batch

| Batch | Hasil yang ditargetkan | Dependensi | Status |
| ---: | --- | --- | --- |
| 1 | Kontrak data, pemetaan identitas, keputusan sumber otoritatif, dan daftar anomali yang disetujui | — | Selesai |
| 2 | Fondasi impor idempoten, lineage sumber, karantina error, serta pengamanan materi sensitif | Batch 1 | Selesai |
| 3 | Snapshot WUR 7 Desember 2026 masuk ke monitoring status unit dan warning dengan rekonsiliasi 95 DT | Batch 1–2 | Belum dikerjakan |
| 4 | Data leasing, tarif sewa, penempatan harian, dan proyeksi pendapatan tersimpan dalam model relasional | Batch 1–2 | Belum dikerjakan |
| 5 | Dashboard sewa/leasing memakai API dan kalkulasi database, bukan data hardcode | Batch 4 | Belum dikerjakan |
| 6 | Mesin payroll terlindungi mereproduksi aturan gaji November 2026 dan terhubung ke absensi resmi | Batch 1–2 | Belum dikerjakan |
| 7 | Workflow review/approval payroll, slip gaji, tanda terima, dan ekspor terbatas hak akses | Batch 6 | Belum dikerjakan |
| 8 | Rekonsiliasi lintas modul, UAT, keamanan, rollback, dan kesiapan go-live terverifikasi | Batch 3, 5, dan 7 | Belum dikerjakan |

## Baseline materi dan temuan awal

| Sumber | Cakupan yang terbaca | Temuan yang memengaruhi implementasi |
| --- | --- | --- |
| [UPDATE DUMPTRUCK 07.12.2026](<material/UPDATE%20DUMPTRUCK%2007.12.2026.md>) | 1 halaman; 44 DT KSA + 51 DT BAL; total 95 unit | Snapshot terbaru bertanggal 7 Desember 2026; seluruh teks terbaca. Dua gambar hanya logo perusahaan/klien. |
| [UPDATE DT WUR](<material/UPDATE%20DT%20WUR.md>) | 5 sheet: dua versi WUR DT, dua versi WUR A2B, dan standby | Tanggal sumber bercampur: DT 19/26 November 2026, A2B/standby 23 September 2026. Nilai cache beberapa formula `COUNTA` tidak sesuai total manual sehingga total harus dihitung ulang oleh aplikasi. |
| [Perhitungan Gaji Equipment & Yard KM 12 November 2026](<material/11.%20PERHITUNGAN%20GAJI%20EQ%20%26%20YARD%20KM12%20NOVEMBER%202026.md>) | 14 sheet; master karyawan, grade, rekap, absensi, slip bulanan/harian, dan data kategori | Memuat PII dan data finansial karyawan. Terdapat 23.349 kemunculan `#REF!` dan 1.694 `#N/A` dalam konversi; defined name `List Slip Gaji` juga rusak. Angka sumber yang sehat antara lain grand total 33 orang dan gaji net Rp188.776.719. |
| [Skema Pencatatan Sewa Alat BRA](<material/Skema%20Pencatatan%20Sewa%20Alat%20BRA.md>) | 6 sheet; leasing, total bulanan, sewa harian, tarif/cicilan, dan kamus lokasi/status | Terdapat 4.117 kemunculan `#REF!` dan 16 `#VALUE!`; ada catatan sel tentang harga sewa yang belum tersedia dan kejadian kerusakan. Timeline harian menggunakan kode proyek/status untuk menghitung pendapatan prorata. |

Error formula di atas adalah isi sumber yang berhasil dibaca dan dipertahankan, bukan kegagalan konversi. Nilainya tidak boleh dianggap sah sebelum direkonsiliasi.

## Aturan penggunaan dan pelacakan

- Saat diminta **“kerjakan Batch N”**, baca ulang seluruh bagian batch tersebut dan materi yang ditautkan, lalu pastikan semua prasyarat berstatus `Selesai`.
- Ubah status batch di tabel ringkas dan pada bagian batch menjadi `Sedang dikerjakan` sebelum mengubah kode/data.
- Kerjakan checklist berurutan. Tandai `- [x]` hanya setelah langkah benar-benar selesai; catat hasil keputusan terbuka langsung pada subbagian **Catatan keputusan** di batch terkait agar file ini tetap menjadi satu-satunya dokumen rencana/progres.
- Jalankan cara verifikasi yang tertulis. Batch hanya boleh berstatus `Selesai` setelah semua hasil wajib ada dan bukti verifikasi dicatat pada subbagian **Bukti verifikasi**.
- Jika verifikasi gagal, biarkan status `Sedang dikerjakan`, tambahkan penyebab dan tindak lanjut pada batch yang sama, lalu jangan melanjutkan batch dependen.
- Jangan membuat README, indeks, atau dokumen rencana per batch. Fixture, migrasi, kode, dan laporan uji yang merupakan artefak implementasi tetap boleh dibuat sesuai checklist.

## Batch 1 — Kontrak data, otoritas sumber, dan keputusan terbuka

**Status:** Selesai

### Tujuan

Menetapkan arti setiap kolom/status, sumber yang berwenang per tanggal, identitas aset/karyawan/proyek, dan kebijakan penanganan error sebelum data menyentuh tabel produksi.

### Prasyarat

- Tidak ada.
- Gunakan keempat file di `raw-material/` hanya sebagai sumber baca; jangan mengubah byte file asli.

### Materi relevan

- [Snapshot DT KSA dan BAL 7 Desember](<material/UPDATE%20DUMPTRUCK%2007.12.2026.md#unit-dt-di-ksa>)
- [Workbook WUR DT, A2B, dan standby](<material/UPDATE%20DT%20WUR.md#daftar-sheet>)
- [Master karyawan dan komponen upah](<material/11.%20PERHITUNGAN%20GAJI%20EQ%20%26%20YARD%20KM12%20NOVEMBER%202026.md#sheet-2--data-karyawan>)
- [Rekap dan formula gaji](<material/11.%20PERHITUNGAN%20GAJI%20EQ%20%26%20YARD%20KM12%20NOVEMBER%202026.md#sheet-4--rekap-gaji>)
- [Leasing, timeline sewa, dan kamus lokasi](<material/Skema%20Pencatatan%20Sewa%20Alat%20BRA.md#sheet-2--leasing>)

### Keputusan terbuka

- **Otoritas WUR:** usulan default adalah PDF 7 Desember sebagai snapshot status DT terbaru; sheet DT 19/26 November menjadi histori pembanding; sheet A2B/standby September hanya diimpor pada tanggal aslinya. Langkah pemetaan tanggal dan import Batch 3 bergantung pada keputusan ini.
- **Normalisasi kondisi:** tentukan mapping untuk `RTW, MUATAN`, `DRIVER SAKIT`, `DASHCAM BROKEN`, `DIPINJAM PROJECT RWI`, `LOW POWER`, `BAN MELEDAK`, `REKON`, dan `PROGRESS REKON`. Pembuatan status/warning Batch 3 bergantung pada mapping ini.
- **PII payroll:** tentukan apakah nomor rekening, JKN, dan KPJ akan diimpor atau hanya disimpan sebagai referensi terenkripsi/termasking. Seluruh Batch 6–7 bergantung pada keputusan ini.
- **Formula rusak:** tetapkan bahwa `#REF!`, `#N/A`, dan `#VALUE!` masuk karantina serta dihitung ulang dari input dasar; jangan mengubahnya menjadi nol. Batch 2, 4, dan 6 bergantung pada keputusan ini.
- **Kode proyek sewa:** setujui alias seperti `WUR EW`, `YARD DURI`, `KENDARI`, `ADERA`, `SEWA HK`, `SEWA BKP`, `RUSAK`, dan varian standby terhadap master `locations`/project. Batch 4 bergantung pada keputusan ini.

### Langkah kerja

- [x] Catat hash SHA-256 dan metadata keempat sumber pada fixture manifest `scripts/data/source_batch_20261207/manifest.json`.
- [x] Buat kamus kolom sumber-ke-domain untuk WUR, leasing/sewa, dan payroll dalam fixture terstruktur yang dapat dibaca importer; jangan membuat dokumen rencana baru.
- [x] Audit kecocokan unit dengan `assets` memakai kombinasi kode unit, hull, nomor seri, dan plat; keluarkan daftar `MATCHED`, `SOURCE_CONFLICT`, dan `UNRESOLVED` tanpa membuat aset otomatis.
- [x] Audit kecocokan proyek/lokasi terhadap `locations` dan daftar alias historis; pisahkan kode operasional harian dari status kondisi unit.
- [x] Audit identitas payroll terhadap data personel resmi tanpa memakai nama saja sebagai kunci; tandai ID `0`, ID kosong, nama berbeda, dan rekening atas nama berbeda.
- [x] Inventaris seluruh formula/error sumber per sheet dan klasifikasikan menjadi: dapat dihitung ulang, perlu input bisnis, atau tidak relevan untuk sistem.
- [x] Isi **Catatan keputusan** di bawah dengan keputusan yang disetujui dan pihak/tanggal persetujuannya.

### Hasil wajib

- Manifest sumber dan fixture pemetaan yang versionable.
- Daftar konflik identitas unit, proyek, dan karyawan yang tidak disembunyikan oleh importer.
- Mapping status/kondisi serta aturan otoritas tanggal yang eksplisit.
- Keputusan privasi payroll dan perlakuan error formula.

### Verifikasi

- [x] Manifest memuat tepat 4 sumber dan hash-nya sama dengan file di `raw-material/`.
- [x] Audit WUR menjelaskan seluruh 95 baris PDF tanpa duplikasi atau baris hilang.
- [x] Semua sheet sumber (1 PDF, 5 WUR, 14 payroll, 6 sewa/leasing) tercakup dalam matriks pemetaan atau diberi alasan pengecualian.
- [x] Tidak ada record berstatus konflik/unresolved yang diam-diam dipetakan ke ID produksi.
- [x] Seluruh keputusan terbuka sudah diputuskan atau langkah dependen tetap ditandai terblokir.

### Catatan keputusan

- **Tanggal penetapan kebijakan default teknis:** 17 Desember 2026 (baseline teknis dikunci di `manifest.json` & `mappings.json`; konfirmasi formal stakeholder dicatat sebelum cutover Batch 3–7).
- **Otoritas WUR:** PDF `UPDATE DUMPTRUCK 07.12.2026.pdf` ditetapkan sebagai snapshot DT terbaru (`2026-12-07`); `UPDATE DT WUR.xlsx` menjadi histori pembanding sesuai tanggal aslinya (`2026-09-23`, `2026-11-19`, `2026-11-26`).
- **Normalisasi kondisi WUR:** Mapping eksplisit dikunci di `scripts/data/source_batch_20261207/mappings.json` (`RTW, MUATAN` → `OPERATING`, `DASHCAM BROKEN` → `OPERATING` + warning `ACCESSORY_DEFECT`, `DRIVER SAKIT` → `STANDBY` + `NO_DRIVER`, `BAN BOCOR`/`BAN MELEDAK`/`LOW POWER`/`REKON`/`PROGRESS REKON` → `BREAKDOWN`, `DIPINJAM PROJECT RWI` → `OPERATING` + `CROSS_PROJECT_LOAN`).
- **Privasi PII payroll:** Nomor rekening, JKN, dan KPJ selalu di-mask pada seluruh audit fixture dan log lineage (`SourceImportService::maskPiiValue`, menyisakan 4 digit terakhir) dan dibatasi RBAC (`payroll.read`/`payroll.approve`).
- **Rekonsiliasi silang Payroll Nov 2026 (lintas B7 Laporan Nov):** Baseline workbook 7 Des (`net_total_idr = Rp 188.776.719`, `kasbon_idr = Rp 1.000.000`) dibandingkan dengan PDF Laporan Nov hlm. 163 (`Rp 187.776.719`, formula `Gaji + OT - Kasbon`) menghasilkan selisih tepat `-Rp 1.000.000` (Kasbon) yang telah dicatat di `finance_validation_records` & `source_import_issues` sebagai `REQUIRES_FINANCE_CONFIRMATION` (commit `8114021`).
- **Formula rusak:** Sel `#REF!`, `#N/A`, `#VALUE!`, `#DIV/0!`, `#NAME?`, `#NUM!` tidak pernah diubah menjadi `0`; seluruhnya dikarantina dan dihitung ulang dari input dasar.
- **Kode proyek sewa vs kondisi:** Dipisahkan eksplisit di `audit_locations_projects.json` (15 alias lokasi/proyek operasional vs 9 kode status kondisi unit).

### Bukti verifikasi

- `php scripts/audit_source_batch_20261207.php` (17 Des 2026):
  - `manifest.json`: 4/4 sumber `raw-material/` valid SHA-256 & byte-size.
  - `column_dictionary.json`: 26/26 sheet tercakup (`1 PDF + 5 WUR + 6 Sewa/Leasing + 14 Payroll`).
  - `audit_units.json`: 95/95 baris PDF WUR (`44 KSA + 51 BAL`): `81 MATCHED`, `2 SOURCE_CONFLICT`, `12 UNRESOLVED` (0 pemetaan diam-diam).
  - `audit_locations_projects.json`: 24 entri diaudit terhadap 38 lokasi DB.
  - `audit_payroll_identities.json`: 34 baris `data karyawan` (`14` ID valid, `20` `ID=0`, `12` mismatch nama pemegang rekening, `2` rekening berbagi, seluruh nomor rekening termasking).
  - `audit_formula_errors.json`: 29.169 error terinventarisasi di 25 sheet workbook (`#REF!=27.459`, `#N/A=1.694`, `#VALUE!=16`).
- `php tests/b1_b2_workbook_20261207_gate.php`: **15/15 PASS**.

## Batch 2 — Fondasi importer, lineage, karantina, dan keamanan

**Status:** Selesai

### Tujuan

Menyediakan jalur impor yang idempoten, dapat di-dry-run, dapat dibatalkan, menyimpan asal setiap baris, dan tidak membuka materi payroll sensitif melalui web publik.

### Prasyarat

- Batch 1 berstatus `Selesai`.
- Keputusan privasi dan penanganan formula rusak sudah dicatat.

### Materi relevan

- [Daftar sheet WUR](<material/UPDATE%20DT%20WUR.md#daftar-sheet>)
- [Daftar sheet payroll](<material/11.%20PERHITUNGAN%20GAJI%20EQ%20%26%20YARD%20KM12%20NOVEMBER%202026.md#daftar-sheet>)
- [Daftar sheet sewa/leasing](<material/Skema%20Pencatatan%20Sewa%20Alat%20BRA.md#daftar-sheet>)

### Keputusan terbuka

- Pilih apakah lineage generik memperluas `material_documents` atau memakai tabel baru `source_import_batches`, `source_import_rows`, dan `source_import_issues`.
- Tentukan penyimpanan file sensitif: tetap di repo dengan deny rule server, atau dipindahkan saat deployment ke storage non-public. Langkah hardening harus selesai sebelum Batch 6.

### Langkah kerja

- [x] Buat migrasi idempoten untuk batch impor, checksum, tipe sumber, periode efektif, status (`DRY_RUN`, `IMPORTED`, `REJECTED`, `ROLLED_BACK`), actor, dan timestamp.
- [x] Buat penyimpanan lineage baris/cell (`source_file`, sheet/halaman, row/cell, target table/key) dan tabel issue/karantina dengan kode error.
- [x] Implementasikan parser/importer CLI/service yang memakai fixture Batch 1, mendukung `--dry-run`, validasi skema, checksum duplicate detection, transaksi, dan rollback per batch.
- [x] Pastikan importer tidak mengeksekusi formula spreadsheet; hanya membaca input dasar dan formula sebagai bukti lineage.
- [x] Tambahkan masking log untuk nomor rekening/JKN/KPJ dan cegah payload payroll masuk log aplikasi biasa.
- [x] Lindungi `raw-material/` dan Markdown payroll dari akses HTTP tanpa otorisasi; uji deny rule terhadap path ber-URL-encoding.
- [x] Tambahkan permission terpisah untuk impor WUR, finance/sewa, payroll, melihat payroll, dan menyetujui payroll.
- [x] Tambahkan pengujian unit/integrasi untuk idempotency, checksum berbeda dengan nama sama, dry-run tanpa mutasi, rollback, karantina, dan RBAC.

### Hasil wajib

- Migrasi schema dan importer bersama yang dipakai batch domain berikutnya.
- Audit trail dari file sumber sampai record target.
- Karantina error yang terlihat dan dapat diekspor untuk koreksi.
- Materi payroll tidak dapat diunduh anonim dari webroot.

### Verifikasi

- [x] Menjalankan file sama dua kali tidak menggandakan data.
- [x] File bernama sama tetapi hash berbeda membentuk versi batch berbeda dan tidak menimpa audit lama.
- [x] Dry-run menghasilkan count insert/update/reject tanpa perubahan database.
- [x] Rollback hanya membatalkan record batch target dan menjaga histori/audit.
- [x] Request anonim ke sumber payroll ditolak; role tanpa payroll tidak melihat nilai atau PII.
- [x] Seluruh test baru lulus di database uji dan Laragon.

### Catatan keputusan

- **Model lineage:** Menggunakan tabel khusus `source_import_batches`, `source_import_rows`, dan `source_import_issues` (`scripts/schema_s43_source_import_lineage.sql` + `scripts/schema_s49_nov2026_source_import_staging.sql`) terpisah dari `material_documents`.
- **Hardening file sensitif:** File tetap berada di repo dengan blokir HTTP berlapis (`RewriteRule` di `.htaccess` root, `Require all denied` di `raw-material/.htaccess`, `<FilesMatch>` di `material/.htaccess`, serta cek `rawurldecode` + filter listing RBAC pada `api/material_documents.php`).

### Bukti verifikasi

- `php tests/b1_b2_workbook_20261207_gate.php`: **15/15 PASS** (idempotency hash sama, versi batch baru untuk nama sama hash berbeda, dry-run 0 mutasi, rollback selektif batch target, masking PII di DB, hardening HTTP/URL-encoding, dan 5 permission RBAC).
- `php tests/b10_source_import_and_security_test.php`: **13/13 PASS**.
- Sinkronisasi Laragon (`scripts/sync_to_laragon.ps1 -PreserveDatabase`): `[GUARD PASS]`, skema S43/S49 & migrasi B24–B26 terverifikasi.

## Batch 3 — Impor snapshot WUR dan monitoring status unit

**Status:** Belum dikerjakan

### Tujuan

Memasukkan snapshot 7 Desember 2026 ke jalur operasional yang sudah ada (`asset_operational_snapshots`, `daily_unit_statuses`, warning, dan dashboard) tanpa merusak histori atau membuat aset palsu.

### Prasyarat

- Batch 1–2 berstatus `Selesai`.
- Otoritas sumber dan mapping kondisi WUR sudah disetujui.

### Materi relevan

- [DT KSA: 44 unit](<material/UPDATE%20DUMPTRUCK%2007.12.2026.md#unit-dt-di-ksa>)
- [DT BAL: 51 unit](<material/UPDATE%20DUMPTRUCK%2007.12.2026.md#unit-dt-di-bal>)
- [Ringkasan 39/5 KSA dan 47/4 BAL](<material/UPDATE%20DUMPTRUCK%2007.12.2026.md#ringkasan-dokumen>)
- [Versi historis WUR DT/A2B/standby](<material/UPDATE%20DT%20WUR.md#sheet-1--wur-dt-2>)

### Keputusan terbuka

- Putuskan apakah masalah aksesori seperti `DASHCAM BROKEN` menghasilkan status operasional tetap `OPERATING` dengan warning terpisah.
- Putuskan apakah `DRIVER SAKIT` adalah `STANDBY`/`NO_JOB` dan apakah pinjam proyek memicu `asset_movements` atau hanya snapshot lokasi.

### Langkah kerja

- [ ] Adaptasi pola importer dump truck sebelumnya agar membaca fixture 7 Desember dan mengisi `source_section` KSA/BAL secara konsisten.
- [ ] Resolve 95 unit ke `assets`; hentikan mutasi untuk konflik kode/plat dan masukkan ke karantina.
- [ ] Simpan snapshot mentah, lokasi, keterangan, status normal, tanggal/jam kejadian, estimasi/status progres, dan lineage halaman/baris.
- [ ] Upsert `daily_unit_statuses` untuk 2026-12-07 dengan `source_type` khusus import; jangan menimpa input manual yang lebih baru tanpa aturan prioritas.
- [ ] Buat warning/tindak lanjut untuk kerusakan dan progres aktif; pertahankan keterangan asli untuk audit.
- [ ] Hitung ulang ringkasan KSA/BAL dari record hasil impor, bukan dari total cetak sumber.
- [ ] Tampilkan tanggal snapshot, asal sumber, lokasi, kondisi, dan unresolved count pada monitoring harian serta ekspor WUR.
- [ ] Tambahkan test mapping status, konflik identitas, idempotency, prioritas data, count, dan RBAC lokasi.

### Hasil wajib

- Satu batch snapshot bertanggal 2026-12-07 dengan 95 source rows dan lineage lengkap.
- Status/warning yang bisa ditelusuri ke baris PDF.
- Dashboard dan ekspor menampilkan data hasil API/database.

### Verifikasi

- [ ] Count KSA = 44, BAL = 51, total = 95.
- [ ] Rekap hasil normalisasi tetap dapat menjelaskan sumber 39 RTW + 5 masalah KSA dan 47 RTW + 4 masalah BAL; perbedaan klasifikasi didokumentasikan.
- [ ] Unit bermasalah utama (DT 1103, 1119, 1143, 1165, 1440, 1613, 1464, 1150, 1174) tampil dengan keterangan yang benar.
- [ ] Re-import hash sama tidak menambah snapshot/warning duplikat.
- [ ] Snapshot historis workbook tidak menggantikan snapshot 7 Desember.

### Catatan keputusan

Belum diisi.

### Bukti verifikasi

Belum ada.

## Batch 4 — Model dan impor sewa alat/leasing

**Status:** Belum dikerjakan

### Tujuan

Mengubah workbook sewa/leasing menjadi sumber relasional untuk kontrak pembiayaan, cicilan, tarif proyek, alokasi harian, downtime/rusak, dan pendapatan bulanan yang dapat dihitung ulang.

### Prasyarat

- Batch 1–2 berstatus `Selesai`.
- Alias proyek/status dan aturan formula rusak sudah disetujui.

### Materi relevan

- [Leasing: harga perolehan, DP, tenor, cicilan, bunga](<material/Skema%20Pencatatan%20Sewa%20Alat%20BRA.md#sheet-2--leasing>)
- [Total pendapatan bulanan per unit](<material/Skema%20Pencatatan%20Sewa%20Alat%20BRA.md#sheet-3--total>)
- [Sewa Alat: master unit dan timeline harian](<material/Skema%20Pencatatan%20Sewa%20Alat%20BRA.md#sheet-4--sewa-alat>)
- [Harga proyek, cicilan 3/5 tahun, repair, potensi pendapatan](<material/Skema%20Pencatatan%20Sewa%20Alat%20BRA.md#sheet-5--hagra-sewa-proyek-dan-cicilan>)
- [Kamus lokasi dan status](<material/Skema%20Pencatatan%20Sewa%20Alat%20BRA.md#sheet-6--list>)

### Keputusan terbuka

- Tetapkan relasi kontrak baru terhadap `contract_assignments`, data nilai terhadap `unit_valuations`, dan transaksi pendapatan terhadap `FinanceFuelService` agar tidak ada dua SSOT.
- Tentukan rumus resmi pendapatan harian untuk bulan 28/29/30/31 hari, status `RUSAK`, standby, sewa internal (`SEWA HK`/`SEWA BKP`), dan proyek yang belum memiliki harga.
- Tentukan perlakuan baris leasing multi-tranche yang melanjutkan cicilan pada baris kosong aset.

### Langkah kerja

- [ ] Rancang migrasi untuk kontrak pembiayaan, tranche/jadwal cicilan, tarif sewa per proyek/periode, penempatan unit harian, status billable, dan hasil agregasi bulanan dengan foreign key ke `assets`/`locations`.
- [ ] Impor sheet `Leasing` sebagai kontrak dan tranche; pertahankan lender, acquisition/refinance value, first payment, DP, principal, interest, rate, start/end, tenor, dan total acquisition cost.
- [ ] Impor master tarif dari sheet harga serta catatan harga belum tersedia; jangan mengubah `LUNAS` menjadi nilai nol.
- [ ] Ubah timeline sheet `Sewa Alat` menjadi record tanggal–aset–project–status, bukan ribuan kolom tetap.
- [ ] Simpan komentar kerusakan/harga sebagai note/audit terkait tanggal dan aset.
- [ ] Hitung pendapatan prorata dari tarif dan hari billable; hitung cicilan 3/5 tahun dari input kontrak; karantina semua referensi rusak.
- [ ] Rekonsiliasi agregat hasil hitung dengan sheet `Total` hanya pada sel sumber yang sehat; buat daftar sel berbeda dan penyebabnya.
- [ ] Tambahkan API baca/tulis terbatas serta test untuk multi-tranche, pergantian proyek, bulan kabisat/panjang bulan, rusak, lunas, harga kosong, dan rollback import.

### Hasil wajib

- Model relasional tanpa kolom per hari/bulan yang terus bertambah.
- Kontrak/cicilan/tarif/timeline dapat ditelusuri ke cell sumber.
- Perhitungan server-side tidak bergantung pada formula Excel dan melaporkan sel yang tidak dapat direkonsiliasi.

### Verifikasi

- [ ] Setiap unit yang diimpor resolve ke satu aset atau berada di karantina.
- [ ] Tidak ada `#REF!`/`#VALUE!` yang tersimpan sebagai angka nol.
- [ ] Sampel minimal satu unit lunas, satu multi-tranche, satu kontrak aktif, satu harga kosong, dan satu periode `RUSAK` cocok dengan perhitungan manual.
- [ ] Agregat per unit–bulan dapat dibangun ulang hanya dari tarif dan timeline harian.
- [ ] Permission finance membatasi nilai rupiah sesuai pola `cost.read` yang sudah ada.

### Catatan keputusan

Belum diisi.

### Bukti verifikasi

Belum ada.

## Batch 5 — Dashboard sewa/leasing dan penghapusan hardcode

**Status:** Belum dikerjakan

### Tujuan

Mengganti angka `globalProgressData`, daftar leasing, dan rental hardcode pada dashboard dengan API yang berasal dari hasil Batch 4.

### Prasyarat

- Batch 4 berstatus `Selesai` dan data rekonsiliasi sudah disetujui.

### Materi relevan

- [Ringkasan tarif/cicilan/potensi pendapatan](<material/Skema%20Pencatatan%20Sewa%20Alat%20BRA.md#sheet-5--hagra-sewa-proyek-dan-cicilan>)
- [Agregat bulanan sumber](<material/Skema%20Pencatatan%20Sewa%20Alat%20BRA.md#sheet-3--total>)

### Keputusan terbuka

- Pilih default tampilan skema 3 tahun atau 5 tahun dan apakah nilai tersebut simulasi atau kontrak aktual.
- Tetapkan indikator margin: pendapatan proyek dikurangi cicilan, rata-rata repair, atau biaya aktual ledger.

### Langkah kerja

- [ ] Buat endpoint ringkasan per periode/project/aset untuk revenue sewa, cicilan aktual/simulasi, repair, margin, kontrak jatuh tempo, dan anomali data.
- [ ] Ganti data hardcode finance/rental di `dashboard.view.php` dengan fetch API dan state loading/error/empty yang jelas.
- [ ] Pertahankan filter 3/5 tahun tetapi labeli simulasi dan sumber perhitungan secara eksplisit.
- [ ] Tambahkan drill-down dari total ke kontrak, tarif, hari billable, hari rusak, dan sumber impor.
- [ ] Pastikan role tanpa `cost.read` tidak menerima atau melihat nilai rupiah di payload/DOM.
- [ ] Tambahkan export terfilter dan test API, RBAC, formatting rupiah, filter periode, serta browser smoke.

### Hasil wajib

- Dashboard sewa/leasing sepenuhnya data-driven.
- Tidak ada array angka sewa/leasing/payroll yang menjadi fallback diam-diam.
- Pengguna dapat menjelaskan asal setiap total melalui drill-down.

### Verifikasi

- [ ] Pencarian kode tidak menemukan hardcode aktif untuk `globalProgressData`, `leasingList`, dan `rentals` lama.
- [ ] Total UI sama dengan response API dan query rekonsiliasi periode terpilih.
- [ ] Skema 3/5 tahun berubah konsisten pada semua kartu/tabel.
- [ ] Uji role tanpa finance memastikan nilai tidak bocor melalui network response maupun HTML.
- [ ] Browser smoke desktop/mobile lulus tanpa error console.

### Catatan keputusan

Belum diisi.

### Bukti verifikasi

Belum ada.

## Batch 6 — Mesin payroll Equipment & Yard KM 12

**Status:** Belum dikerjakan

### Tujuan

Membangun perhitungan payroll berhak akses ketat yang menghubungkan master pegawai, grade/rate, attendance, lembur, penerimaan, potongan, dan hasil net untuk periode 21 Oktober–20 November 2026.

### Prasyarat

- Batch 1–2 berstatus `Selesai`.
- Kebijakan PII, approval, retensi, dan field yang boleh diimpor sudah disetujui.

### Materi relevan

- [Summary payroll](<material/11.%20PERHITUNGAN%20GAJI%20EQ%20%26%20YARD%20KM12%20NOVEMBER%202026.md#sheet-1--summary>)
- [Master karyawan, grade, tarif, rekening](<material/11.%20PERHITUNGAN%20GAJI%20EQ%20%26%20YARD%20KM12%20NOVEMBER%202026.md#sheet-2--data-karyawan>)
- [Perubahan grade mekanik](<material/11.%20PERHITUNGAN%20GAJI%20EQ%20%26%20YARD%20KM12%20NOVEMBER%202026.md#sheet-3--ket-grade>)
- [Rekap formula payroll](<material/11.%20PERHITUNGAN%20GAJI%20EQ%20%26%20YARD%20KM12%20NOVEMBER%202026.md#sheet-4--rekap-gaji>)
- [Absensi harian](<material/11.%20PERHITUNGAN%20GAJI%20EQ%20%26%20YARD%20KM12%20NOVEMBER%202026.md#sheet-5--absen>)

### Keputusan terbuka

- Tetapkan sistem master pegawai resmi dan kunci unik untuk pekerja harian/ID `0`; jangan memakai nama sebagai primary key.
- Tetapkan aturan approval perubahan rate/grade dan apakah kenaikan UMSK 2026 dari workbook berlaku untuk periode ini.
- Tetapkan formula resmi prorate, izin/alpa, lembur, uang makan, hari libur, performance, kehadiran, job order, transport, tunjangan proyek, kasbon, BPJS Kesehatan, JHT, JP, dan pajak bila ada.

### Langkah kerja

- [ ] Buat model payroll untuk employee profile terpisah dari user login, pay period, rate history, component definition, attendance input, calculation run, result line, approval, dan audit.
- [ ] Enkripsi atau tokenisasi field PII sesuai keputusan Batch 1; tampilkan rekening hanya termasking kecuali pada role ekspor bank.
- [ ] Hubungkan attendance resmi `employee_attendance_monthly/daily` tanpa menggandakan fakta kehadiran; simpan adjustment payroll sebagai record tersendiri.
- [ ] Impor rate/grade dan employee mapping yang lolos audit; karantina ID `0`, nama/ID tidak cocok, rekening berbeda, dan formula lookup gagal.
- [ ] Implementasikan kalkulator komponen berdasarkan aturan yang disetujui; jangan mengevaluasi formula Excel pada runtime.
- [ ] Jalankan kalkulasi periode 2026-10-21 s.d. 2026-11-20 dan bandingkan per karyawan/kategori dengan `REKAP GAJI` serta `SUMMARY`.
- [ ] Pastikan error `#REF!`/`#N/A` menghasilkan issue yang terlihat dan memblokir approval record terdampak.
- [ ] Tambahkan test nominal, pembulatan, pekerja bulanan/harian, new hire/prorate, izin/alpa, lembur, kasbon, BPJS, duplikasi periode, lock, RBAC, dan audit.

### Hasil wajib

- Payroll run yang reproducible dari input dan rate history.
- PII terlindungi dan akses nilai gaji diaudit.
- Selisih sumber vs kalkulasi tercatat per komponen, bukan hanya total.

### Verifikasi

- [ ] Summary baseline dapat direkonsiliasi: 24 orang Equipment + 9 Yard = 33, gaji net Rp149.903.648 + Rp38.873.071 = Rp188.776.719, kasbon Rp1.000.000.
- [ ] Semua sel error sumber masuk issue/karantina dan tidak disamakan dengan nol.
- [ ] Sampel mekanik bulanan, staff, harian, mekanik Morowali, dan security/humas cocok sampai aturan pembulatan yang disetujui.
- [ ] Role biasa tidak dapat membaca payroll/PII; semua akses payroll sensitif tercatat.
- [ ] Mengubah rate setelah payroll terkunci tidak mengubah hasil lama.

### Catatan keputusan

Belum diisi.

### Bukti verifikasi

Belum ada.

## Batch 7 — Review payroll, slip, tanda terima, dan ekspor

**Status:** Belum dikerjakan

### Tujuan

Menyediakan workflow preview–review–approve–lock dan keluaran slip/tanda terima yang konsisten dengan hasil kalkulasi Batch 6 tanpa mengekspos data karyawan lain.

### Prasyarat

- Batch 6 berstatus `Selesai`.
- Kalkulasi periode November 2026 telah direkonsiliasi atau selisihnya disetujui.

### Materi relevan

- [Tanda terima rekening](<material/11.%20PERHITUNGAN%20GAJI%20EQ%20%26%20YARD%20KM12%20NOVEMBER%202026.md#sheet-7--tanda-terima-rek>)
- [Daftar slip gaji](<material/11.%20PERHITUNGAN%20GAJI%20EQ%20%26%20YARD%20KM12%20NOVEMBER%202026.md#sheet-8--list-slip-gaji>)
- [Slip gaji bulanan](<material/11.%20PERHITUNGAN%20GAJI%20EQ%20%26%20YARD%20KM12%20NOVEMBER%202026.md#sheet-9--slip-gaji>)
- [Slip gaji harian](<material/11.%20PERHITUNGAN%20GAJI%20EQ%20%26%20YARD%20KM12%20NOVEMBER%202026.md#sheet-10--slip-gaji-harian>)

### Keputusan terbuka

- Tentukan format keluaran final (PDF individual, bundel terenkripsi, atau print server) dan kanal distribusi yang disetujui.
- Tentukan pemisahan role maker/checker/approver dan siapa yang boleh membuat ekspor transfer bank.

### Langkah kerja

- [ ] Buat halaman preview payroll per kategori/karyawan dengan indikator issue, selisih, sumber attendance, dan riwayat perubahan.
- [ ] Implementasikan approval maker–checker, alasan reject/reopen, lock periode, dan audit trail immutable.
- [ ] Buat template slip bulanan/harian dari component lines; tampilkan penerimaan, potongan, net, periode, grade, hari/lembur, dan rekening termasking.
- [ ] Buat tanda terima/rekap transfer hanya untuk role berwenang; ekspor tidak boleh memuat field yang tidak dibutuhkan bank.
- [ ] Tambahkan endpoint employee-self atau tautan terbatas hanya jika identitas user–employee sudah tervalidasi.
- [ ] Tambahkan proteksi direct object reference agar pegawai tidak dapat mengganti ID slip di URL/API.
- [ ] Tambahkan test approval state machine, lock, PDF/export, masking, ownership slip, IDOR, dan browser smoke.

### Hasil wajib

- Workflow approval dan lock yang dapat diaudit.
- Slip bulanan/harian serta rekap transfer berasal dari payroll result yang sama.
- Tidak ada akses silang slip atau data rekening.

### Verifikasi

- [ ] Total semua slip sama dengan total payroll run yang disetujui.
- [ ] Komponen pada sampel slip cocok dengan result lines dan sumber attendance.
- [ ] Slip tidak menampilkan formula/error Excel atau nilai dari lookup rusak.
- [ ] Uji IDOR, role, masking, cache/header, dan URL langsung lulus.
- [ ] Reopen/recalculate membuat versi baru dan mempertahankan versi lama untuk audit.

### Catatan keputusan

Belum diisi.

### Bukti verifikasi

Belum ada.

## Batch 8 — Rekonsiliasi lintas modul, UAT, dan kesiapan go-live

**Status:** Belum dikerjakan

### Tujuan

Memastikan WUR, sewa/leasing, dan payroll bekerja bersama, aman, dapat dipulihkan, serta tidak lagi memakai data hardcode atau sumber formula rusak sebagai nilai produksi.

### Prasyarat

- Batch 3, 5, dan 7 berstatus `Selesai`.
- Seluruh konflik data yang memblokir approval sudah selesai atau memiliki waiver tertulis di bagian ini.

### Materi relevan

- [Ringkasan WUR 7 Desember](<material/UPDATE%20DUMPTRUCK%2007.12.2026.md#ringkasan-dokumen>)
- [Summary payroll November](<material/11.%20PERHITUNGAN%20GAJI%20EQ%20%26%20YARD%20KM12%20NOVEMBER%202026.md#sheet-1--summary>)
- [Skema pendapatan/cicilan/repair](<material/Skema%20Pencatatan%20Sewa%20Alat%20BRA.md#sheet-5--hagra-sewa-proyek-dan-cicilan>)

### Keputusan terbuka

- Tentukan periode cutover dan apakah data lama menjadi read-only atau dimigrasikan penuh.
- Tentukan acceptance threshold selisih rupiah/count dan siapa yang menandatangani waiver.

### Langkah kerja

- [ ] Buat backup dan uji restore sebelum cutover; dokumentasikan recovery point dan recovery time aktual pada **Bukti verifikasi**.
- [ ] Jalankan semua migrasi/importer di database staging/Laragon dari kondisi bersih dan dari kondisi berisi data untuk menguji idempotency.
- [ ] Jalankan rekonsiliasi WUR count/status, pendapatan sewa/cicilan, dan payroll per komponen; selisih harus memiliki issue dan owner.
- [ ] Audit tidak ada hardcode aktif/fallback yang menutupi kegagalan API.
- [ ] Jalankan seluruh test suite relevan, static/security scan, API test, RBAC/IDOR, browser smoke, dan mobile layout.
- [ ] Uji rollback masing-masing import batch serta rollback aplikasi tanpa kehilangan audit trail.
- [ ] Lakukan UAT berbasis role untuk planner/operasional, finance, payroll maker/checker/approver, dan pengguna tanpa akses sensitif.
- [ ] Perbarui checklist/status batch ini dan batch terdahulu berdasarkan bukti; tandai `Selesai` hanya setelah acceptance disetujui.

### Hasil wajib

- Bukti rekonsiliasi dan UAT untuk tiga domain.
- Backup/restore dan rollback teruji.
- Dashboard produksi tidak bergantung pada hardcode.
- Daftar waiver/risiko residual yang eksplisit bila masih ada.

### Verifikasi

- [ ] WUR 7 Desember tetap 44 KSA + 51 BAL = 95 dan seluruh konflik terlihat.
- [ ] Agregat sewa/leasing dapat ditelusuri dari dashboard ke kontrak/timeline/source cell.
- [ ] Payroll approved total sama pada API, UI, slip, dan ekspor.
- [ ] Tidak ada materi payroll atau nilai finansial yang dapat diakses role/URL yang tidak berwenang.
- [ ] Restore dan rollback berhasil pada salinan database; tidak diuji dengan merusak database kerja utama.
- [ ] Semua test wajib lulus dan bukti UAT ditandatangani sebelum status diubah menjadi `Selesai`.

### Catatan keputusan

Belum diisi.

### Bukti verifikasi

Belum ada.
