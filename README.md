# NemuKos Admin Panel (`admin`)

**NemuKos Admin Panel** adalah aplikasi portal manajemen dan pengawasan terpusat bagi Administrator sistem **NemuKos**. Panel ini terintegrasi langsung dengan database `db_nemukos1` dan berfungsi untuk memvalidasi kelayakan properti kos yang didaftarkan oleh mitra pemilik kos, mengawasi lalu lintas transaksi Rekening Bersama (**NemuPay**), menangani sengketa atau komplain penghuni, mengelola data pengguna, serta memantau laporan dan log aktivitas sistem secara *real-time*.

---

## Prasyarat

* **Aplikasi Utama NemuKos (`nemukos1`) sudah terpasang** di dalam direktori `C:\laragon\www\nemukos1\`.
* **Laragon** sudah terpasang dengan layanan **Apache** dan **MySQL** dalam status aktif (*Running*).
* **Database `db_nemukos1`** sudah berhasil dibuat dan diimpor melalui phpMyAdmin (lihat panduan pada repositori utama [**`fazifernaz/nemukos1`**](https://github.com/fazifernaz/nemukos1)).
* **Web Browser** modern (Google Chrome, Microsoft Edge, Mozilla Firefox, dll.) dengan koneksi internet aktif untuk memuat aset antarmuka.

---

## Cara Pemasangan & Menjalankan Panel Admin

Panel admin ini merupakan sub-direktori resmi dari proyek utama `nemukos1`. Ikuti langkah-langkah berikut agar panel admin dapat berjalan dengan benar:

1. Pastikan folder utama proyek sudah tersedia di direktori web root Laragon:
   ```
   C:\laragon\www\nemukos1\
   ```

2. Buat folder baru di dalam `C:\laragon\www\nemukos1\` dengan nama **`admin`** (sehingga path lengkapnya menjadi `C:\laragon\www\nemukos1\admin`).

3. Unduh seluruh file dari repositori [**`fazifernaz/admin`**](https://github.com/fazifernaz/admin) melalui tombol hijau **`<> Code` > `Download ZIP`**, lalu ekstrak file tersebut.

4. Salin dan tempel (*copy-paste*) seluruh file PHP ke dalam folder `C:\laragon\www\nemukos1\admin\`, meliputi:
   * `index.php` (Dashboard Utama Admin)
   * `login.php` & `logout.php` (Autentikasi & Keluar Sesi Admin)
   * `koneksi.php` (Koneksi PDO ke database `db_nemukos1`)
   * `categories.php` (Validasi & Manajemen Daftar Properti Kos)
   * `transactions.php` (Monitoring Transaksi & Penyelesaian Sengketa Rekber)
   * `users.php` (Manajemen Akun Mahasiswa & Mitra Pemilik Kos)
   * `reports.php` (Laporan Pendapatan & Rekapitulasi Penyewaan)
   * `audit_logs.php` (Catatan Log Aktivitas Sistem)
   * `settings.php` (Pengaturan Konfigurasi Sistem & Info Kampus)

5. Pastikan konfigurasi di dalam `admin/koneksi.php` sudah mengarah ke database **`db_nemukos1`** (pengaturan bawaan Laragon: `host: localhost`, `dbname: db_nemukos1`, `user: root`, `pass: ''`).

6. Buka browser Anda dan akses halaman login Panel Admin melalui alamat:
   ```
   http://localhost/nemukos1/admin/
   ```

---

## Struktur File & Fitur Utama Panel Admin

### 1. Autentikasi Khusus Administrator (`login.php`, `logout.php`, `koneksi.php`)
* **Akses Terproteksi:** Mengamankan seluruh halaman panel admin dengan validasi sesi khusus administrator sehingga tidak dapat diakses sembarangan oleh akun mahasiswa maupun pemilik kos.
* **Koneksi Database Terpusat:** Terhubung langsung ke database `db_nemukos1` untuk menyinkronkan perubahan status properti dan transaksi ke aplikasi utama secara instan.

### 2. Ringkasan Statistik & Dashboard Eksekutif (`index.php`)
* **Monitoring Real-Time:** Menampilkan ringkasan total pengguna terdaftar, jumlah unit kos aktif maupun yang menunggu persetujuan, total transaksi masuk, serta total dana rekber yang sedang ditahan maupun dicairkan.

### 3. Validasi & Moderasi Properti Kos (`categories.php`)
* **Persetujuan Listing Kos (`Approved` / `Rejected`):** Meninjau properti kos baru yang diajukan mitra penjual melalui `add_kos.php`. Properti hanya akan tampil di katalog utama mahasiswa (`index.php`) setelah disetujui oleh admin.
* **Pengawasan Data Kos:** Memeriksa kelengkapan fasilitas, harga sewa, ketersediaan kamar, serta kesesuaian titik lokasi properti di sekitar kampus UBB.

### 4. Pengawasan Transaksi & Resolusi Sengketa Rekber (`transactions.php`)
* **Kontrol Aliran Dana Rekber:** Memantau seluruh transaksi pembayaran mahasiswa mulai dari status menunggu pembayaran (`Pending_Payment`), dana ditahan (`Pending`), pencairan dana ke pemilik kos (`Released`), hingga pengembalian dana (`Refunded`).
* **Penanganan Komplain (`Disputed`):** Meninjau laporan sengketa atau ketidaksesuaian fasilitas yang diajukan mahasiswa dari `dashboard.php` untuk mengambil keputusan pencairan atau pengembalian dana secara adil.

### 5. Manajemen Pengguna (`users.php`)
* **Pengelolaan Akun Multi-Peran:** Melihat, memverifikasi, dan mengelola data seluruh pengguna terdaftar yang terbagi ke dalam peran **Mahasiswa (`student`)** dan **Mitra Pemilik Kos (`seller`)**.

### 6. Laporan & Rekapitulasi Keuangan (`reports.php`)
* **Rekapitulasi Pendapatan & Penyewaan:** Menyajikan laporan transaksi penyewaan kos dan pendapatan biaya layanan aplikasi (`Rp 3.000` per transaksi) dalam periode tertentu.

### 7. Log Audit & Pengaturan Sistem (`audit_logs.php`, `settings.php`)
* **Jejak Aktivitas (`audit_logs.php`):** Mencatat riwayat tindakan penting yang dilakukan di dalam sistem untuk menjaga akuntabilitas dan keamanan data.
* **Konfigurasi Platform (`settings.php`):** Mengelola parameter operasional aplikasi, termasuk pengaturan titik koordinat referensi kampus **Universitas Bangka Belitung (UBB)** pada tabel `campus_info`.
