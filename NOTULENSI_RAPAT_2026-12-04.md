# Notulensi Rapat Sistem Monitoring dan Maintenance Aset

**Hari/Tanggal:** Jumat, 4 Desember 2026  
**Agenda:** Pengembangan sistem monitoring aset, maintenance, pengadaan, dan pelaporan lapangan  
**Target Trial:** H-14 sebelum *go-live*  
**Target Go-Live:** 1 Januari 2027

---

## 1. Latar Belakang

Saat ini status aktif atau tidak aktifnya aset masih sangat bergantung pada laporan manual dari tim lapangan. Ketika unit berhenti bergerak atau mengalami kerusakan, informasi tersebut sering terlambat atau tidak dilaporkan.

Sistem yang dikembangkan diharapkan dapat:

- Menampilkan seluruh aset beserta status aktif dan tidak aktif.
- Mengidentifikasi unit yang tidak bergerak melalui data GPS.
- Mencatat alasan unit tidak aktif.
- Menghubungkan unit bermasalah dengan proses maintenance.
- Mengukur *physical availability* (PA) dan produktivitas setiap unit.
- Membantu pimpinan menentukan apakah unit perlu diperbaiki, diperbaiki total, atau dijual.
- Menyediakan informasi aset yang tercatat dan diperbarui setiap hari.

## 2. Tujuan Utama

1. Menyediakan rekapitulasi *availability* dan posisi unit untuk pimpinan.
2. Memberikan informasi status seluruh aset secara aktual.
3. Memudahkan tim equipment mengidentifikasi unit yang tidak aktif.
4. Memastikan setiap kerusakan memiliki laporan, target penyelesaian, dan dokumentasi.
5. Mengontrol pekerjaan tim lapangan dan pihak kerja sama.
6. Memantau proses pengadaan dan maintenance sampai selesai.
7. Menghubungkan data operasional, biaya, pendapatan, GPS, dan work order.
8. Menyediakan akses melalui desktop, tablet, dan perangkat mobile.
9. Mendukung input data secara offline untuk area dengan koneksi terbatas.

## 3. Dashboard Pimpinan

Dashboard khusus pimpinan berupa **View Monitor** yang menampilkan:

- Rekapitulasi *availability* seluruh unit.
- Posisi dan lokasi aktual unit.
- Status unit aktif dan tidak aktif beserta alasannya.
- Unit yang tidak bergerak dalam waktu tertentu.
- *Physical availability* dan produktivitas setiap unit.
- Daftar unit dengan PA di bawah 90%.
- Daftar unit yang sering rusak atau tidak mendapatkan pekerjaan.
- Status pekerjaan maintenance dan pengadaan barang.
- Pekerjaan yang melewati target penyelesaian.
- Perbandingan biaya dan pendapatan.
- Filter berdasarkan proyek.
- Tampilan responsif untuk desktop, iPad, dan mobile.

Dashboard digunakan sebagai dasar pengambilan keputusan, misalnya unit tetap dioperasikan, diperbaiki, diperbaiki secara menyeluruh, dipindahkan ke proyek lain, atau dijual karena tidak produktif.

## 4. Monitoring Availability dan Produktivitas

Sistem harus menyediakan daftar seluruh aset dengan informasi:

- Status aktif atau tidak aktif.
- Alasan aset tidak aktif.
- Lokasi dan waktu pergerakan terakhir.
- Proyek tempat aset digunakan.
- Nilai *physical availability* dan produktivitas.
- Riwayat kerusakan, maintenance, dan penggunaan unit.

Jika PA unit berada di bawah **90%**, sistem harus membantu menjelaskan penyebabnya, seperti:

- Unit sering rusak.
- Unit sedang menunggu suku cadang.
- Unit tidak mendapatkan pekerjaan.
- Unit dalam kondisi standby.
- Unit sedang menjalani maintenance.
- Unit tidak produktif.
- Unit mengalami *overwork* atau *overtime*.

Data tersebut digunakan untuk menentukan apakah unit perlu dipertahankan, diperbaiki, atau dijual.

## 5. Peta dan GPS

Peta sudah tersedia dan perlu dikembangkan agar menampilkan data aktual.

### Fitur yang Dibutuhkan

