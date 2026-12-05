# Implementation Plan ServicePlan-BRA

**Disusun 5 Desember 2026 · Trial siap H-14 · Target go-live 1 Januari 2027**

Rencana ini mencakup 20 paket pekerjaan dari gambar dan kebutuhan dalam [Notulensi Rapat 4 Desember 2026](NOTULENSI_RAPAT_2026-12-04.md). [Asesmen sebelumnya](material/ASESMEN_STATUS_IMPLEMENTASI_NOTULENSI_2026-12-04.md) dan [rencana penuntasan sebelumnya](material/BATCH_IMPLEMENTATION_PLAN_PENUNTASAN_NOTULENSI_2026-12-04.md) menjadi referensi untuk pekerjaan yang sudah punya fondasi, khususnya WO, PM, pengadaan, ekspor, dan Keuangan. Nomor paket pada dokumen ini mengikuti kedua gambar. Batch adalah urutan implementasi dan verifikasi yang diusulkan.

## 1. Baseline dan target

- Acuan kode audit Laragon2 adalah commit `90650e7`. Salinan dump 4 Desember sudah tersedia di `serviceplan_bra_20261204` dengan 437 aset, 1.247 WO, 1.681 parts, dan 26 penanda migrasi.
- Aplikasi lokal masih menunjuk database lama. Rekonsiliasi menemukan 13 laporan yang hanya ada di database lama, termasuk tiga laporan final, dengan relasi stok, WO, SPB, PO, dan audit. Akun `martin_planner` memakai ID yang sama dengan akun planner berbeda di baseline baru. Pemetaan identitas, kredensial lokal, dan rekonsiliasi relasi menjadi gate B0 sebelum pengalihan database aktif.
- Pakai fondasi aplikasi yang sudah tersedia, lalu klasifikasikan setiap paket sebagai **Perlu implementasi**, **Perlu verifikasi**, **Lulus UAT**, atau **Menunggu keputusan** berdasarkan bukti per skenario. Status pada asesmen sebelumnya adalah catatan historis.
- Siapkan staging dan data pilot pada 18 Desember. Notulensi menyebut trial sekitar 18 Desember, sementara matriks gambar menyebut 19–31 Desember. Usulan jadwal memakai **18 Desember untuk kesiapan dan smoke test**, **19–31 Desember untuk trial formal, perbaikan, dan retest**, serta **1 Januari 2027 untuk go-live jika gate lulus**. Pemilik proses perlu menetapkan tanggal mulai trial.

## 2. Urutan batch dan pekerjaan paralel

| Batch | Paket dari gambar | Dependensi integrasi | Target kerja yang diusulkan |
|---|---|---|---|
| **B0 · Baseline dan master data** | 1 | Akses data dan pemilik master | 5–9 Des |
| **B1 · Identitas unit dan filter proyek** | 2, 3 awal, 5 | ID aset dan proyek dari B0 | 8–13 Des |
| **B2 · GPS, Cartrack, dan peta** | 7 → 6 | Mapping unit B0 dan filter B1 | 8–17 Des |
| **B3 · Status harian, warning, dan dashboard pimpinan** | 8 → 9, 4 | Status dari B0/B3, filter B1, peta dan GPS B2. Rekonsiliasi PA dengan B4 | 9–18 Des untuk pilot |
| **B4 · WO/JO, PM, dan mekanik mobile** | 10 → 11, prasyarat 14 | ID aset B0 dan kontrak perubahan WO | 8–18 Des untuk pilot |
| **B5 · Gudang dan pengadaan** | 12 → 13 | Kontrak WO B4 dan master barang yang direkonsiliasi | 10–18 Des untuk pilot |
| **B6 · Notifikasi dan deadline** | 14 | Event dari B3, B4, B5 dan GPS B2 | 10–18 Des untuk pilot |
| **B7 · Biaya, pendapatan, BBM, dan histori unit** | 15, 16, 3 akhir | B0, B4, B5. GPS B2 bila analisis BBM memakai aktivitas telematika | 10–18 Des untuk sampel, validasi selama trial |
| **B8 · Laporan, ekspor, akses, dan perangkat** | 17, 18 | Hasil B1–B7 per dataset atau modul | 12–18 Des untuk sampel, final selama trial |
| **B9 · Trial, perbaikan, dan go-live** | 19 → 20 | Modul yang siap untuk trial. Paket 17, 18, 19 lulus sebelum go-live | 18 Des kesiapan, 19–31 Des trial, 1 Jan go-live bersyarat |

