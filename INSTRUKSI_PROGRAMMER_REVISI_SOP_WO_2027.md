# Panduan Teknis Programmer Website: Implementasi Revisi SOP, Format Dokumen, Logo & Personil Baru (Efektif 1 Januari 2027)

**Sumber Acuan:** `049 Surat Pemberitahuan penngunaan Dokument di tahun 2027 revisi logo & tambahan personil baru.pdf` (No. Surat: `DA.049 / EQP-BRA / XII / 2026`)  
**Target Efektif Berlaku Penuh:** **1 Januari 2027** (Masa penyesuaian & deployment: sisa bulan Desember 2026)  
**Cakupan Sistem:** Aplikasi Web Monitoring & Manajemen Aset `ServicePlan-BRA`

---

## 1. Ringkasan Eksekutif Perubahan dari Dokumen PDF

Surat pemberitahuan dan 15 halaman lampiran SOP/Formulir menetapkan standar baru operasional Divisi Asset & Equipment (khususnya unit **Hino 500 FM 280 JD Euro 4** dan **Alat-Alat Berat / A2B** di area operasi migas/PHR). Perubahan utama yang berdampak langsung pada website meliputi:

1. **Revisi Logo & Kop Dokumen Cetak:**
   - Dokumen Revisi 01 menggunakan **dual-logo header**: Logo **Equipment Departement** (*Performance Without Limits*) di sisi kiri dan Logo **PT Bina Rekayasa Anugrah** di sisi kanan.
   - Dokumen juga mencantumkan nomor dokumen, nomor revisi (`Revisi : 01`), tanggal terbit, dan keterangan distribusi 3 rangkap (**Putih**: Arsip Workshop, **Merah**: Adm WS & Planner, **Kuning**: Gudang/Logistik).
2. **Tambahan & Penyesuaian Personil / Pejabat Pengesahan:**
   - Masuknya personil baru **Samsul Bahri** sebagai **Adm WS & Planner** (penyusun, penerbit WO, dan penerima laporan harian).
   - Pemisahan tegas pengawas/verifikator menjadi **Dany Agung (HE DT)** dan **Dheny Meilisna PS (HE A2B)**.
   - Penyesuaian nama/jabatan **Guswan Erizal (Logistik)** (sebelumnya di beberapa bagian tertulis `guswan_arizal`) dan **Widya Apriani S.T,M.T (GM Asset Management)**.
   - Tambahan role/pelaksana spesifik: **Mekanik PM Service** (contoh di form: Daniel Sitepu), **Mekanik RG**, **Welder / Fabricator**, **HSE Officer**, dan **Operator / Driver** (serah terima P2H ulang).
3. **Pemisahan & Penomoran Standar Work Order (WO / JO) & Formulir Baru:**
   - Pemisahan **WO Mekanik** (`/WO-MECH-E4/BRA/...` atau `.../JO-PM SERVICE/BRA/MM/YYYY`) dengan **WO Welding** (`/JO-WELDING/BRA/...`) untuk pekerjaan panas (*Hot Work*).
   - Penambahan formulir terstruktur baru:
     - **LPM Hino** (`LPM-HINO/FM280JD/...`) — Laporan Pelaksanaan PM Service pasca-garansi (40.000 km+).
     - **Checklist Common Rail Euro 4** (`CHK-CR/FM280JD/...`) — termasuk input nilai koreksi injektor 6 silinder (`mm³/st`).
     - **Laporan Re-Greasing Mekanik RG** (`.../FRM-RG/BRA/...`) — 40 nipple, grease EP2 NLGI 2, interval 5.000 km/mingguan.
     - **Laporan Pekerjaan Harian Mekanik / Activity Log** (`FRM-LHM/BRA/12/2026`) — wajib rekap harian maksimal 30 menit sebelum pulang.
