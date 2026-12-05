# Dokumen Terintegrasi: Notulensi Rapat & Detail Pekerjaan Sistem Monitoring, Maintenance, dan Pengadaan Aset

**Tanggal Integrasi:** Sabtu, 5 Desember 2026  
**Sumber Integrasi:**
1. [NOTULENSI_RAPAT_2026-12-04.md](NOTULENSI_RAPAT_2026-12-04.md) (Jumat, 4 Desember 2026)
2. [NOTULENSI_RAPAT_2026-12-05.md](NOTULENSI_RAPAT_2026-12-05.md) (Sabtu, 5 Desember 2026)
3. [Detail Pekerjaan & Gantt Chart (Google Sheets — Sheet `GANCHART` & `DETAIL`)](https://docs.google.com/spreadsheets/d/1EN9_-Q41bwkYlWmUwKUhMLNXMAe6PwnAkJJgQyBSb64/edit?usp=sharing)  
**Dokumen Pendamping:** [BATCH_DETAIL_PEKERJAAN_DAN_CHECKLIST_2026-12-05.md](BATCH_DETAIL_PEKERJAAN_DAN_CHECKLIST_2026-12-05.md) *(Rincian Batch B0–B9 & Checklist Sudah/Belum Selesai)*

**Jadwal Utama:**
- **Development & Trial Paralel (Minggu 1):** 19–25 Desember 2026
- **Integration, Trial & Fixing (Minggu 2):** 26–31 Desember 2026
- **Target Go-Live:** **1 Januari 2027**
- **Evaluasi & Pendampingan Pasca Go-Live (Minggu 3):** 2–5 Januari 2027

---

## 1. Latar Belakang, Tujuan Utama & Komplikasi Saat Ini

### 1.1 Permasalahan & Komplikasi Lapangan
1. **Ketergantungan pada Laporan Manual:** Status aktif/tidak aktifnya aset masih bergantung pada pengecekan dan pelaporan manual dari lapangan. Ketika unit rusak atau berhenti beroperasi—terutama di proyek yang jauh—sering tidak ada laporan.
2. **Keterbatasan Sinyal GPS (Cartrack):** Pelacakan unit melalui Cartrack mengalami kendala sinyal ketika alat beroperasi di area pedalaman, sehingga dibutuhkan mekanisme pencatatan *offline* dan penanganan data terlambat (*delayed sync*).
3. **Ketiadaan Deteksi Dini Status Idle/Overwork (Masukan Mas Cahya — Proyek):** Belum ada peringatan (*warning*) otomatis saat unit tidak bergerak dalam durasi lama untuk membedakan secara jelas apakah unit **Standby**, **Rusak**, **No-Job**, atau justru mengalami **Overwork**.
4. **Keterlambatan Tindak Lanjut Pengadaan & Perbaikan:** Proses pengadaan dan perbaikan belum terkunci target waktunya secara ketat sehingga menyulitkan eskalasi pimpinan (**Bu Widya**) saat melewati *deadline* atau stagnan tanpa *update*.

### 1.2 Tujuan Utama Sistem
1. Menyediakan **rutinitas pagi** berupa daftar rekapitulasi status seluruh aset (**Aktif** vs. **Tidak Aktif**) beserta alasan (*reason*) yang tercatat dan diperbarui setiap hari.
2. Memfokuskan **Tim PIC Equipment** pada unit yang terindikasi tidak aktif melalui integrasi **GPS & API Cartrack**, lalu menghubungkannya langsung ke daftar *maintenance* dan kebutuhan suku cadang.
3. Mengukur **Physical Availability (PA)** dan **produktivitas per unit** dengan ambang evaluasi **< 90%** sebagai dasar keputusan pimpinan: **dipertahankan, diperbaiki, overhaul (perbaikan total), dipindah proyek, atau dijual**.
4. Menegakkan disiplin **Work Order (WO)** (foto wajib, dropdown penyebab/tindakan, target selesai terkunci), **Preventive Maintenance (reminder H-3/H-1)**, alur **Gudang → SPB → PO**, serta **SLA pengadaan 2 hari**.
5. Menyediakan antarmuka **Desktop** untuk manajemen/monitoring, tampilan responsif **iPad/Mobile**, serta **akses lapangan sederhana (3 tombol utama + QR/Barcode)** yang mendukung **mode offline**.

---

## 2. Spesifikasi Fungsional Terintegrasi (Dipetakan ke Paket Pekerjaan)

### A. Fondasi Master Data, QR/Barcode & Dokumen Aset
*(Terkait Paket `DETAIL` #1, #2, #3, #5, #18)*

- **Finalisasi Master Data Aset (`#1`):** Validasi seluruh aset (kode, nama, kategori, merek, tipe, tahun, no. rangka, no. mesin, no. polisi), proyek, lokasi, PIC, status, status GPS, pembersihan unit duplikat/terjual, dan rekonsiliasi data impor lama.
- **Filter Project Terpusat (`#5`):** Filter proyek konsisten di seluruh modul (Dashboard, Peta, Tabel Aset, Laporan, Biaya, WO, dan Ekspor).
- **QR/Barcode & Akses Lapangan 3 Tombol (`#2`):**
  - Setiap aset memiliki QR code/barcode cetak yang menampilkan identitas dasar, lokasi/proyek, status, nilai PA, jadwal service, riwayat maintenance, dan dokumen.
  - Khusus kebutuhan lapangan dibuat ringkas dengan **3 tombol utama**: (1) Lihat Identitas Aset, (2) Lihat Detail/Kondisi Aset, (3) Ubah/Laporkan Status Aset.
- **Dokumen & Riwayat Unit (`#3`):** Penyimpanan master dokumen legal & teknis (**BPKB, STNK, KIR, SILO**, faktur pembelian, sertifikat/izin, polis asuransi, uji kelayakan, manual, foto) dilengkapi pengingat masa berlaku, serta tab riwayat terpadu (lokasi, WO, PM, biaya, BBM) per unit.
- **Hak Akses & Tampilan Responsif (`#18`):** Dashboard khusus pimpinan (*View Monitor*), pengaturan hak akses per peran (Pimpinan, Equipment, Proyek, Mekanik, Gudang, Pengadaan, Finance, Lapangan), serta tampilan responsif Desktop, iPad, dan HP.

### B. Rutinitas Pagi, GPS/Cartrack, Peta & Warning Idle/Overwork
*(Terkait Paket `DETAIL` #6, #7, #8, #9)*

- **Integrasi GPS & Cartrack (`#7`):** Wajib GPS untuk seluruh aset (aset tanpa GPS masuk daftar tindak lanjut), mapping GPS ke aset via API, pengambilan posisi aktual, histori perjalanan, deteksi kehilangan sinyal, serta penyimpanan *offline*/sinkronisasi data terlambat untuk area pedalaman.
- **Peta & Monitoring Lokasi Unit (`#6`):** Marker status aktif/tidak aktif, detail unit langsung dari peta, pembaruan lokasi, waktu pergerakan terakhir, indikator GPS basi/rusak, dan daftar aset tanpa GPS.
- **Monitoring Status Harian Unit / Rutinitas Pagi (`#8`):** Input dan rekap harian status unit aktif vs. tidak aktif, **wajib isi alasan tidak aktif** (*Standby*, *Breakdown*, *No-Job*, *Missing Report*, menunggu part, maintenance), dan sinkronisasi otomatis ke daftar *maintenance* beserta kebutuhannya.
- **Warning Unit Tidak Bergerak & Overwork (`#9`):** Deteksi otomatis *no-movement* (durasi dapat dikonfigurasi), *standby* berkepanjangan, indikasi rusak/habis BBM/hilang sinyal, serta *overwork/overtime* (masukan **Mas Cahya — Proyek**), lengkap dengan konfirmasi alasan, notifikasi dashboard/mobile/PIC, dan alarm kondisi kritis.

### C. Dashboard Pimpinan & Evaluasi KPI Availability (< 90%)
*(Terkait Paket `DETAIL` #4)*

- **Dashboard Pimpinan (`#4`):** *View Monitor* terpusat yang menampilkan rekap aset aktif/tidak aktif + alasan, posisi aktual unit, *Physical Availability (PA)* & produktivitas per unit, daftar unit **PA < 90%** beserta penyebabnya (sering rusak vs. tidak dapat *job*), status maintenance & pengadaan terlambat, serta perbandingan biaya vs. pendapatan sebagai dasar keputusan **perbaiki / overhaul / jual**.

### D. Work Order/JO Mekanik, Mobile Offline, Gudang & Pengadaan
*(Terkait Paket `DETAIL` #10, #11, #12, #13, #14)*

- **Penyempurnaan WO/JO Mekanik (`#10`):**
  - Identitas aset, lokasi, proyek, pelapor, multi-mekanik & *lead mechanic*, progres harian, kebutuhan material, dan verifikasi atasan.
  - **Dropdown terstandar** untuk *Penyebab Kerusakan* dan *Tindakan Perbaikan* (dengan opsi **Lainnya** + keterangan tambahan).
  - **Wajib Upload Foto** dokumentasi (sebelum, selama, dan setelah perbaikan) serta lampiran dokumen.
  - **Penguncian (*Lock*) Target Selesai:** Target selesai wajib diisi saat WO diajukan dan **terkunci tidak dapat diedit bebas**; revisi target hanya melalui persetujuan/otorisasi dengan *audit trail* permanen (pengguna, alasan, waktu).
- **WO Mekanik Mobile & Mode Offline (`#11`):** Tampilan *"Tugas Saya"* untuk mekanik di HP, input laporan/progres/QR/foto secara *offline* dengan penyimpanan lokal, antrean unggah foto, sinkronisasi otomatis saat sinyal kembali, penanda data belum sinkron, dan pencegahan duplikasi/konflik data.
- **Integrasi Gudang & Pengadaan (`#12`):** Alur penuh `WO → Cek Stok Gudang → Pengeluaran Barang (jika ada) / Terbit SPB (jika kurang) → PO → Penerimaan Barang → Serah ke Mekanik → WO Lanjut/Selesai`, sekaligus pembenahan part duplikat dan part tanpa nomor.
- **Monitoring Pengadaan & Eskalasi SLA 2 Hari (`#13`):** Pelacakan status, PIC, target penyelesaian, *aging* pengadaan, daftar pengadaan **tanpa update > 2 hari** (parameter dapat dikonfigurasi), alasan keterlambatan, estimasi kedatangan barang, serta tombol/jalur *follow-up* langsung untuk **Bu Widya** dan pimpinan.
- **Notifikasi & Reminder Otomatis (`#14`):**
  - 7 kategori notifikasi: *Availability*, *Maintenance*, *Preventive Maintenance*, *Pengadaan*, *GPS*, *Fuel*, dan *Produktivitas*.
  - **Reminder Preventive Maintenance otomatis:** **H-3**, **H-1**, **Hari-H**, dan **Terlambat** ke mekanik, PIC Equipment, PIC Proyek, dan pimpinan.
  - Notifikasi mekanik (WO baru/progres/foto belum lengkap), WO melewati *deadline*, pengadaan > 2 hari tanpa *update*, dan mekanisme anti-notifikasi ganda.

### E. Analisis Biaya-Pendapatan, Monitoring BBM & Pelaporan
*(Terkait Paket `DETAIL` #15, #16, #17)*

- **Monitoring Biaya & Pendapatan (`#15`):** Kategorisasi biaya (maintenance, spare part, pengadaan, BBM, tenaga kerja) per unit, tipe unit, proyek, dan jenis kerusakan; penelusuran langsung ke WO & part; perbandingan biaya vs. pendapatan untuk analisis kelayakan **repair / overhaul / sell**.
- **Monitoring BBM & Deteksi Kebocoran (`#16`):** Validasi *fuel log*, penetapan *baseline* konsumsi standar per unit/tipe/proyek, deteksi konsumsi abnormal/penurunan mendadak/indikasi kebocoran, alur investigasi, dan dashboard BBM.
- **Finalisasi Laporan & Ekspor (`#17`):** Laporan per unit, rekap pimpinan, ekspor *Update Dump Truck*, serta validasi konsistensi angka antara tampilan layar dan berkas ekspor.

---

## 3. Matriks Terintegrasi: 20 Paket Pekerjaan, Bobot, Jadwal Gantt & Dependensi

> **Catatan Penyelarasan Data Spreadsheet:**  
> - Pada sheet `DETAIL`, 3 nilai kolom *Dependency* terkonversi otomatis menjadi nomor seri tanggal Excel/Sheets (`46029` = `1, 7`; `46211` = `7, 8`; `40918` = `1, 10, 12`). Pada tabel di bawah ini nilai tersebut telah dinormalisasi kembali ke nomor item `DETAIL` yang benar.  
> - Kolom **No. Gantt** merujuk urutan prioritas pengerjaan di sheet `GANCHART` (total bobot = **100%**, status awal seluruhnya `BELUM MULAI`), sedangkan **No. Detail** merujuk nomor paket di sheet `DETAIL` yang menjadi acuan dependensi.

| No. Detail | No. Gantt | Paket Pekerjaan | Cakupan Utama (Gabungan Sheet & Notulensi) | Estimasi | Bobot | Jadwal Gantt (19 Des 2026 – 5 Jan 2027) | Bergantung pada (No. Detail) | Strategi Pengerjaan |
|---:|---:|---|---|---|---:|---|---|---|
| **1** | 3 | **Finalisasi Master Data Aset** | Validasi aset, proyek, lokasi, PIC, status, GPS, unit duplikat/terjual, rekonsiliasi data impor lama | 4–6 hari | 6% | **Dev:** 19–23 Des | — | Prioritas utama; fondasi seluruh sistem |
| **2** | 9 | **QR dan Detail Identitas Aset** | Generate QR/barcode, cetak label, halaman detail aset, **3 tombol lapangan**, tampilan mobile | 3–5 hari | 3% | **Dev:** 20–23 Des | `1` | Paralel setelah ID aset ditetapkan |
| **3** | 10 | **Dokumen dan Riwayat Unit** | **BPKB, STNK, KIR, SILO**, manual, foto, reminder kedaluwarsa, riwayat lokasi, WO, PM, biaya, BBM per unit | 3–5 hari | 3% | **Dev:** 20–22 Des<br>**Int:** 28–29 Des | `1, 10, 15, 16` | Modul dokumen dikerjakan dahulu; riwayat diintegrasikan bertahap |
| **4** | 13 | **Dashboard Pimpinan** | View Monitor: rekap aset aktif/tidak aktif, posisi unit, availability, produktivitas, PA per unit, unit **PA < 90%** | 5–7 hari | 5% | **Dev:** 22–25 Des<br>**Int:** 26–28 Des | `1, 5, 6, 8` | Layout paralel; integrasi data menyusul |
| **5** | 4 | **Filter Project Terpusat** | Filter proyek konsisten untuk dashboard, peta, tabel aset, laporan, biaya, WO, dan ekspor | 2–3 hari | 2% | **Dev:** 19–21 Des | `1` | Paralel setelah struktur proyek disepakati |
| **6** | 11 | **Peta dan Monitoring Lokasi Unit** | Marker status, detail unit, update lokasi, posisi terakhir, GPS basi/rusak, daftar aset tanpa GPS | 4–6 hari | 4% | **Dev:** 21–24 Des<br>**Int:** 25–26 Des | `1, 7` *(koreksi `46029`)* | Peta dapat dikembangkan paralel dengan koordinat uji sebelum feed GPS aktif |
| **7** | 1 | **Integrasi GPS dan Cartrack** | Mapping GPS ke aset, pengambilan posisi via API, histori perjalanan, kehilangan sinyal (pedalaman), data *offline*/terlambat | 6–10 hari | 9% | **Dev:** 19–25 Des<br>**Int:** 26–28 Des | `1` | Integrasi API dimulai sejak hari pertama |
| **8** | 8 | **Monitoring Status Harian Unit** | Rutinitas pagi: input status harian, alasan tidak aktif wajib, *missing report*, standby, breakdown, no-job, rekap pagi | 4–6 hari | 4% | **Dev:** 20–24 Des | `1` | Paralel setelah identitas unit tersedia |
| **9** | 15 | **Warning Unit Tidak Bergerak & Overwork** | Deteksi *no-movement*, standby terlalu lama, *overwork/overtime* (Proyek), konfirmasi alasan, area monitoring warning | 4–6 hari | 4% | **Dev:** 23–25 Des<br>**Int:** 26–28 Des | `7, 8` *(koreksi `46211`)* | Logika warning paralel; validasi setelah data GPS & harian tersedia |
| **10** | 2 | **Penyempurnaan WO/JO Mekanik** | Target selesai, **penguncian target**, revisi berotorisasi, multi-mekanik, *lead mechanic*, progres, dropdown penyebab/tindakan, **upload foto**, laporan harian | 7–10 hari | 9% | **Dev:** 19–25 Des<br>**Int:** 26–27 Des | `1` | Dimulai sejak hari pertama |
| **11** | 6 | **WO Mekanik Mobile dan Offline** | Tampilan *"Tugas Saya"*, input dari HP, penyimpanan *offline*, antrean foto, sinkronisasi otomatis, penanganan konflik/duplikasi | 7–10 hari | 8% | **Dev:** 20–26 Des<br>**Int:** 27–29 Des | `10` | Paralel dengan kontrak data WO yang disepakati |
| **12** | 7 | **Integrasi Gudang dan Pengadaan** | WO cek stok, pengeluaran barang, SPB saat stok kurang, relasi SPB–PO–penerimaan–WO, perbaikan part duplikat & part tanpa nomor | 6–9 hari | 8% | **Dev:** 20–25 Des<br>**Int:** 26–28 Des | `10` | Struktur gudang paralel; integrasi transaksi WO menyusul |
| **13** | 17 | **Monitoring Pengadaan** | Status & PIC pengadaan, target penyelesaian, *aging*, daftar pengadaan **tanpa update > 2 hari**, eskalasi & *follow-up* (Bu Widya) | 3–4 hari | 3% | **Dev:** 26–27 Des<br>**Int:** 28–29 Des | `12` | Tampilan paralel; validasi setelah transaksi SPB–PO tersedia |
| **14** | 16 | **Notifikasi & Reminder Otomatis** | 7 kategori notifikasi, **reminder PM H-3/H-1/Hari-H/Terlambat**, notifikasi mekanik, WO terlambat, pengadaan > 2 hari, anti-notifikasi ganda | 4–6 hari | 4% | **Dev:** 23–26 Des<br>**Int:** 27–28 Des | `9, 10, 12, 13` | *Notification engine* paralel; trigger diintegrasikan bertahap |
| **15** | 12 | **Monitoring Biaya dan Pendapatan** | Kategori biaya, biaya per unit/tipe/proyek, penelusuran ke WO & part, pendapatan per unit, perbandingan biaya–pendapatan, analisis *repair/overhaul/sell* | 6–9 hari | 7% | **Dev:** 21–26 Des<br>**Int:** 27–28 Des | `1, 10, 12` *(koreksi `40918`)* | Struktur biaya paralel; integrasi transaksi menyusul |
| **16** | 14 | **Monitoring BBM dan Kebocoran** | Validasi *fuel log*, baseline konsumsi, konsumsi abnormal, indikasi kebocoran, investigasi, dashboard BBM | 5–8 hari | 5% | **Dev:** 22–26 Des<br>**Int:** 27–29 Des | `1, 7*` | Analisis *fuel log* dimulai independen (*opsional diperkaya data GPS `#7`) |
| **17** | 18 | **Finalisasi Laporan dan Ekspor** | Laporan per unit, rekap pimpinan, ekspor *Update Dump Truck*, konsistensi angka layar & file ekspor | 3–4 hari | 3% | **Dev:** 26–27 Des<br>**Int:** 28–29 Des | `3, 4, 5, 8, 10, 12, 15, 16` | Template laporan paralel; validasi akhir setelah seluruh integrasi |
| **18** | 5 | **Penyempurnaan Hak Akses & Tampilan** | Dashboard khusus pimpinan, hak akses mekanik/gudang/finance/proyek, responsif desktop, iPad, dan HP | 3–5 hari | 3% | **Dev:** 19–21 Des<br>**Int:** 28–29 Des | Seluruh modul | Konfigurasi role paralel; pengujian akses bertahap |
| **19** | 20 | **Trial Pengguna dan Perbaikan** | Trial lintas divisi, pilot mekanik, pengujian transaksi nyata, pencatatan temuan, perbaikan, dan *retest* | 5–8 hari | 6% | **Trial & Fixing:** 19–31 Des | Setiap modul siap | Berjalan paralel sepanjang 19–31 Desember |
| **20** | 19 | **Persiapan & Pelaksanaan Go-Live** | Migrasi data, backup, SOP, video panduan mekanik, pelatihan, deployment, *smoke test*, pendampingan | 5–8 hari | 4% | **Int:** 27–31 Des<br>**Go-Live:** **1 Jan 2027**<br>**Eval:** 2–5 Jan 2027 | `17, 18, 19` | Persiapan paralel; peluncuran setelah *final acceptance* |
| | | **TOTAL** | **20 Paket Pekerjaan Terintegrasi** | | **100%** | **19 Des 2026 – 5 Jan 2027** | | |

---

## 4. Peta Jalan Eksekusi (*Timeline* Mingguan)

| Periode | Fokus Utama | Paket Pekerjaan Aktif (`No. Detail`) |
|---|---|---|
| **Minggu 1 (19–25 Des 2026)** | **Development Fondasi & Modul Inti + Awal Trial** | Fondasi & akses (`#1, #5, #18`), GPS/Cartrack & Peta (`#7, #6`), Status Harian & QR (`#8, #2, #3`), WO Mekanik & Mobile Offline (`#10, #11`), Gudang–PO (`#12`), Dashboard, Biaya, BBM, Warning & Notifikasi (`#4, #15, #16, #9, #14`), serta awal Trial bertahap (`#19`). |
| **Minggu 2 (26–31 Des 2026)** | **Integrasi Lintas Modul, Finalisasi, Trial & Fixing** | Penyelesaian Monitoring Pengadaan (`#13`) & Ekspor Laporan (`#17`), integrasi penuh lintas modul (`#3, #4, #6, #7, #9–#18`), perbaikan hasil trial (`#19`), serta migrasi data, SOP, pelatihan & *smoke test* (`#20`). |
| **Minggu 3 (1–5 Jan 2027)** | **Go-Live & Evaluasi Pendampingan** | **Go-Live resmi 1 Januari 2027**, dilanjutkan masa evaluasi, stabilisasi operasional, dan pendampingan pengguna pada **2–5 Januari 2027** (`#20`). |

---

## 5. Matriks Peran Pengguna & Pemangku Kepentingan

| Peran / Pihak | Tanggung Jawab & Penggunaan Sistem |
|---|---|
| **Pimpinan (termasuk Bu Widya)** | Memantau *View Monitor* keseluruhan, PA & produktivitas unit (< 90%), biaya vs. pendapatan, keterlambatan WO/pengadaan (> 2 hari / lewat *deadline*), melakukan *follow-up* langsung, dan mengambil keputusan *repair / overhaul / jual*. |
| **Tim PIC Equipment** | Fokus pada rutinitas pagi: memantau unit aktif vs. tidak aktif, memastikan alasan ketidaktifan terisi harian, memantau lokasi/GPS, menindaklanjuti unit PA < 90%, dan mengawal daftar *maintenance*. |
| **Tim Proyek (termasuk Mas Cahya)** | Memantau unit per proyek, memverifikasi kondisi lapangan, serta menindaklanjuti peringatan (*warning*) unit **tidak bergerak lama**, **Standby**, dan **Overwork**. |
| **Mekanik** | Menerima *job order* di menu *"Tugas Saya"*, memperbarui progres (online/offline), mengisi dropdown penyebab & tindakan perbaikan, mengunggah foto wajib, dan menerima *reminder* service H-3/H-1. |
| **Tim Gudang** | Mengecek ketersediaan stok untuk WO, mengalokasikan/mengeluarkan barang, dan memperbarui status penyerahan barang ke mekanik. |
| **Tim Pengadaan (Procurement)** | Memproses SPB menjadi PO, memperbarui status pengadaan minimal setiap ≤ 2 hari, mengisi estimasi kedatangan barang, dan mencatat alasan jika terjadi keterlambatan. |
| **Tim Lapangan** | Memindai QR/barcode melalui **3 tombol utama**, mengubah status aset, melaporkan kerusakan, mengunggah dokumentasi, baik secara online maupun *offline*. |

---

## 6. Kriteria Keberhasilan Trial (19–31 Desember 2026)

1. Seluruh aset tampil di master data dan dapat difilter berdasarkan proyek secara konsisten.
2. Posisi aktual, detail unit, status GPS rusak/hilang sinyal, dan daftar unit tanpa GPS tampil di peta.
3. Unit yang tidak bergerak terdeteksi otomatis (*warning* standby/overwork) dan alasan ketidaktifan dapat dicatat harian.
4. QR/barcode aset dapat dipindai dengan antarmuka lapangan 3 tombol sederhana.
5. Work Order dapat dibuat, menugaskan multi-mekanik, mengunggah foto wajib, menggunakan dropdown terstandar, dan **mengunci target selesai** agar tidak bisa diubah bebas.
6. Mekanik menerima notifikasi tugas serta **reminder PM H-3, H-1, Hari-H, dan Terlambat**.
7. Alur pengecekan gudang → SPB → PO → penerimaan barang terhubung penuh ke WO.
8. Pengadaan tanpa *update* selama **> 2 hari** atau melewati *deadline* memunculkan notifikasi eskalasi untuk *follow-up* Bu Widya/pimpinan.
9. Input mobile dan sinkronisasi *offline* (termasuk antrean foto) berjalan tanpa duplikasi data.
10. Dashboard pimpinan (termasuk penanda unit PA < 90% dan perbandingan biaya-pendapatan) tampil baik di desktop, iPad, dan mobile, dengan angka konsisten terhadap file ekspor.

---

## 7. Daftar Tindak Lanjut Pra-Trial & Operasional (*Action Items*)

| No. | Tindak Lanjut | Paket Terkait | PIC | Target |
|---:|---|---|---|---|
| 1 | Memastikan seluruh aset bersih masuk ke master data (hapus duplikat/unit terjual) | `#1` | Admin Aset / PIC Equipment | Sebelum 19 Des 2026 |
| 2 | Mendata seluruh aset yang belum memiliki GPS untuk pengadaan/pemasangan | `#1, #6, #7` | Tim PIC Equipment | Sebelum 19 Des 2026 |
| 3 | Menentukan kredensial API, format integrasi GPS/Cartrack, & skema data area pedalaman | `#7` | Tim IT & PIC Equipment | 19 Des 2026 (Hari 1) |
| 4 | Menetapkan ambang parameter durasi unit tidak bergerak (*standby*) & batas *overwork* | `#9` | Tim Equipment & Proyek (Mas Cahya) | Sebelum 23 Des 2026 |
| 5 | Menyepakati daftar dropdown standar *Penyebab Kerusakan* & *Tindakan Perbaikan* | `#10` | Tim Maintenance / Equipment | 19 Des 2026 |
| 6 | Menetapkan SLA target penyelesaian WO, otorisasi revisi target terkunci, & SLA pengadaan 2 hari | `#10, #13` | Manajemen (Bu Widya) | Sebelum 20 Des 2026 |
| 7 | Menyepakati alur baku status Gudang → SPB → PO → Penerimaan Barang | `#12, #13` | Tim Gudang & Pengadaan | Sebelum 20 Des 2026 |
| 8 | Menentukan daftar penerima untuk 7 kategori notifikasi & *reminder* | `#14` | Manajemen & PIC Equipment | Sebelum 23 Des 2026 |
| 9 | Melengkapi dokumen master (BPKB, STNK, KIR, SILO) dan foto setiap unit secara bertahap | `#3` | PIC Aset / Admin | Bertahap (mulai 20 Des 2026) |
| 10 | Menyiapkan Dashboard Pimpinan, akses lapangan 3 tombol + QR, dan mekanisme *offline* | `#2, #4, #11, #18` | Tim IT | 19–29 Des 2026 |
| 11 | Menjalankan trial lintas divisi (pilot mekanik, proyek, gudang, pengadaan, pimpinan) & *fixing* | `#19` | Seluruh PIC & Tim IT | 19–31 Des 2026 |
| 12 | Menyelesaikan migrasi data, SOP, video panduan mekanik, pelatihan, & *Go-Live* | `#20` | Seluruh Tim | **1 Januari 2027** |
| 13 | Melakukan evaluasi dan pendampingan pasca *Go-Live* | `#20` | Tim IT & Seluruh PIC | 2–5 Januari 2027 |