- Posisi aktual dan pembaruan lokasi setiap unit.
- Filter unit berdasarkan proyek.
- Detail unit langsung dari peta.
- Status aktif atau tidak aktif.
- Waktu pergerakan terakhir.
- Indikasi unit yang terlalu lama tidak bergerak, standby, atau *overwork*.
- Riwayat perjalanan atau *tracking* unit.
- Integrasi GPS melalui API.
- Dukungan data Cartrack.

### Ketentuan GPS

- Setiap aset diwajibkan memiliki GPS.
- Aset yang belum memiliki GPS harus dimasukkan ke daftar tindak lanjut.
- Sistem harus dapat menerima data GPS melalui API.
- Perlu mekanisme penyimpanan data secara offline karena sinyal di daerah pedalaman sering tidak stabil.
- Data perjalanan Cartrack diharapkan dapat digunakan secara online maupun offline.

## 6. Warning Unit Tidak Bergerak

Sistem perlu memberikan notifikasi ketika alat tidak bergerak dalam jangka waktu tertentu untuk memeriksa apakah unit:

- Tidak aktif atau sedang standby.
- Mengalami kerusakan.
- Kehabisan bahan bakar atau mengalami kebocoran.
- Tidak mendapatkan pekerjaan.
- Tidak memiliki sinyal GPS.
- Bekerja terlalu lama atau *overwork*.

Jika memungkinkan, peringatan dibuat dalam bentuk notifikasi dashboard, notifikasi mobile, notifikasi kepada PIC, dan alarm untuk kondisi kritis. Durasi unit tidak bergerak harus menjadi parameter yang dapat dikonfigurasi.

## 7. Identitas Aset dan QR Code

Setiap aset harus memiliki QR code atau barcode. Ketika dipindai, sistem menampilkan:

- Nomor atau kode, nama, jenis, dan tipe aset.
- Nomor polisi atau nomor registrasi.
- Proyek atau lokasi saat ini.
- Status dan kondisi aset.
- Nilai PA.
- Jadwal service berikutnya.
- Riwayat maintenance.
- Dokumen, foto, dan dokumentasi unit.

Untuk kebutuhan lapangan, tampilan dibuat sederhana dengan tiga fungsi utama:

1. Melihat identitas aset.
2. Melihat detail atau kondisi aset.
3. Mengubah atau melaporkan status aset.

## 8. Work Order dan Maintenance

Setiap unit yang mengalami kerusakan harus memiliki laporan dan dokumentasi.

### Informasi Work Order

- Identitas aset, lokasi, dan proyek.
- Tanggal, waktu, dan pelapor.
- Jenis serta penyebab kerusakan.
- Hal yang perlu diperbaiki.
- Mekanik atau PIC yang bertanggung jawab.
- Target mulai dan target selesai.
- Status pekerjaan.
- Kebutuhan material atau suku cadang.
- Foto sebelum, selama, dan setelah perbaikan.
- Lampiran dokumen dan catatan pekerjaan.
- Riwayat perubahan status.

### Penyebab Kerusakan dan Hal yang Diperbaiki

Kedua kolom dibuat dalam bentuk dropdown agar pelaporan seragam. Masing-masing menyediakan daftar pilihan, opsi **Lainnya**, dan kolom keterangan tambahan jika opsi tersebut dipilih.

### Penguncian Target Selesai

Target selesai harus ditentukan saat work order diajukan. Setelah diajukan:

- Target tidak boleh diedit secara bebas.
- Perubahan harus melalui persetujuan atau otorisasi.
- Sistem mencatat pengguna, alasan, dan waktu perubahan.
- Riwayat perubahan tidak boleh dihapus.

## 9. Alur Work Order, Gudang, dan Purchase Order

Ketika work order membutuhkan material atau suku cadang:

1. Sistem memeriksa ketersediaan barang di gudang.
2. Jika tersedia, barang dialokasikan dari gudang.
3. Jika tidak tersedia, kebutuhan diteruskan ke proses pengadaan atau Purchase Order (PO).
4. Work order terhubung dengan permintaan barang dan PO.
5. Status pengadaan dapat dilihat dari work order.
6. Mekanik dan PIC dapat mengetahui jika pekerjaan tertunda karena menunggu barang.

Contoh status proses:

- Menunggu pengecekan gudang.
- Barang tersedia atau dialokasikan.
- Barang tidak tersedia.
- Menunggu permintaan pembelian.
- Proses PO atau menunggu persetujuan.
- Menunggu barang datang.
- Barang diterima dan diserahkan kepada mekanik.
- Pekerjaan dilanjutkan.
- Selesai.