4. **Pengetatan Kontrol K3, Bukti Foto, & Status Akhir Unit:**
   - Wajib checklist K3 sebelum tutup WO: **Wheel Chock (2 buah)**, **LOTO**, **Body Prop** (saat bak/hoist terangkat), **kebersihan sisa B3**, dan untuk *Hot Work* wajib **lepas terminal aki (+/-) & konektor ECU/ECM** + APAR siaga + PTW.
   - Wajib **minimal 2 foto (sebelum & sesudah)** pada WO/Re-Greasing/LHM, dan **3 foto wajib Timestamp & GPS** pada LPM Hino.
   - Status akhir unit diseragamkan: **RFU (Ready for Use)**, **WP (Waiting Parts)**, dan **BD (Breakdown — dilarang hauling)**, serta mekanisme **Backlog (BL)** untuk temuan non-kritis.

---

## 2. Daftar Tugas Programmer Website (Action Plan)

Berikut instruksi teknis yang harus dikerjakan oleh tim programmer pada codebase `ServicePlan-BRA`:

### Tugas 1: Update Aset Logo & Template Header Cetak (Print / PDF / Export)
**Target File:** `assets/`, `dashboard.html`, `dashboard.view.php`, `index.html`, `api/work_order_document.php`, `api/spb_print.php`, `api/asset_movement_document.php`, dan seluruh modul export/cetak dokumen.

- [ ] **Tambahkan aset logo baru** dari PDF ke folder `assets/`:
  - Simpan logo kiri atas (*Equipment Departement - Performance Without Limits*) sebagai `assets/logo-equipment-departement.png`.
  - Pastikan logo kanan atas tetap menggunakan `assets/logo-pt-bina-rekayasa-anugrah.png`.
- [ ] **Perbarui header pada seluruh halaman cetak HTML/PDF** (termasuk `api/work_order_document.php` dan modul cetak di `api/reports.php`):
  - Pasang **layout 2 kolom logo** (kiri: `logo-equipment-departement.png`, kanan: `logo-pt-bina-rekayasa-anugrah.png`) dengan judul dokumen di tengah.
  - Tambahkan metadata dokumen standar di header/footer cetak: `No. Dokumen`, `Revisi : 01`, `Tanggal Terbit`, dan keterangan distribusi (`Putih: Workshop/Arsip • Merah: Adm WS & Planner • Kuning: Gudang/Logistik`).

---

### Tugas 2: Update Master Data User, Role & Matriks Pengesahan (Personil Baru)
**Target File:** `scripts/schema.sql`, `scripts/u646470441_ServicePlanBRA.sql` (via migrasi), `api/users.php`, `api/people_kpi.php`, `core/FinanceDualBasisService.php`, `dashboard.view.php`.

- [ ] **Tambahkan akun user & role baru di database (`users` & `user_roles`):**
  1. **Samsul Bahri** — Jabatan/Role: `Adm WS & Planner` (akses: terbitkan WO/JO, terima & verifikasi laporan harian mekanik/RG, kelola jadwal PM & backlog).
  2. **Dheny Meilisna PS** — Jabatan/Role: `HE A2B` (Head of Equipment A2B, verifikator/QC unit Alat Berat).
  3. **Welder / Fabricator**, **Mekanik RG**, dan **HSE Officer** — pastikan tersedia di master role atau kategori pelaksana/verifikator.
- [ ] **Perbaiki & sinkronkan data personil eksisting yang sudah ada di codebase:**
  - **Dany Agung**: Pastikan label jabatannya di `api/people_kpi.php` (baris 203 & 269) dan tampilan UI diubah dari `Head of Equipment` umum menjadi **`HE DT` (Head of Equipment Dump Truck)** agar tidak bentrok dengan `HE A2B` (Dheny Meilisna PS).
  - **Guswan Erizal**: Perbaiki ejaan username/nama di database & seed (di `scripts/schema.sql` tercatat `guswan_arizal`) menjadi **Guswan Erizal** dengan jabatan **Logistik**.
  - **Widya Apriani S.T,M.T**: Perbarui nama lengkap beserta gelar dan jabatan menjadi **GM Asset Management**.
- [ ] **Terapkan blok tanda tangan (Sign-off Matrix) 5–6 kolom pada dokumen cetak:**
  - **WO PM / WO Welding:** `Diterbitkan Oleh (Samsul Bahri - Planner)` → `Dikerjakan Oleh (Mekanik / Welder)` → `Diperiksa & Dimonitor Oleh (Dany Agung - HE DT & Dheny Meilisna PS - HE A2B)` → `Mengetahui/Disetujui (Widya Apriani S.T,M.T - GM Asset Management)` → `Diterima Kembali (Operator / Driver)`.
  - **Laporan Harian & Re-Greasing:** Tambahkan kolom `Verifikasi Pemakaian Parts (Guswan Erizal - Logistik)`.
  - **SOP/Dokumen K3 & Fabrikasi:** Tambahkan kolom `Verifikasi K3 (HSE Officer)`.