**Jalur penentu kesiapan trial** berangkat dari master data yang sama, lalu berjalan melalui dua alur utama. Alur lapangan menghubungkan status harian, GPS, peta, dan View Monitor. Alur maintenance menghubungkan WO, gudang, pengadaan, serta reminder. Keduanya bertemu pada uji per role dan perangkat.

**Yang bisa dimulai sambil menunggu data final** meliputi UI peta dengan koordinat QA, autentikasi dan kontrak payload Cartrack dengan fixture, layout View Monitor, template ekspor, konfigurasi role, serta antrean offline setelah kontrak WO disepakati. Integrasi ke staging memakai hasil batch hulu yang sudah diverifikasi. Cakupan rilis untuk modul yang belum lulus ditentukan bersama pemilik proses pada B9.

## 3. Cakupan dan kriteria penerimaan

### B0. Baseline dan finalisasi master data

- Buat manifest file, checksum, periode, kunci pencocokan, serta jumlah sumber, hasil, dan exception. Rekonsiliasi database sebelum/sesudah penggabungan. Gunakan kunci bisnis dan pertahankan relasi serta audit. Tinjau variasi kode/lambung, proyek, lokasi, PIC, status, GPS, unit duplikat/terjual, dan ID yang dipakai transaksi lama. Bekukan ID master untuk pilot.
- **Gate** — Backup diuji restore. Setiap aset pilot punya ID stabil, proyek, lokasi, status, dan PIC yang disetujui atau exception tercatat. Laporan, anak laporan, akun dan akses lokal yang disepakati tervalidasi di staging sebelum pengalihan. Ulang migrasi identik menghasilkan nol duplikasi.
- **Validasi** — IT/DB, Equipment, PIC Aset, dan pemilik data terkait.

### B1. QR, dokumen, dan filter proyek

- Buat QR dan label cetak dengan tautan identitas stabil. Detail mobile menampilkan proyek, status, PA, PM berikutnya, serta tiga aksi lapangan dari notulensi: identitas, detail/kondisi, dan lapor status. Lengkapi register foto dan dokumen BPKB, STNK, KIR, SILO, manual dan dokumen lain, beserta metadata kedaluwarsa.
- Tetapkan satu kontrak filter `project_id` dan periode untuk dashboard, peta, aset, WO, biaya, laporan, dan ekspor. Lokasi izin dan proyek pilihan dihitung sesuai scope akun di server.
- **Gate** — QR sampel bisa dicetak dan dipindai di HP, hak buka dokumen konsisten, dan dataset pilot memakai subset proyek yang sama pada UI/API/ekspor. Tautan QR lama tetap dapat membuka identitas setelah perubahan nomor lambung.
- **Validasi** — Equipment, Proyek, PIC Aset, dan IT.

### B2. Cartrack, posisi unit, dan peta

- Integrasikan data GPS sesuai kontrak vendor: pemetaan device/unit, posisi, waktu kejadian dan waktu diterima, histori perjalanan, deduplikasi, retry, dan pembacaan posisi terakhir saat koneksi putus. Tambahkan marker status, detail unit, waktu pergerakan terakhir, pemisahan GPS basi/hilang sinyal, serta daftar follow-up aset tanpa GPS.
- **Gate** — Sampel device pilot menampilkan posisi aktual dan histori yang cocok dengan sumber. Event duplikat, terlambat, atau luar urutan tidak menggeser posisi terbaru secara keliru. Data basi, unit tanpa GPS, dan posisi manual punya label sumber/waktu yang berbeda. Cache histori dan pemulihan sesudah putus koneksi teruji.
- **Validasi** — IT/Equipment dengan akses vendor dan tim Proyek.

### B3. Status harian, warning, dan View Monitor

- Catat status harian dan alasan nonaktif, termasuk no-job, standby, breakdown, maintenance, dan menunggu part. Buat daftar missing report, rekap pagi per proyek, serta antrian tindak lanjut. Gabungkan dengan GPS untuk warning no-movement, standby lama, dan overwork/overtime. PIC dapat mengonfirmasi alasan dan menutup warning dengan jejak perubahan.
- View Monitor menampilkan unit aktif/nonaktif, lokasi, produktivitas, PA dan unit **di bawah 90%**, maintenance/pengadaan terlambat, serta biaya-pendapatan setelah B7. Setiap angka dapat ditelusuri ke sumber, periode dan unit. Tampilkan status data kosong atau basi secara eksplisit.
- **Gate** — Dataset contoh mencakup laporan hilang, standby terencana, breakdown, GPS hilang sinyal, overwork, serta PA 89,9% dan 90%. Rekap, daftar unit, dan drill-down cocok. Pemilik proses menyetujui rumus dan penyebut PA, perlakuan downtime beririsan, serta jam efektif produktivitas.
- **Validasi** — Equipment, Proyek, Planner, dan Pimpinan.

