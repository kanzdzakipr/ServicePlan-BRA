# Notulensi Rapat — Pembahasan Monitoring Availability, Maintenance & Pengadaan Aset

**Hari/Tanggal:** Sabtu, 5 Desember 2026 *(sesuaikan jika berbeda)*  
**Topik:** Evaluasi Rutinitas Monitoring Aset, KPI Availability, Alur Maintenance/WO, dan Follow-Up Pengadaan  
**Pihak yang Disebutkan:** Tim PIC Equipment, Mas Cahya (Proyek), Bu Widya (Procurement/Manajemen)

---

## 1. Ringkasan Pembahasan Utama

### A. Rutinitas Pagi & Monitoring Status Aset Harian
- Diperlukan daftar menyeluruh seluruh aset beserta status harian (**Aktif** vs. **Tidak Aktif**).
- Fokus utama **Tim PIC Equipment** adalah memantau indikasi aset yang tidak aktif—terutama unit di lokasi proyek/lapangan yang jauh—dan memastikan setiap ketidaktifan memiliki **alasan (*reason*) yang jelas**.
- Aset yang tidak aktif akibat kerusakan harus masuk ke daftar *maintenance* lengkap dengan kebutuhan perbaikan/suku cadangnya, dan seluruh informasinya wajib tercatat setiap hari.

### B. Integrasi GPS & Deteksi Dini Unit Tidak Bergerak
- Seluruh aset diharapkan **wajib memiliki GPS** (aset yang belum memiliki GPS agar segera dipasangi/dilengkapi datanya) dan terintegrasi melalui **API**.
- Unit yang tidak bergerak dalam jangka waktu tertentu dijadikan indikator awal ketidaktifan agar tim tidak lagi sepenuhnya bergantung pada laporan manual dari lapangan.
- **Masukan Mas Cahya (Proyek):** Diperlukan sistem peringatan (*warning*) otomatis jika alat tidak bergerak dalam waktu lama, sehingga dapat dibedakan secara jelas antara kondisi **Standby** dan **Overwork**.

### C. Evaluasi Physical Availability (PA) & Produktivitas Aset
- Setiap aset harus menampilkan metrik **Physical Availability (PA)** dan **produktivitas**.
- **Batas Evaluasi (< 90%):** Jika PA/produktivitas aset berada di bawah 90%, manajemen perlu mengevaluasi penyebabnya (apakah sering rusak atau tidak mendapatkan *job*) sebagai dasar pengambilan keputusan strategis: **diperbaiki total (*overhaul*) atau dijual**.

### D. Kontrol Pengadaan & Target Penyelesaian Maintenance
- **SLA Pengadaan (2 Hari):** Jika proses pengadaan tidak memiliki pembaruan (*update*) selama **2 hari**, harus segera dilakukan *follow-up*.
- **Target Selesai (*Deadline*):** Setiap kerusakan/*maintenance* wajib diberikan target waktu selesai. Apabila sudah melewati *deadline* namun belum ada *update* (baik status perbaikan maupun kedatangan barang), **Bu Widya** dapat langsung menindaklanjuti/mengonfirmasi ke pihak terkait.

---

## 2. Kendala / Komplikasi Saat Ini

1. **Ketergantungan Pelaporan Manual:** Ketika unit rusak atau tidak aktif di lapangan, sering kali tidak ada laporan sehingga tim equipment harus mencari tahu secara manual.
2. **Keterbatasan Sinyal GPS (Cartrack):** Pelacakan via Cartrack terkendala sinyal ketika aset beroperasi di area pedalaman.

---

## 3. Kebutuhan Fitur Sistem (Desktop & Lapangan)

1. **Versi Desktop:** Monitoring daftar seluruh aset aktif/tidak aktif harian, alasan ketidaktifan, daftar *maintenance*, KPI PA/produktivitas, serta eskalasi keterlambatan pengadaan dan perbaikan.
2. **Versi Lapangan (Sederhana):** Antarmuka ringkas dengan **3 tombol utama**.
3. **Barcode per Aset:** Pembuatan *barcode* untuk setiap aset untuk menampilkan identitas/detail dasar aset secara cepat dan memudahkan perubahan status unit di lapangan.
4. **Master Data Dokumen Aset:** Penyimpanan kelengkapan dokumen legal dan master aset seperti **BPKB** dan dokumen pendukung lainnya.
5. **Work Order (WO):**
   - Wajib mendukung **upload foto** dokumentasi kerusakan/pekerjaan.
   - Penetapan **target waktu selesai** (*deadline*) pada setiap kasus perbaikan.
   - **Penguncian (*lock*) target waktu selesai** agar tidak dapat diubah kembali setelah diajukan.
6. **Preventive Maintenance (PM):** Pengingat (*reminder*) otomatis untuk jadwal perawatan berkala.

---

## 4. Daftar Tindak Lanjut (*Action Items*)

| No | Area | Kebutuhan / Tindak Lanjut | PIC / Pihak Terkait |
|---|---|---|---|
| 1 | **Monitoring Harian (Desktop)** | Daftar status aset aktif & tidak aktif harian, wajib isi alasan ketidaktifan, dan terhubung ke daftar *maintenance* + kebutuhan perbaikan. | Tim IT & PIC Equipment |
| 2 | **GPS & API Integration** | Inventarisasi aset tanpa GPS untuk pemasangan, integrasi API GPS, serta evaluasi solusi kendala sinyal Cartrack di area pedalaman. | PIC Equipment & Proyek |
| 3 | **Alert Idle / Overwork** | Fitur *warning* otomatis apabila unit tidak bergerak dalam durasi lama, serta deteksi status **Standby** vs. **Overwork**. | Tim IT & Proyek (Mas Cahya) |
| 4 | **Dashboard KPI Aset** | Monitoring *Physical Availability* & produktivitas per aset dengan penanda khusus unit **< 90%** sebagai dasar keputusan perbaikan total vs. jual. | Manajemen & PIC Equipment |
| 5 | **Akses Lapangan & Barcode** | Antarmuka lapangan sederhana (**3 tombol utama**) + **Barcode per aset** untuk identifikasi cepat detail aset dan pembaruan status unit. | Tim IT & Tim Lapangan |
| 6 | **Master Data Dokumen** | Modul penyimpanan dokumen legal & master aset (seperti **BPKB** dan dokumen pendukung lainnya). | Admin Aset & Tim IT |
| 7 | **Work Order (WO)** | Wajib fitur **upload foto**, penetapan **target waktu selesai**, serta **penguncian (*lock*) target selesai** agar tidak dapat diubah setelah diajukan. | Tim IT & PIC Equipment |
| 8 | **Preventive Maintenance** | Pengingat (*reminder*) otomatis untuk jadwal perawatan berkala (*preventive maintenance*). | Tim IT & PIC Equipment |
| 9 | **SLA & Eskalasi Pengadaan** | Notifikasi *follow-up* otomatis jika pengadaan tidak ada *update* selama **2 hari** dan penanda keterlambatan *deadline* untuk monitoring **Bu Widya**. | Tim IT & Procurement (Bu Widya) |