---

### Tugas 3: Penyesuaian Modul Work Order (`api/work_orders.php`, `api/work_order_document.php`, UI Form WO)
**Target File:** `api/work_orders.php`, `api/work_order_document.php`, `dashboard.html`, `dashboard.view.php`.

- [ ] **Dukung Kategori & Penomoran WO/JO Standar Baru:**
  - Tambahkan pilihan tipe dokumen/WO:
    - **WO Mekanik Preventive (`JO-PM SERVICE`)** — format nomor: `<urutan>/JO-PM SERVICE/BRA/<bulan>/<tahun>` (atau `/WO-MECH-E4/BRA/...`).
    - **WO / JO Welding (`JO-WELDING`)** — format nomor: `<urutan>/JO-WELDING/BRA/<bulan>/<tahun>` (wajib dipisah jika ada pekerjaan las bak/chassis/sub-chassis).
  - Tambahkan field **No. Ref. PTW (Permit to Work)** (Cold Work PTW / Hot Work PTW) dan **No. MR / GI Gudang**.
- [ ] **Tambahkan Pencatatan Jam Kerja & Man-Hour Presisi:**
  - Pastikan form input & database menyimpan: `Jam Mulai (HH:MM)`, `Jam Selesai (HH:MM)`, `Total Durasi (Man-Hour)`, dan flag **`Lanjut Shift Berikutnya`** jika pekerjaan lintas shift.
- [ ] **Tambahkan Field Teknis Euro 4 & Welding:**
  - Input **Kode DTC Scanner** (sebelum perbaikan & status *Cleared* sesudah perbaikan).
  - Khusus **WO Welding**, tambahkan parameter teknis: `Cakupan (Bak Dumping / Frame Chassis / Sub-Chassis)`, `Proses Las (SMAW/GMAW/FCAW)`, `Kawat Las (AWS E7018 / ER70S-6)`, `Diameter & Arus (A DC+)`, `Material & Tebal Pelat`, `Posisi Sambungan (1G/2G/3G/2F/3F)`, serta `Suhu Holding Oven Elektroda (°C)`.
- [ ] **Validasi Wajib Kontrol K3 & Status Akhir Sebelum Tutup WO:**
  - Sistem **wajib memblokir penutupan WO menjadi `RFU` (Ready for Use)** jika checkbox K3 berikut belum dicentang:
    1. `Wheel Chock (2 buah) & LOTO terpasang` (dan dilepas saat selesai).
    2. `Body Prop terpasang` (wajib jika pekerjaan melibatkan bak dump/hoist terangkat).
    3. `Kebersihan sisa B3 / housekeeping selesai`.
    4. *(Khusus WO Welding)*: `Kabel aki (+/-) & konektor ECU/ECM dilepas`, `APAR siaga & area bebas oli`.
    5. `Uji fungsi, cek kebocoran & tidak ada kode DTC aktif`.
  - Pastikan status akhir WO mendukung 3 status baku: **`RFU`**, **`WP` (Waiting Parts)**, dan **`BD` (Breakdown - Dilarang Hauling)**.
  - Sediakan kotak/field khusus **Temuan Non-Kritis / Backlog (`BL`)** agar otomatis tercatat untuk dijadwalkan pada jendela PM berikutnya.

---

### Tugas 4: Penyesuaian Validasi Upload Foto Bukti Kerja
**Target File:** `api/work_orders.php`, `api/work_order_document.php`, frontend upload handler.

- [ ] **Wajib Minimal 2 Foto (Sebelum & Sesudah):**
  - Pastikan validasi backend maupun frontend mewajibkan minimal foto **Sebelum** dan **Sesudah** perbaikan/re-greasing sebelum laporan/WO dapat disubmit selesai (status `RFU`).