### B4. WO/JO, PM, dan mekanik mobile/offline

- Kunci target selesai saat WO diajukan. Perubahan melalui alur berwenang dengan alasan, aktor, waktu dan nilai sebelum/sesudah. Lengkapi multi-mekanik dan lead, dropdown penyebab/tindakan plus Lainnya, progres, waktu kerja, foto sebelum–selama–sesudah, rekap harian, serta verifikasi atasan. Pilotkan forecast PM, penyesuaian standby, jadwal berikut, dan hubungan realisasi dengan JO/WO memakai fitur yang sudah ada.
- Buat **Tugas Saya** di HP, draf offline dan antrean foto/status dengan kunci idempoten dan versi server. Data unit/QR yang tersedia untuk pemakaian offline berasal dari paket yang sudah dimuat pada perangkat. Uji antrean pending, replay, konflik edit, dan izin saat sinkronisasi.
- **Gate** — Satu WO pilot memakai dua mekanik dan lead, target terkunci setelah diajukan, revisi target dan penutupan terverifikasi. Input offline bertahan setelah aplikasi dibuka ulang, unggahan berulang terhitung satu kali, dan konflik ditampilkan untuk diselesaikan. Jadwal PM pilot dapat ditelusuri ke realisasi dan WO/JO.
- **Validasi** — Maintenance, Planner, mekanik, dan atasan.

### B5. Gudang, transaksi stok, dan monitoring pengadaan

- Uji dua cabang WO: stok tersedia melalui alokasi/pengeluaran, dan stok kurang melalui SPB → PO → penerimaan → penyerahan → WO dapat dilanjutkan. Rekonsiliasi part number, duplikat, part tanpa nomor dan UOM sebelum pemenuhan. Tampilkan PIC, status, umur status, target, ETA, alasan keterlambatan, dan daftar follow-up untuk pengadaan tanpa update lebih dari dua hari.
- **Gate** — Satu transaksi pilot per cabang dengan detail item, saldo awal/akhir, ketersediaan parsial, jejak dokumen, serta fase reversal yang relevan. Pembaruan status mengatur ulang umur follow-up dan WO terbuka kembali sesuai aturan setelah barang terpenuhi.
- **Validasi** — Gudang, Pengadaan, Maintenance, dan approver.

### B6. Notifikasi, reminder, dan eskalasi

- Gunakan event dari batch hulu untuk kategori availability, maintenance, PM, pengadaan, GPS, fuel dan produktivitas. Terapkan reminder service H-3, H-1, H, dan lewat jadwal. Tangani target WO terlewat, dokumentasi/verification tertunda, pengadaan stagnan, serta dokumen aset mendekati kedaluwarsa. Tetapkan penerima, scope, channel dan jenjang eskalasi.
- **Gate** — Uji waktu menggunakan jam terkontrol. Scheduler berulang menghasilkan satu notifikasi per kejadian, penerima dan jendela. Penerima berwenang bisa membuka objek tujuan. Notifikasi selesai/ditutup mengikuti kondisi sumber. Push mobile dan alarm kritis masuk pilot jika kanal disepakati dan tersedia.
- **Validasi** — IT, Pimpinan, Equipment dan PIC tiap kategori.

### B7. Biaya, pendapatan, BBM, dan histori unit

- Telusurkan biaya maintenance/part/fuel/tenaga kerja ke WO atau transaksi sumber dan pendapatan ke unit/proyek/periode. Uji biaya versus pendapatan dengan kontrol nilai, kategori, tanggal dan reversal. Impor ledger lewat staging plus daftar exception dan sign-off Keuangan.
- Validasi fuel log, satuan, meter/jam, baseline konsumsi per kelas unit dan anomali. Catat indikasi kebocoran sebagai temuan yang perlu investigasi, lalu simpan hasil pemeriksaan PIC. Fuel log manual dapat dipilotkan sambil menunggu data GPS/Cartrack.
- Lengkapi histori QR/detail unit dengan pergerakan, WO, PM, biaya, BBM, dan dokumen berdasarkan izin masing-masing.
- **Gate** — Total sandbox/release cocok dengan total sumber plus exception. Satu kasus normal dan satu anomali BBM dapat ditelusuri sampai investigasi. Panel biaya, pendapatan, dan histori memakai transaksi database dan menghormati izin Finance/valuasi.
- **Validasi** — Keuangan, Equipment, Fuel PIC, dan Maintenance.