## 10. Monitoring Pengadaan

Jika pengadaan tidak mendapatkan pembaruan status selama lebih dari **2 hari**, sistem harus:

- Menampilkan notifikasi pada area khusus.
- Menandai pengadaan sebagai perlu ditindaklanjuti.
- Mengirimkan notifikasi kepada PIC.
- Menampilkan usia status terakhir dan pihak yang harus melakukan pembaruan.
- Memungkinkan pimpinan melakukan *follow-up*.

Setiap pengadaan harus memiliki tanggal pengajuan, PIC, barang yang dibutuhkan, work order terkait, target selesai, status terakhir, waktu pembaruan terakhir, alasan keterlambatan, dan estimasi barang datang. Parameter dua hari sebaiknya dapat dikonfigurasi.

## 11. Deadline dan Reminder Pekerjaan

Setiap pekerjaan maintenance dan pengadaan harus memiliki target penyelesaian. Sistem memberikan notifikasi jika:

- Target selesai mendekati batas waktu atau sudah terlewat.
- Pekerjaan belum diperbarui.
- Pengadaan tidak diperbarui lebih dari dua hari.
- Material belum tersedia.
- Mekanik belum memperbarui progres.
- Work order belum memiliki dokumentasi.
- Work order selesai tetapi belum diverifikasi.

Pimpinan, termasuk Bu Widya, dapat melihat pekerjaan yang melewati deadline dan langsung melakukan tindak lanjut.

## 12. Preventive Maintenance dan Reminder Service

Sistem menyediakan reminder otomatis:

- H-3 sebelum jadwal service.
- H-1 sebelum jadwal service.
- Pada hari pelaksanaan service.
- Setelah jadwal terlewat jika service belum dilakukan.

Notifikasi memuat identitas, nama dan tipe aset, lokasi atau proyek, jadwal dan jenis service, kilometer/jam kerja, mekanik yang ditugaskan, kebutuhan material, dan status kesiapan unit.

Notifikasi dikirim kepada mekanik, PIC equipment, PIC proyek, serta atasan atau pimpinan jika jadwal terlewat. Dashboard juga menampilkan seluruh aset yang akan diservice pada hari tersebut.

## 13. Aplikasi Mobile dan Mode Offline

### Kemampuan Mobile

- Memindai QR code dan melihat identitas aset.
- Memperbarui status aset.
- Membuat laporan kerusakan atau job order mekanik.
- Memperbarui progres work order.
- Mengisi penyebab kerusakan dan tindakan perbaikan.
- Mengunggah foto dan dokumen.
- Melihat jadwal service dan menerima notifikasi.
- Melihat kebutuhan material.
- Mengisi lokasi atau koordinat.

### Mode Offline

- Penyimpanan data sementara secara lokal.
- Input pekerjaan, foto, dan pemindaian QR tanpa internet.
- Pembaruan work order secara offline.
- Sinkronisasi otomatis setelah koneksi tersedia.
- Penanda data yang belum tersinkronisasi.
- Pencegahan duplikasi ketika sinkronisasi dilakukan.

## 14. Kontrol Tim Lapangan

Sistem harus mencatat:

- Petugas atau mekanik yang mengerjakan.
- Waktu mulai dan selesai.
- Lokasi serta progres pengerjaan.
- Aktivitas dan material yang digunakan.
- Foto sebelum dan sesudah pekerjaan.
- Persetujuan atau verifikasi atasan.
- Catatan kendala dan kesesuaian pekerjaan dengan target.

Setiap unit harus memiliki laporan atau dokumentasi pekerjaan yang dapat ditelusuri.

## 15. Sistem Fuel dan Deteksi Kebocoran

Sistem fuel perlu memantau:

- Pengisian dan pemakaian bahan bakar.
- Konsumsi per unit, tipe unit, dan proyek.
- Perbandingan konsumsi aktual dengan standar.
- Penurunan bahan bakar yang tidak wajar.
- Indikasi kebocoran, kehilangan, atau penyalahgunaan.
- Hubungan konsumsi bahan bakar dengan jam kerja dan produktivitas.

Jika terdapat anomali, sistem memberikan warning kepada PIC terkait.

## 16. Analisis Biaya dan Pendapatan

Modul biaya perlu ditingkatkan agar setiap biaya dapat ditelusuri hingga sumbernya, meliputi:

- Biaya per unit, tipe unit, dan proyek.
- Biaya maintenance, suku cadang, pengadaan, bahan bakar, dan tenaga kerja.
- Biaya berdasarkan jenis kerusakan.
- Perbandingan biaya dengan pendapatan.
- Perbandingan antarunit, antartipe unit, dan antarproyek.
- Tren biaya dari waktu ke waktu.

Sistem harus dapat menjawab biaya apa saja yang dikeluarkan, kerusakan apa yang paling sering terjadi, unit mana yang membutuhkan biaya terbesar, serta apakah pendapatan unit masih lebih besar daripada biayanya.

## 17. Master Data dan Dokumen Aset

### Master Data Aset

- Kode, nama, kategori, merek, tipe, dan tahun aset.
- Nomor rangka, nomor mesin, dan nomor polisi.
- Proyek, lokasi, PIC, dan status.
- Data GPS dan jadwal service.
- Nilai serta foto aset.

### Dokumen Aset

- BPKB dan STNK.
- Faktur dan dokumen pembelian.
- Sertifikat dan dokumen perizinan.
- Polis asuransi.
- Dokumen uji kelayakan.
- Dokumen maintenance.
- Foto dan dokumentasi lainnya.

Sistem perlu memberikan reminder untuk dokumen yang akan kedaluwarsa.

## 18. Kategori Notifikasi

1. **Availability:** unit tidak aktif, tidak bergerak, atau PA di bawah 90%.
2. **Maintenance:** kerusakan baru, work order belum diperbarui, target terlewat, atau dokumentasi belum lengkap.
3. **Preventive Maintenance:** jadwal service H-3, H-1, jatuh tempo, atau terlambat.
4. **Pengadaan:** tidak ada pembaruan selama dua hari, PO belum diproses, atau barang terlambat.
5. **GPS:** GPS tidak aktif, data tidak masuk, unit di luar area, atau tidak bergerak terlalu lama.
6. **Fuel:** konsumsi tidak normal, penurunan fuel mendadak, atau indikasi kebocoran.
7. **Produktivitas:** unit terlalu lama standby, mengalami *overwork*, atau tidak mendapatkan pekerjaan.

## 19. Peran Pengguna

### Pimpinan

Melihat dashboard keseluruhan, PA, produktivitas, biaya, pendapatan, keterlambatan, serta mengambil keputusan terkait perbaikan atau penjualan unit.

### Tim Equipment

Memantau unit aktif dan tidak aktif, menentukan alasannya, melihat lokasi dan pergerakan, serta menindaklanjuti unit dengan PA rendah.

### Tim Proyek

Memantau unit berdasarkan proyek, memberikan informasi kondisi, dan memantau unit standby atau *overwork*.

### Mekanik

Menerima job order, memperbarui progres, mengisi penyebab dan tindakan perbaikan, mengunggah dokumentasi, dan menerima reminder service.

### Tim Gudang

Memeriksa ketersediaan, mengalokasikan barang, dan memperbarui status penyerahan barang.

### Tim Pengadaan

Memproses permintaan pembelian, memperbarui status PO, mengisi estimasi kedatangan, dan memberikan alasan keterlambatan.

### Tim Lapangan

Memindai QR code, mengubah status aset, melaporkan kerusakan, mengunggah dokumentasi, serta melakukan input secara online maupun offline.

## 20. Prioritas Pengembangan

### Prioritas 1 — Monitoring Aset

- Daftar seluruh aset dan status aktif/tidak aktif.
- Alasan unit tidak aktif.
- Filter berdasarkan proyek.
- Posisi, detail, dan pembaruan lokasi unit pada peta.
- Integrasi GPS dan API.

### Prioritas 2 — Maintenance

- Work order dan job order mekanik.
- Target selesai, reminder, dan notifikasi.
- Upload foto dan dokumen.
- Dropdown penyebab kerusakan dan tindakan perbaikan.
- Alur gudang sampai PO.

### Prioritas 3 — Availability dan KPI

- PA dan produktivitas per unit.
- Warning PA di bawah 90%.
- Analisis unit yang sering rusak atau tidak mendapatkan pekerjaan.

### Prioritas 4 — Mobile dan Offline

- Pemindaian QR code.
- Input tim lapangan dan pembaruan mekanik.
- Penyimpanan offline dan sinkronisasi data.

