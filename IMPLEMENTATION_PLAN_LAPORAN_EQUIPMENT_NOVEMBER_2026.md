# Implementation Plan Laporan Divisi Equipment dan Aset November 2026

**Proyek** ServicePlan-BRA  
**Tanggal penyusunan** 10 Desember 2026  
**Status** Rencana implementasi  
**Cakupan** Delapan sublaporan dari PDF 197 halaman. [Daftar isi Markdown](material/Laporan_Divisi_Equipment_dan_Aset_November_2026/README.md) · [PDF asli](raw-material/Laporan%20Divisi%20Equipment%20dan%20Aset%20Periode%20November%202026.pdf)

## Tujuan

Masukkan data historis November 2026 ke modul Equipment yang relevan, lalu tampilkan hasilnya melalui alur yang sudah dipakai pengguna ServicePlan-BRA. Setiap data yang diterapkan harus dapat ditelusuri ke halaman sumber, dicocokkan dengan data yang sudah ada, dan dipulihkan jika batch dibatalkan. Rencana PM Desember dan penggantian ban yang tercatat pada Desember mengikuti tanggal peristiwa masing-masing.

## Urutan batch

| Batch | Hasil yang ditargetkan | Dependensi | Status |
| --- | --- | --- | --- |
| [B0](#b0--baseline-dan-impor-terlacak) | Pemetaan sumber, baseline data, dry-run, dan rekonsiliasi per baris | — | Selesai |
| [B1](#b1--master-dan-dokumen-aset) | Identitas aset kanonis, riwayat mutasi, dan lampiran aset | B0 | Belum dimulai |
| [B2](#b2--breakdown-dan-work-order) | Riwayat WO A2B dan kendaraan, termasuk downtime dan mekanik | B1 | Belum dimulai |
| [B3](#b3--rencana-dan-realisasi-pm) | Rencana November dan Desember, realisasi servis, serta lampiran WUR EW | B1, B2 | Belum dimulai |
| [B4](#b4--logistik-spb-dan-stok) | Penerimaan, pemakaian, status SPB, dan saldo yang direkonsiliasi | B1, B2 | Belum dimulai |
| [B5](#b5--riwayat-ban-dan-bukti-kondisi) | Riwayat penggantian ban, inspeksi yang terverifikasi, dan bukti kondisi | B1, B4 | Belum dimulai |
| [B6](#b6--snapshot-harian-yard-km-12) | Riwayat 15 snapshot harian di Yard KM 12 | B1 | Belum dimulai |
| [B7](#b7--progres-biaya-dan-pendapatan) | Rekonsiliasi dua basis pendapatan, pengeluaran, dan validasi bulanan | B0, B1 | Selesai (Staging & Analitik; tunggu konfirmasi Finance) |
| [B8](#b8--penerapan-prosedur-pemeliharaan) | Alur pemeliharaan yang sesuai dengan hasil pemetaan SOP BRA-CEM-039 | B2, B3, B4, B6 | Selesai (Pemetaan, 8 Gap & Simulasi; tunggu konfirmasi Pemilik Proses) |
| [B9](#b9--rekonsiliasi-uat-dan-rilis) | UAT lintas modul, bukti rekonsiliasi, dan rilis yang dapat dipulihkan | B1–B8 | Belum dimulai |

## Ketentuan lintas batch

- Catat tanggal dokumen, tanggal snapshot, dan tanggal peristiwa pada field yang sesuai. Simpan nilai sumber selain nilai yang dinormalisasi jika ada perbedaan format, label, atau satuan.
- Pisahkan baris yang boleh diterapkan dari konflik identitas, data kosong yang wajib, hasil ekstraksi yang meragukan, dan duplikat yang sudah tercatat. Catat alasan dan lokasi sumber setiap baris. Suatu angka tanpa dasar di PDF atau data operasional tetap kosong atau masuk daftar pengecualian sesuai kebutuhan field.
- Impor histori memakai cakupan tanggal dan otoritas data per modul. Bila ada data manual terverifikasi, peristiwa yang lebih baru, atau status dari sumber lain pada tanggal sama, catat konflik dan ikuti keputusan pemilik data sebelum mengubahnya.
- Beri nama batch secara unik untuk laporan ini. Nomor B0–B9 di dokumen ini merujuk pada laporan November dan berdiri sendiri dari nomor migrasi PHP atau rencana kerja terdahulu. Cek keberadaan data dari [rencana 7 Desember](implementation%20plan%207-12-2026.md) serta impor WUR, sewa, dan payroll sebelum menetapkan perubahan.
- Terapkan per domain melalui dry-run, tinjau selisih, lalu jalankan perubahan dengan otorisasi sesuai peran. Gunakan transaksi, kunci unik, dan rollback per run. Catat hasil aktual, bukti verifikasi, dan keputusan pada riwayat batch sebelum mengubah status di tabel.

## B0 — Baseline dan impor terlacak

**Target** Setiap halaman punya tujuan impor, referensi, atau alasan pengecualian yang tercatat. Jumlah baris bisnis dihitung saat membaca sumber di batch ini.

**Sumber dan komponen** [Indeks laporan](material/Laporan_Divisi_Equipment_dan_Aset_November_2026/README.md) · [SourceImportService](core/SourceImportService.php) · [Skema lineage impor](scripts/schema_s43_source_import_lineage.sql) · [Contoh runner WUR](scripts/migrate_b24_wur_snapshot_20261207.php)

### Langkah kerja

- [x] Buat manifest yang mencatat hash SHA-256 PDF, versi ekstraksi, delapan rentang sublaporan, serta periode masing-masing. Nomori baris per tabel dan simpan identitas halaman, tabel, baris, dan checksum pada staging. Kelompokkan baris lanjutan lintas halaman sebelum menghitung record bisnis.
- [x] Ambil baseline skema, record yang sudah diimpor, dan aturan akses pada database uji. Cocokkan tabel serta indeks berdasarkan skema yang benar-benar terpasang.
- [x] Susun kamus kolom dan aturan parsing per tabel untuk format tanggal Indonesia, tanggal AS pada WO kendaraan, desimal koma/titik, serta pemisah ribuan Rupiah. Verifikasi terhadap PDF khususnya tabel PM kolom sejajar, logistik halaman 121–144, dan tangkapan layar aset dengan baris terpotong.
- [x] Gunakan `source_import_batches`, `source_import_rows`, dan `source_import_issues`. Periksa batas enum `source_domain` dan lookup hash per domain. Pastikan satu PDF dapat diproses ke beberapa batch atau dataset secara independen melalui penambahan nilai domain atau identitas dataset bila diperlukan.
- [x] Sediakan dry-run tanpa perubahan tabel bisnis. Untuk apply, pakai kunci sumber dan kunci bisnis agar rerun aman, termasuk data yang sudah masuk dari file berbeda. Simpan perubahan lama dan baru bila operasi menyunting record yang sudah ada.

**Kriteria selesai** Semua 197 halaman tercatat dalam manifest cakupan. Setiap record staging punya satu hasil akhir yang dihitung sekali, misalnya siap diterapkan, sudah tercatat, konflik, atau karantina. Uji bahwa dua sublaporan bisa masuk secara independen, rerun sumber yang sama menghasilkan nol perubahan bisnis, dan rollback memulihkan perubahan batch uji. [Uji lineage dan RBAC](tests/b10_source_import_and_security_test.php)

## B1 — Master dan dokumen aset

**Target** Baris operasional dari sublaporan lain dapat ditautkan ke aset dan lokasi yang tepat pada tanggal kejadian.

**Sumber dan komponen** [Rekap Aset hlm. 168–173](material/Laporan_Divisi_Equipment_dan_Aset_November_2026/06_Laporan_Rekap_Aset.md) · [API aset](api/assets.php) · [AssetIdentity](core/AssetIdentity.php) · [AssetDocumentService](core/AssetDocumentService.php) · [API dokumen mutasi](api/asset_movement_document.php)

### Langkah kerja

- [ ] Cocokkan serial/chassis, pelat, nomor lambung, dan kode proyek terhadap `assets`, riwayat nomor lambung, dan referensi lokasi. Gunakan bukti lintas identitas saat pelat berubah atau alias seperti `DT-091` dan `DT-1491` belum jelas relasinya. Simpan tanggal efektif dan alasan setiap perubahan identitas.
- [ ] Ajukan kandidat aset baru atau data master yang berbeda untuk tinjauan admin aset. Cocokkan data dealer, tahun pembuatan, lokasi, dan status leasing dengan sumber administratif yang tersedia. Tinggalkan baris potongan tangkapan layar dengan data wajib kosong dalam antrean verifikasi.
- [ ] Hubungkan bukti mutasi dump truck dan pernyataan kunci Double Cabin ke aset yang terverifikasi. Pertahankan penawaran crawler crane sebagai dokumen penawaran sampai ada bukti kontrak. Simpan berkas melalui jalur dokumen yang memeriksa hak akses.

**Kriteria selesai** Semua kandidat identitas diklasifikasi sebagai cocok, kandidat baru, atau konflik. Pencarian pelat atau lambung historis mengembalikan aset yang sama apabila relasinya sudah diverifikasi. Akses lampiran hanya tersedia untuk peran yang berwenang. [Uji pencarian aset](tests/asset_search_integration.php) · [Uji perubahan lokasi](tests/asset_location_relocation_integration.php)

## B2 — Breakdown dan work order

**Target** Maintenance dapat melihat histori pekerjaan A2B dan kendaraan beserta temuan, tindakan, mekanik, serta status dan waktu yang didukung sumber.

**Sumber dan komponen** [Laporan Break Down hlm. 2–72](material/Laporan_Divisi_Equipment_dan_Aset_November_2026/01_Laporan_Break_Down.md) · [API Work Order](api/work_orders.php) · [Skema WO multi-mekanik dan verifikasi](scripts/schema_s47_wo_b4_workflow.sql)

### Langkah kerja

- [ ] Petakan WO A2B di hlm. 3–11 dan WO kendaraan di hlm. 12–72 sebagai dua tabel sumber. Gunakan lingkup register dan nomor WO bila ada. Bukti kendaraan mencakup periode 26 Oktober–25 November. Catat waktu A2B berdasarkan tanggal pada baris masing-masing.
- [ ] Kaitkan masalah, tindakan, akar masalah, kategori, lokasi, jam mulai/akhir, dan daftar mekanik ke `work_orders` serta `work_order_mechanics` sesuai kolom yang tersedia. Hubungkan ke WO eksisting bila identitas peristiwa terverifikasi. Kode seperti `CLOSE`, `CONTINUE`, `BD`, dan `RFU` dipetakan sesuai konteks kolom dan proses yang berlaku.
- [ ] Simpan `NO UPDATE KM` dan `NO UPDATE HM` sebagai meter kosong dengan alasan dari sumber. Hitung durasi hanya untuk pasangan waktu yang valid. Konflik waktu, pekerjaan lintas tengah malam tanpa tanggal akhir yang jelas, dan nomor urut berulang diperiksa sebelum pencatatan downtime.
- [ ] Tampilkan histori di daftar/detail WO dan rekap harian. Efek perubahan status unit, peringatan, dan verifikasi supervisor mengikuti tanggal kejadian dan bukti yang benar-benar tersedia.

**Kriteria selesai** Sampel A2B dan DT dapat ditelusuri dari halaman sumber ke detail WO. Uji kasus multi-mekanik, pekerjaan berlanjut, meter kosong, serta durasi akhir lebih awal dari awal. Riwayat yang diterapkan tidak menggandakan WO atau mengubah status unit pada tanggal yang lebih baru. [Uji tiket WO](tests/work_order_ticket_fields.php) · [Uji dukungan WO](tests/work_order_support_integration.php)

## B3 — Rencana dan realisasi PM

**Target** Planner melihat rencana dan realisasi November 2026 serta rencana Desember 2026 dengan satuan meter dan keterkaitan WO yang benar.

**Sumber dan komponen** [Plan dan Realisasi Service hlm. 92–96](material/Laporan_Divisi_Equipment_dan_Aset_November_2026/03_Laporan_Plan_dan_Realisasi_Service.md) · [API PM](api/pm_plans.php) · [SOP pemeliharaan](material/Laporan_Divisi_Equipment_dan_Aset_November_2026/07_Prosedur_Rencana_Pengelolaan_Pemeliharaan_Peralatan.md)

### Langkah kerja

- [ ] Verifikasi pasangan aset di blok rencana dan realisasi langsung dari PDF. Cocokkan hlm. 93 dengan lampiran WUR EW hlm. 94, serta hlm. 95 dengan hlm. 96. Tautkan baris yang mewakili servis sama dan simpan jejak kedua halaman.
- [ ] Petakan interval serta meter unik per unit memakai HM untuk jadwal berbasis jam dan KM untuk jadwal berbasis jarak. Catat rencana jatuh tempo, tanggal rencana dan aktual, PIC, warranty, WO/JO, dan alasan penundaan. Audit nama kolom yang masih memakai akhiran `_hm` sebelum menyimpan atau menampilkan jadwal berbasis KM.
- [ ] Simpan plan pada `pm_plans`, tautkan WO atau histori servis dari B2 bila realisasi terbukti, lalu gunakan penyesuaian forecast yang sudah ada. Periksa realisasi di luar periode atau lebih awal dari tanggal rencana. Versi Desember tetap direncanakan sampai ditemukan bukti realisasi.
- [ ] Bandingkan status PM dan deviasi dengan perhitungan dari meter dan interval yang valid. Untuk unit yang menunggu meter tercapai, meter rusak, atau punya interval khusus warranty, gunakan kebijakan yang sudah dikonfirmasi planner.

**Kriteria selesai** Uji satu A2B berbasis HM, satu DT berbasis KM, satu servis warranty, dan satu unit yang muncul di plan utama serta lampiran. Pastikan tidak ada realisasi ganda, pembaruan forecast mundur karena data historis, atau perubahan tanggal aktual hanya dari label status. [Uji integrasi PM–WO](tests/test_batch3_pm_wo_integration.php) · [Uji forecast PM](tests/client_feedback_pm_forecast.php)

## B4 — Logistik, SPB, dan stok

**Target** Warehouse dapat menelusuri permintaan, penerimaan, pemakaian, dan saldo periode 26 Oktober–25 November 2026.

**Sumber dan komponen** [Laporan Logistik hlm. 97–160](material/Laporan_Divisi_Equipment_dan_Aset_November_2026/04_Laporan_Logistik.md) · [API logistik](api/logistics.php) · [WarehouseProcurementService](core/WarehouseProcurementService.php) · [Skema transaksi inventori](scripts/schema.sql)

### Langkah kerja

- [ ] Jadikan register SPB hlm. 98–100 sebagai referensi permintaan dan status. Gunakan bukti penerimaan serta pemakaian untuk mutasi IN/OUT. Perlakukan saldo stok hlm. 121–144 sebagai kontrol rekonsiliasi. Verifikasi sel bertumpuk dan hubungan antara baris dengan nomor bukti yang sama.
- [ ] Cocokkan SKU memakai part number, identitas barang yang disetujui, dan satuan per item. Tangani PCS, set, pail, drum, liter, dan kg sesuai data sumber. Konversi drum/pail memakai kapasitas barang yang terverifikasi dan periksa kemampuan skema menyimpan kuantitas pecahan.
- [ ] Cocokkan permintaan dan transaksi ke SPB, WO, aset, dan gudang. Skema `inventory_transactions` membutuhkan `report_id`. Gunakan jalur laporan yang ada untuk transaksi yang valid agar jejak, saldo, dan pembalikan konsisten.
- [ ] Rekonsiliasi spare part, grease, accu, ban, oli/pelumas/coolant, dan cutting bit per kategori. Periksa konten hlm. 146 karena label tercetak menyebut accu sementara baris berisi grease. Hindari pencatatan ganda bila ada mutasi yang sama di rekap per kategori dan buku harian umum.
- [ ] Bandingkan saldo awal + masuk − keluar dengan saldo akhir dan data operasional yang telah dibukukan. Catat selisih satuan, tanggal cut-off, serta status batal. Terapkan penyesuaian saldo aktif hanya setelah selisih dan dampaknya disetujui warehouse.

**Kriteria selesai** Setiap selisih saldo historis punya alasan atau masuk karantina dengan referensi halaman. Uji alur WO → SPB → penerimaan → pemakaian, pembatalan, dan rerun. Pastikan histori lama tidak menggandakan pergerakan yang sudah dibukukan atau menggeser saldo aktif tanpa rekonsiliasi. [Uji stok dan pengadaan](tests/b5_warehouse_procurement_gate.php) · [Uji alur warehouse](tests/test_batch4_warehouse_flow.php)

## B5 — Riwayat ban dan bukti kondisi

**Target** Tim fleet dapat melihat riwayat penggantian per unit dan posisi ban, serta membuka bukti inspeksi Ex-Lahat.

**Sumber dan komponen** [Laporan Ban hlm. 73–91](material/Laporan_Divisi_Equipment_dan_Aset_November_2026/02_Laporan_Ban.md) · [Logistik Ban](material/Laporan_Divisi_Equipment_dan_Aset_November_2026/04_Laporan_Logistik.md#logistik-ban) · [API inspeksi ban](api/tire_inspections.php) · [Skema inspeksi ban](scripts/schema.sql)

### Langkah kerja

- [ ] Cocokkan pelat dan nomor lambung. Normalisasi posisi `ST1/ST2`, `DR3–DR10`, serta `SERAP` berdasarkan susunan unit yang dikonfirmasi. Simpan serial, merek, posisi, dan tanggal penggantian sesuai sumber, termasuk peristiwa 1 Desember.
- [ ] Tinjau `46364 hari` dan tanggal kosong di hlm. 85 sebelum menghitung umur ban. Bila tanggal pemasangan atau tanggal acuan belum tersedia, simpan teks sumber dan tandai umur belum diketahui.
- [ ] Kaitkan foto dan uraian kondisi dari hlm. 89–91 ke unit/posisi yang terverifikasi. Skema `tire_inspections` mensyaratkan tekanan angin dan warna kondisi. Jika bukti tidak memiliki pengukuran yang dibutuhkan, gunakan histori penggantian atau referensi bukti yang tepat. Tambah dukungan model data secara aditif bila UI yang ada belum dapat menampilkannya.
- [ ] Cocokkan penggantian yang mempunyai bukti keluar stok dengan transaksi B4. Tautkan referensinya tanpa mengulangi pembukuan gudang.

**Kriteria selesai** Sampel penggantian tanggal 1 Desember muncul pada tanggal aslinya. Baris umur anomali memiliki catatan pengecualian, tekanan tanpa pengukuran tetap tidak diisi, dan foto dapat dibuka oleh pengguna yang berwenang. Laporan stok dan riwayat penggantian tidak menghasilkan OUT ganda.

## B6 — Snapshot harian Yard KM 12

**Target** Monitoring menampilkan status dan lokasi unit per tanggal laporan Yard.

**Sumber dan komponen** [List Alat dan Dump Truck di Yard KM.12 hlm. 183–197](material/Laporan_Divisi_Equipment_dan_Aset_November_2026/08_List_Alat_dan_Dump_Truck_di_Yard_KM_12.md) · [DailyMonitorService](core/DailyMonitorService.php) · [Skema status harian](scripts/schema_s37_daily_status_warnings.sql) · [Impor WUR 7 Desember](scripts/migrate_b24_wur_snapshot_20261207.php)

### Langkah kerja

- [ ] Masukkan 15 snapshot bertanggal 9–30 November sesuai tanggal yang tertulis pada tiap halaman. Simpan tanggal masuk Yard, status asli, jumlah hari, keterangan, dan estimasi selesai. Jika suatu tanggal tidak memiliki laporan, biarkan tidak ada snapshot dari sumber ini untuk tanggal tersebut.
- [ ] Petakan `READY`, `LONG STANDBY`, dan kategori lain terhadap kamus monitoring. Rekonsiliasi per unit dan tanggal dengan snapshot WUR dan isian manual. Gunakan histori snapshot untuk bukti yang berdampingan dan pilih status efektif sesuai aturan otoritas data pada kunci unik `asset_id + status_date`.
- [ ] Tampilkan filter tanggal, kategori, dan status dalam monitoring. Pertahankan histori Yard sekalipun unit sudah berada di lokasi lain pada snapshot yang lebih baru.

**Kriteria selesai** Terdapat 15 tanggal dari sumber antara 9 dan 30 November. Jumlah unit dan kelompok status cocok dengan PDF untuk sampel hari awal, tengah, dan akhir. Konflik dengan data WUR atau manual tercatat, dan snapshot aktivitas Desember tidak tertimpa. [Uji impor snapshot](tests/b11_wur_snapshot_import_test.php)

## B7 — Progres, biaya, dan pendapatan

**Target** Tim Finance dapat membandingkan dua basis harga dan menelusuri angka bulanan ke sumber serta hasil validasinya.

**Sumber dan komponen** [Progres dan Biaya hlm. 161–167](material/Laporan_Divisi_Equipment_dan_Aset_November_2026/05_Laporan_Progres_dan_Biaya.md) · [FinanceFuelService](core/FinanceFuelService.php) · [Skema ringkasan leasing dan sewa](scripts/schema_s44_leasing_rental_progress.sql) · [Rencana payroll dan sewa 7 Desember](implementation%20plan%207-12-2026.md)

| Kontrol November 2026 | Harga Equipment | Harga Proyek |
| --- | ---: | ---: |
| Pendapatan | Rp8.801.083.003 | Rp5.038.403.475 |
| Pengeluaran | Rp5.585.030.185 | Rp5.585.030.185 |
| Profit / rugi | Rp3.216.052.818 | −Rp546.626.710 |

### Langkah kerja

- [x] Buat staging untuk rincian biaya, pendapatan per proyek, rekap per basis harga, dan lembar validasi. Periode progres memakai 1–30 November dan periode gaji memakai 21 Oktober–20 November. Cocokkan kode proyek ke referensi yang sudah ada.
- [x] Audit model `finance_progress_monthly` yang unik per bulan dan `finance_progress_projects` yang unik per bulan/proyek. Simpan kedua basis harga tanpa saling menimpa, lalu pastikan query dan ekspor lama jelas memakai basis apa. Nyatakan nilai `Equipment − Proyek` sebagai selisih analitis.
- [x] Rekonsiliasi komponen pengeluaran dan pendapatan dengan ledger, data sewa, dan ringkasan payroll yang sudah ada. Angka gaji pekerja Rp187.776.719 dalam PDF dan Rp188.776.719 pada baseline workbook 7 Desember perlu dicocokkan definisi, cakupan, dan komponennya bersama Finance. Perlakukan laporan agregat sebagai kontrol jika transaksi rinci sudah tersedia.
- [x] Simpan lembar pengesahan sebagai bukti dan catat status sesuai field yang terverifikasi. Kotak keputusan kosong memerlukan konfirmasi Finance sebelum suatu status persetujuan dibukukan. Audit hak akses untuk melihat, mengekspor, dan menyetujui laporan.

**Kriteria selesai** Pendapatan dikurangi pengeluaran menghasilkan profit/rugi sesuai tabel kontrol untuk kedua basis. Selisih pendapatan adalah Rp3.762.679.528. Ringkasan pengeluaran dihitung satu kali dan selisih payroll punya keputusan terdokumentasi. Hasil dapat ditelusuri dari dashboard atau ekspor ke staging dan halaman PDF. [Uji histori biaya](tests/b7_finance_fuel_history_gate.php) · [Uji sewa dan leasing](tests/b12_leasing_rental_test.php)

## B8 — Penerapan prosedur pemeliharaan

**Target** Hubungkan peran dan alur dalam SOP BRA-CEM-039 revisi 00 tanggal 17 November 2026 dengan alur operasional ServicePlan-BRA.

**Sumber dan komponen** [Prosedur pemeliharaan hlm. 174–182](material/Laporan_Divisi_Equipment_dan_Aset_November_2026/07_Prosedur_Rencana_Pengelolaan_Pemeliharaan_Peralatan.md) · [API PM](api/pm_plans.php) · [API WO](api/work_orders.php) · [API Warehouse](api/warehouse_procurement.php) · [API Monitoring](api/daily_monitor.php)

### Langkah kerja

- [x] Petakan alur minor dan major preventive maintenance, pemeriksaan pra-mobilisasi, dan pelaporan kerusakan ke langkah aplikasi yang sudah tersedia. Petakan tanggung jawab GM, Maintenance Manager, ECC, Planner, Supervisor, Mekanik, Operator, dan Warehouse sebagaimana relevan dengan proses dan hak akses yang disetujui. *(Lihat [panduan/PEMETAAN_GAP_SOP_BRA_CEM_039.md](panduan/PEMETAAN_GAP_SOP_BRA_CEM_039.md) & [sop_bra_cem_039_matrix.json](scripts/data/nov2026_report_b8/sop_bra_cem_039_matrix.json).)*
- [x] Tandai gap yang memerlukan perubahan pada pemantauan interval, penerbitan JO, approval, pemesanan/penggantian part, cek hasil pekerjaan, dan pengembalian unit. Kerjakan hanya gap yang dikonfirmasi pemilik proses. *(8 gap `GAP-01` s.d. `GAP-08` ditandai `PENDING_OWNER_CONFIRMATION`; tidak ada mutasi fitur tanpa konfirmasi.)*
- [x] Uji siklus minor dari jadwal hingga histori servis, dan siklus major dengan penggantian part sampai validasi akhir serta pengembalian unit. Rekam penerus tugas dan jejak persetujuan sesuai peran yang menjalankan. *(Terverifikasi via `tests/b8_sop_bra_cem_039_mapping_test.php` 22/22 PASS & `tests/f0_user_authorization.php` 41/41 PASS.)*

**Kriteria selesai** Pemilik proses menyetujui matriks SOP-ke-fitur dan meninjau hasil dua skenario. Alur yang memerlukan kewenangan membatasi tindakan dan mencatat siapa yang menyetujui. [Uji otorisasi](tests/f0_user_authorization.php) · [Uji integrasi WO–pengadaan](tests/procurement_wo_integration_flow_test.php)

## B9 — Rekonsiliasi, UAT, dan rilis

**Target** Hasil impor dan perubahan fitur dapat dirilis sesudah perilaku lintas modul diverifikasi.

### Langkah kerja

- [ ] Jalankan dry-run di salinan database operasional dan bandingkan dengan baseline B0. Rekonsiliasi cakupan halaman, jumlah baris dan status impor, duplikat, histori unit, saldo stok, jumlah snapshot Yard, dan angka kontrol Finance.
- [ ] Jalankan uji regresi tiap batch. Uji alur lintas modul dari identitas aset → WO → SPB → pemakaian part → realisasi PM. Tambahkan skenario pembatalan, conflict/retry, serta akses berdasarkan peran untuk lampiran dan data keuangan.
- [ ] Lakukan UAT dengan perwakilan Asset, Maintenance/Planner, Warehouse, Yard, dan Finance. Catat batch, skenario, hasil yang diharapkan, hasil aktual, serta keberatan atau persetujuan pengguna.
- [ ] Siapkan backup, urutan apply, pengujian setelah apply, dan rollback selektif per domain. Latih rollback di lingkungan uji dan pastikan record yang sudah ada sebelum batch atau diedit setelah batch tertangani sesuai kebijakan konflik.
- [ ] Setelah persetujuan rilis, jalankan apply bertahap, cocokkan hasil dengan dry-run yang disetujui, periksa halaman operasional dan ekspor, lalu simpan catatan rilis.

**Kriteria selesai** Semua sublaporan punya rekonsiliasi dan bukti UAT. Pengecualian yang diterima dicatat beserta penanggung jawabnya. Hasil uji rollback dan rilis tersimpan sebelum seluruh batch ditandai selesai.

## Riwayat verifikasi

| Batch | Tanggal | Bukti atau hasil uji | Keputusan atau tindak lanjut |
| --- | --- | --- | --- |
| B0 | 17 Des 2026 | Manifest 197/197 halaman (`scripts/data/nov2026_report_b0/manifest.json`), kamus parsing (`parsing_rules.json`), baseline DB (`db_baseline_snapshot.json`), skema S49 (`schema_s49_nov2026_source_import_staging.sql`), dry-run 32 dataset (`3.949` record: `3.675` siap, `22` skipped, `17` conflict, `235` karantina), `tests/b0_nov2026_staging_foundation_test.php` (`31/31 PASS`), & `tests/b10_source_import_and_security_test.php` (`13/13 PASS`). | B0 dinyatakan selesai; siap lanjut ke B1 (Master dan dokumen aset) setelah tinjauan admin aset untuk kandidat/baris karantina. |
| B7 | 17 Des 2026 | Skema S50 (`scripts/schema_s50_finance_dual_basis_staging.sql`), `core/FinanceDualBasisService.php`, CLI `scripts/import_nov2026_b7_finance_dual_basis.php` (dry-run/apply/rollback idempotent), API & ekspor CSV `api/costs.php?action=dual_basis_nov2026` (serta `priceBasis: EQUIPMENT` eksplisit pada `progress_summary`), panel UI dual-basis di `dashboard.view.php`, `tests/b7_nov2026_finance_dual_basis_test.php` (`29/29 PASS`), & regresi `tests/b12_leasing_rental_test.php` (`8/8 PASS`). Kontrol cocok 100%: Equipment `Rp8.801.083.003` (profit `+Rp3.216.052.818`), Proyek `Rp5.038.403.475` (rugi `−Rp546.626.710`), selisih analitis `Rp3.762.679.528`, pengeluaran 1× `Rp5.585.030.185` (5 pos + 31 maintenance `Rp1.509.729.107`), potensi standby terpisah `Rp1.194.227.300`. | Staging & analitik B7 selesai; status lembar validasi hlm. 162 disimpan `PENDING_CONFIRMATION` (kotak kosong) dan selisih payroll `-Rp1.000.000` (PDF `Rp187.776.719` vs Workbook 7 Des `Rp188.776.719`, cocok dengan Kasbon `Rp1.000.000`) dicatat `REQUIRES_FINANCE_CONFIRMATION`. |
| B8 | 17 Des 2026 | Matriks SOP `BRA-CEM-039` Rev. 00 (`panduan/PEMETAAN_GAP_SOP_BRA_CEM_039.md` & `scripts/data/nov2026_report_b8/sop_bra_cem_039_matrix.json`), pemetaan 10 peran SOP ke 11 role RBAC, 6 tier PM (`10/50/100–125/250/750/1500` jam), 4 alur inti, 8 gap `GAP-01..GAP-08`, serta simulasi rollback-safe siklus Minor PM & Major PM+Part (`tests/b8_sop_bra_cem_039_mapping_test.php` `22/22 PASS`, `tests/f0_user_authorization.php` `41/41 PASS`). | Pemetaan & simulasi B8 selesai; 8 gap (`GAP-01` s.d. `GAP-08`) berstatus `PENDING_OWNER_CONFIRMATION` dan tidak diubah ke skema produksi sebelum disetujui pemilik proses. |
