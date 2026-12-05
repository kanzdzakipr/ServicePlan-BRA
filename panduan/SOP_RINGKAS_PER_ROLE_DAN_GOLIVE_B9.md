# SOP Ringkas per Role, Panduan Video Mekanik & Runbook Go-Live (B9)

**Proyek:** ServicePlan-BRA / FleetMonitor  
**Target Trial:** 18–31 Desember 2026 · **Target Go-Live:** 1 Januari 2027 · **Evaluasi:** 2–5 Januari 2027

---

## 1. SOP Ringkas 1 Halaman per Role

| Role | Rutinitas Harian / Utama | Menu & Tombol Utama | Kriteria Selesai |
|---|---|---|---|
| **Pimpinan / Direksi** | Pantau unit aktif/nonaktif, **PA < 90%**, pengadaan stagnan > 2 hari, dan Biaya vs Pendapatan. | Dashboard → *View Monitor* → **Laporan & Ekspor (B8)** | Keputusan *Repair / Overhaul / Sell* berbasis data aktual & unduh Rekap Pimpinan. |
| **Equipment / Planner** | Kelola Master Asset, cetak label QR, pantau GPS/Cartrack, jadwalkan PM & revisi target WO. | Master Asset → *Properties/Label QR* · Dashboard → *Peta GPS* · **Preventive Maintenance** | Daftar unit pilot rapi, jadwal PM tidak ganda, revisi target WO tercatat alasan. |
| **Tim Proyek** | Lakukan **rutinitas pagi** pencatatan status harian seluruh unit proyek & tutup *missing report*. | Dashboard → **Catat Status Harian** → **Evaluasi Warning** | 0 *missing report* sebelum cutoff pagi; warning *idle/overwork* terkonfirmasi PIC. |
| **Lapangan / Operator** | Scan label QR unit di HP, cek identitas/kondisi, lapor status aktif/rusak, catat P2H & BBM. | Scan QR (HP) → 3 Tombol Lapangan · Menu **Fuel / P2H** | Status unit dan foto kondisi lapangan masuk real-time. |
| **Mekanik** | Buka **Tugas Saya (Offline)** di HP, isi penyebab/tindakan standar, foto sebelum-selama-sesudah, sinkron saat ada sinyal. | Work Order → **Tugas Saya (Offline)** → **Sinkronkan Antrean** | Progres WO akurat, draf offline tersinkron tanpa duplikat, WO diverifikasi atasan. |
| **Gudang / Logistik** | Cek stok WO via **Alokasi Stok 2 Cabang**, proses reversal jika salah input, rekonsiliasi SKU/UOM cair. | Part & Logistik → **Monitoring Pengadaan & Alokasi WO (B5)** | Saldo stok cocok (`stock_before → stock_after`), item SPB tertaut ke master part. |
| **Pengadaan (Bu Widya)** | Pantau antrean **SLA > 2 Hari**, catat follow-up + ETA + alasan keterlambatan, terima PO & serah ke WO. | Part & Logistik → **Monitoring Pengadaan (B5)** → **Follow-Up** / **Terima & Serah** | Tidak ada pengadaan stagnan > 2 hari tanpa update; WO terbuka kembali saat barang datang. |
| **Finance / Keuangan** | Staging impor buku besar, validasi *control total*, sign-off commit, pantau Biaya vs Pendapatan. | Biaya → **Biaya vs Pendapatan & Staging Ledger (B7)** · **Ekspor Biaya (B8)** | `source_total = valid + exception`; angka layar = angka ekspor CSV. |
| **Administrator / IT** | Kelola akun/RBAC, jalankan backup/restore drill, pantau Trial & Go-Live Gate. | Settings/RBAC · Dashboard → **Trial & Go-Live (B9)** | 0 defect Critical/High terbuka; seluruh 8 pemilik proses menandatangani sign-off. |

---

## 2. Outline Skrip Video Panduan Mekanik (Durasi 3–5 Menit)

1. **00:00–00:45 · Login & Buka Tugas Saya:** Login lewat browser HP, buka menu *Work Order*, klik **Tugas Saya (Offline)**, dan tekan **Muat Ulang Paket** saat masih ada sinyal agar daftar WO dan unit/QR tersimpan lokal.
2. **00:45–02:15 · Kerja di Area Tanpa Sinyal (Mode Pesawat):** Aktifkan mode pesawat, pilih WO, isi status/progres, pilih *Penyebab* & *Tindakan* dari dropdown (+ *Lainnya* bila perlu), masukkan foto sebelum–selama–sesudah, lalu klik **Simpan ke Antrean Offline**. Tunjukkan indikator **Antrean Pending Offline** tetap ada walau browser di-refresh.
3. **02:15–03:30 · Sinkronisasi & Resolusi Konflik:** Matikan mode pesawat, klik **Sinkronkan Antrean**. Tunjukkan unggahan ganda tidak membuat data dobel, dan cara menyelesaikan banner konflik versi bila atasan/planner mengedit WO bersamaan.
4. **03:30–04:15 · Verifikasi & Penutupan WO:** Tunjukkan alur pengajuan penutupan dan verifikasi oleh atasan/supervisor hingga status `Closed`.

---

## 3. Runbook Deployment Final, Rollback & Pendampingan Pasca Go-Live

### A. Checklist Pra-Go-Live (31 Desember 2026)
1. Pastikan seluruh 3 alur wajib trial (`FLOW_1`, `FLOW_2`, `FLOW_3`) + `FLOW_4` berstatus **PASS** pada modal **Trial & Go-Live (B9)**.
2. Pastikan **0 defect Critical/High** berstatus `OPEN` dan seluruh 8 pemilik proses telah memberikan sign-off (`APPROVED`).
3. Jalankan backup penuh & restore drill:
   ```powershell
   powershell -ExecutionPolicy Bypass -File scripts/b9_backup_restore_drill.ps1
   ```
4. Jalankan uji regresi inti (`b5_warehouse_procurement_gate.php`, `b8_reports_exports_rbac_gate.php`, `b9_trial_e2e_readiness_gate.php`, `security_static.php`).
5. Sinkronisasi non-destruktif ke server target (`scripts/sync_to_laragon.ps1 -PreserveDatabase` untuk lokal; deploy berkas + migrasi aditif SQL untuk produksi Hostinger).

### B. Rencana Rollback (Jika Terjadi Insiden Kritis)
1. Aktifkan mode maintenance / hentikan akses tulis sementara.
2. Kembalikan kode aplikasi ke commit rilis sebelumnya (`git checkout <tag-stabil>`).
3. Restore database produksi dari file backup terakhir yang telah lulus verifikasi SHA-256 (`C:\laragon\backups\ServicePlan-BRA\b9-drill-*.sql` atau snapshot Hostinger).
4. Lakukan *smoke test* login, Dashboard, Master Asset, dan WO sebelum membuka kembali akses pengguna.

### C. Evaluasi & Pendampingan Pasca Go-Live (2–5 Januari 2027)
- **PIC Pendampingan:** Tim IT (teknis & DB), PIC Equipment (master unit & GPS), Planner (WO & PM), Bu Widya (pengadaan & laporan Dump Truck), dan Finance (buku besar).
- **Kanal Laporan Insiden:** Grup koordinasi operasional harian + pencatatan langsung di modal **Trial & Go-Live (B9)** dengan klasifikasi severity (`CRITICAL` respon < 2 jam, `HIGH` < 4 jam, `MEDIUM/LOW` dijadwalkan patch harian).