- [ ] **Khusus Laporan PM Service (`LPM-HINO`):**
  - Sediakan 3 slot foto spesifik:
    1. `Tampak Depan Unit & Pelat Nomor`
    2. `Panel Dashboard (KM / HM & Indikator)`
    3. `Suku Cadang Bekas & Part Baru (HGP)`
  - Tambahkan catatan/validasi metadata atau keterangan bahwa foto LPM wajib memiliki **Timestamp & GPS**.

---

### Tugas 5: Modul / Form Baru yang Perlu Dibuat atau Dilengkapi
**Target File:** `api/pm.php`, `api/pm_plans.php`, `api/work_order_daily_recap.php`, `api/inspections.php`, `dashboard.view.php`.

1. **Checklist Preventive Maintenance Hino 500 FM 280 JD (`SOP-ASSET-PM-FM280JD-025`):**
   - Implementasikan matriks interval PM **10K / 30K / 50K / 70K (`PM-A`)**, **20K / 60K (`PM-B`)**, **40K (`PM-C` - Batas Garansi)**, dan **80K (`PM-D` - Besar)** (serta opsi **5.000–7.500 km** untuk operasi berat).
   - Sertakan referensi part number standar HGP/OEM (`15607-2190L`, `23304-JAE51`, `23401-LBH30/JAF40`, `17801-JAB60/JAB70`, `32915-LVA10`, `15607-2060L`) agar planner/mekanik tidak salah input part.
   - Tambahkan **Checklist Inspeksi Common Rail (`CHK-CR`)**: 10 poin pemeriksaan + tabel input **Nilai Koreksi Injektor Silinder 1 s/d 6 (`mm³/st`)** dengan indikator peringatan jika nilai mendekati/melewati `±5,0 mm³/st`.
2. **Formulir Re-Greasing Mekanik RG (`FRM-RG`):**
   - Buat/sesuaikan checklist **18 kelompok titik pelumasan (total 40 nipple)** standar Hino FM 500 280 JD (interval 5.000 km / mingguan, grease `EP2 NLGI 2`), lengkap dengan status `Sudah RG` / `Belum-Tunda`, `Kondisi Nipple & Seal (Baik / Ganti)`, `Total Grease (Kg)`, `No. MR-GI`, dan kontrol K3.
3. **Laporan Pekerjaan Harian Mekanik (`FRM-LHM` / Activity Log):**
   - Pastikan modul `api/work_order_daily_recap.php` mendukung rekap harian per mekanik dengan kolom: `No. WO/Ref PTW`, `Kode Unit/No. Polisi`, `KM/HM Aktual`, `Kategori (PM/CM/RG/BL)`, `Uraian & Kode DTC`, `Oli/Grease/Part (Part No, Qty, No. MR-GI)`, `Jam Mulai–Selesai`, `Total MH`, `Status Akhir (RFU/WP/BD)`, dan `Temuan Backlog`.
   - Tambahkan pengingat/deadline notifikasi harian (target pengiriman maksimal **30 menit sebelum jam pulang shift** ke Adm WS & Planner).

---

### Tugas 6: Update Jadwal, Notifikasi & Testing
- [ ] **Notifikasi Eskalasi (`api/notifications.php`):**
  - Arahkan notifikasi penerbitan WO & laporan harian ke **Samsul Bahri (Adm WS & Planner)**.
  - Arahkan notifikasi QC/Verifikasi berdasarkan jenis unit: unit Dump Truck ke **Dany Agung (HE DT)** dan unit Alat Berat ke **Dheny Meilisna PS (HE A2B)**.
  - Arahkan notifikasi permintaan/verifikasi part (`WP` / `MR-GI`) ke **Guswan Erizal (Logistik)**.
- [ ] **Uji Coba & Verifikasi (Sebelum 1 Januari 2027):**
  - Jalankan test suite terkait (`tests/b4_wo_workflow_gate.php`, `tests/work_order_ticket_fields.php`, `tests/test_rbac_full.php`, `tests/client_feedback_daily_recap_and_spb_print.php`).
  - Lakukan UAT cetak PDF/Print Preview untuk memastikan **dual-logo**, **nama personil baru**, dan **kolom pengesahan** tampil rapi tanpa terpotong.
  - Sinkronkan perubahan kode dan migrasi database ke Laragon sesuai prosedur proyek.
