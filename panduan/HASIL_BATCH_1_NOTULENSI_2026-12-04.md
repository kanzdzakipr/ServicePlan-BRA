# B1 — Identitas unit, label QR, dokumen, dan filter proyek

**Status 5 Desember 2026 · Implementasi awal terpasang di Laragon2 · UAT perangkat dan pilot masih terbuka**

## Cara uji di localhost

1. Login di `http://localhost/ServicePlan-BRA/`, buka **Master Asset**, lalu pilih aset `MG-00004`. Di halaman Properties, uji **Identitas**, **Detail & Dokumen**, dan **Lapor Status** dengan akun yang punya izin. Untuk uji baca, cukup buka form status lalu batalkan.
2. Pilih **Label QR** dan buka pratinjau cetak. Tautan memakai ID aset, sehingga nama/lambung dapat berubah tanpa mengganti tautan label. Untuk memindai dengan HP, buka aplikasi dari alamat yang bisa dijangkau HP terlebih dahulu, lalu buat label dari alamat tersebut. QR beralamat `localhost` hanya untuk mesin yang menjalankan server.
3. Buka tautan unit di jendela privat. Login lalu pastikan kembali ke unit yang dipindai. Uji juga akun dengan lokasi berbeda untuk memastikan detail unit dibatasi.
4. Pilih **WUR EW** pada filter header. Cocokkan unit di Dashboard, Monitoring/peta, Master Asset, dan WO. Di Riwayat Laporan, hasil proyek mengikuti relasi laporan ke aset yang terlihat dalam cakupan akun. Laporan tanpa relasi aset tersedia pada pilihan **Semua**.
5. Ekspor WO dan ledger **Biaya** sambil memilih proyek yang sama. Cek total dan identitas unit. Untuk dokumen, uji aset yang punya berkas aktual dan aset yang hanya punya catatan lokasi atau tanggal kedaluwarsa.

## Verifikasi teknis

- PHP dan JavaScript lulus pemeriksaan sintaks. QRCode.js dipasang lokal dengan lisensi MIT. Simulasi rendering QR dan pemilihan tautan setelah login lulus.
- Smoke Apache dengan akun QA Administrator dan Mekanik Senior lulus 15 pemeriksaan. Detail aset di luar lokasi Mekanik Senior mengembalikan HTTP 404. Akun QA dibersihkan.
- Acuan WUR EW saat pengujian mencatat 814 WO di ekspor, cocok dengan hasil SQL. Ledger Biaya dan CSV masing-masing menghasilkan 33 baris. Riwayat laporan proyek mengembalikan 18 laporan. Proyek yang tidak ada menghasilkan daftar kosong.
- Filter tahap ini memakai nama proyek master yang dinormalisasi karena belum ada ID proyek kanonik. Filter WO, peta, dan ledger menggunakan proyek aset saat ini. Rekonsiliasi proyek historis dan ekspor paket laporan final mengikuti batch lanjutan.
- PA membaca bulan berjalan dari API KPI. Periode tanpa penyebut jam tersedia ditampilkan sebagai data belum tersedia. Dokumen BPKB masih berupa catatan lokasi fisik bila tersedia. Histori unit yang sudah ada tetap dapat dibuka, dan integrasi lintas biaya/BBM dilengkapi di B7.

**Gate yang tersisa** · Scan dan cetak fisik dari HP, persetujuan daftar unit pilot, uji perangkat serta dokumen sampel bersama Equipment dan tim Proyek. Kontrak ID proyek kanonik dan penyaringan periode lintas modul masih terbuka.