### B8. Laporan, ekspor, role, dan tampilan

- Finalisasi laporan per unit dan rekap pimpinan. Validasi format XLSX Update Dump Truck bersama pemilik laporan. Gunakan filter dan query yang konsisten pada layar, API dan ekspor. Terapkan matriks akses untuk pimpinan, equipment, proyek, lapangan, mekanik, gudang, pengadaan, finance, dan admin.
- **Gate** — Satu set filter bersama menghasilkan baris dan total yang cocok pada layar/ekspor, termasuk PA, rekap WO dan biaya. Role di luar scope ditolak di API dan ekspor. Alur penting lulus pada desktop, iPad, serta HP portrait/landscape.
- **Validasi** — Pimpinan, pemilik laporan, Finance, IT, dan perwakilan pengguna.

### B9. Trial, retest, dan go-live

- Jalankan trial lintas divisi dengan pilot mekanik dan transaksi pilot terkontrol. Rekam proyek/role, ID unit/WO/SPB/PO, perangkat, kondisi koneksi, versi, hasil, severity, PIC, dan retest. Validasi tiga alur minimum: QR → status harian → warning → View Monitor, WO/JO → foto/offline → verifikasi, serta WO → gudang/pengadaan → biaya/rekap. Tambahkan inspeksi warning GPS/BBM dan reminder PM pada pilot.
- Siapkan migrasi final, backup/restore drill, SOP per role, video mekanik, pelatihan, deployment, smoke test, rencana rollback, PIC pendampingan, serta kanal laporan insiden. Lakukan keputusan rilis 31 Desember atau setelah sign-off terkumpul.
- **Gate** — Paket 17, 18, 19 lulus pada kandidat rilis. Pemilik proses menandatangani hasil trial, temuan kritis/tinggi terkait data, akses, atau transaksi inti sudah ditutup, dan hasil restore serta rekonsiliasi terdokumentasi. Jika gate gagal, putuskan penundaan atau rilis terbatas dengan cakupan yang disepakati.
- **Validasi** — Pimpinan, semua PIC proses, dan IT/operasional.

## 4. Keputusan sebelum menutup batch

| Keputusan | Pemilik usulan | Diperlukan untuk |
|---|---|---|
| Aturan identitas unit/proyek, PIC, unit terjual, ID akun planner, dan benturan data lokal | Equipment, pemilik data, IT | B0–B1 |
| Akses dan kontrak Cartrack, sampel device, frekuensi posisi, waktu dianggap basi | IT dan Equipment | B2–B3 |
| Ambang no-movement/standby/overwork, cutoff rekap pagi, formula PA dan produktivitas | Equipment, Proyek, dan Pimpinan | B3–B6 |
| Target dan otorisasi revisi WO, daftar penyebab/tindakan, lead/regu, interval PM | Maintenance, Planner, dan Manajemen | B4–B6 |
| Alokasi/pengeluaran, partial receipt, UOM, aturan dua hari termasuk hari kalender/kerja | Gudang dan Pengadaan | B5–B6 |
| Penerima/channel reminder, baseline BBM, kontrol ledger dan format Update Dump Truck | Manajemen, Fuel PIC, Finance, dan pemilik laporan | B6–B8 |
| Tanggal trial, site pilot, pemberi sign-off dan cakupan rilis | Pimpinan dan seluruh PIC | B9 |

## 5. Bukti yang disimpan per batch

Catat versi kode/schema dan manifest migrasi, skenario otomatis dan hasilnya, query rekonsiliasi, bukti browser/perangkat, serta sign-off pemilik proses. Sertakan uji role/lokasi, refresh/login ulang, retry atau konflik offline, dan reversal untuk alur yang relevan. Setiap modul siap trial setelah gate batch-nya tercapai. Saat trial berjalan, tim lain bisa melanjutkan batch yang dependensinya sudah tersedia.