### Prioritas 5 — Analisis Biaya

- Biaya per unit, tipe, dan proyek.
- Rincian biaya maintenance.
- Perbandingan biaya dan pendapatan.
- Analisis kelayakan unit.

### Prioritas 6 — Fuel Monitoring

- Pencatatan pengisian dan analisis konsumsi.
- Warning konsumsi tidak normal.
- Deteksi indikasi kebocoran.

## 21. Rencana Trial dan Go-Live

Dengan asumsi trial dilakukan dua minggu sebelum *go-live*:

| Tahapan | Target |
|---|---|
| Penyelesaian fitur prioritas | Sebelum trial |
| Persiapan data aset, pengguna, GPS, dan proyek | Sebelum 18 Desember 2026 |
| Mulai trial | Sekitar 18 Desember 2026 |
| Evaluasi dan perbaikan hasil trial | 18–31 Desember 2026 |
| Go-live | 1 Januari 2027 |

> **Catatan:** Tanggal trial perlu dikonfirmasi kembali oleh seluruh pihak terkait.

## 22. Kriteria Keberhasilan Trial

- Seluruh aset dapat ditampilkan dan difilter berdasarkan proyek.
- Posisi serta detail unit dapat dilihat pada peta.
- Unit yang tidak bergerak dapat terdeteksi dan alasannya dapat dicatat.
- QR code aset dapat digunakan.
- Work order dapat dibuat dan diperbarui.
- Mekanik dapat menerima notifikasi.
- Reminder service H-3 dan H-1 berjalan.
- Foto dan dokumen dapat diunggah.
- Alur pengecekan gudang dan PO berjalan.
- Pengadaan tanpa pembaruan selama dua hari menghasilkan notifikasi.
- Target selesai yang diajukan tidak dapat diubah secara bebas.
- Input mobile dan sinkronisasi offline dapat digunakan.
- Dashboard pimpinan tampil baik pada desktop, iPad, dan mobile.

## 23. Tindak Lanjut

| No. | Tindak Lanjut | PIC | Target |
|---:|---|---|---|
| 1 | Memastikan seluruh aset masuk ke master data | Belum ditentukan | Sebelum trial |
| 2 | Mendata aset yang belum memiliki GPS | Tim Equipment | Sebelum trial |
| 3 | Menentukan API dan format integrasi GPS/Cartrack | Tim IT/Equipment | Sebelum trial |
| 4 | Menentukan parameter unit tidak bergerak | Tim Equipment/Proyek | Sebelum trial |
| 5 | Menentukan kategori penyebab kerusakan | Tim Maintenance | Sebelum trial |
| 6 | Menentukan kategori tindakan perbaikan | Tim Maintenance | Sebelum trial |
| 7 | Menentukan SLA dan target penyelesaian pekerjaan | Manajemen | Sebelum trial |
| 8 | Menentukan alur gudang sampai PO | Gudang/Pengadaan | Sebelum trial |
| 9 | Menentukan penerima setiap kategori notifikasi | Manajemen | Sebelum trial |
| 10 | Melengkapi dokumen dan foto setiap aset | PIC Aset | Bertahap |
| 11 | Menyiapkan mekanisme input offline | Tim IT | Sebelum/selama trial |
| 12 | Menyiapkan dashboard pimpinan | Tim IT | Sebelum trial |
| 13 | Melakukan trial dan mencatat temuan | Seluruh PIC | H-14 |
| 14 | Menyelesaikan perbaikan hasil trial | Tim IT | Sebelum go-live |
| 15 | Melakukan go-live sistem | Seluruh Tim | 1 Januari 2027 |

## 24. Kata Kunci

- QR Identitas
- Daftar Data Aset
- Tim Lapangan Input
- GPS dan API
- Availability dan KPI
- PA Setiap Unit
- Produktivitas Unit
- Deadline Pekerjaan
- Reminder Otomatis
- Reminder Jadwal Service
- Work Order dan Job Order Mekanik
- Gudang dan Purchase Order
- Lampiran Foto dan Dokumen
- Mobile dan Offline
- Fuel Monitoring dan Deteksi Kebocoran
- Dashboard Pimpinan
- Filter Proyek
- Tracking Unit
- Biaya dan Pendapatan
- Master Data Aset
- Dokumentasi Unit
- Cartrack
- Notifikasi dan Alarm
