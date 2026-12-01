# NemuKos Admin Panel (`admin`)

**NemuKos Admin Panel** adalah aplikasi portal administrasi dan pengawasan terpusat untuk ekosistem *marketplace* **NemuKos**. Panel ini terhubung langsung ke database `db_nemukos1` dan berjalan berdampingan dengan repositori utama [**`fazifernaz/nemukos1`**](https://github.com/fazifernaz/nemukos1) untuk memvalidasi kelayakan properti kos yang didaftarkan mitra pemilik kos, memantau arus transaksi Rekening Bersama, mengelola akun pengguna multi-peran, menyusun laporan keuangan, serta merekam jejak audit sistem secara otomatis.

## Prasyarat

* - Apache 2.4.68 - MySQL 8.4.3 atau lebih baru (mendukung SRID 4326 dan collation MySQL 8). - Mailpit 1.22.3 Disarankan menggunakan laragon **[Download Laragon Official](https://laragon.org/download)**

* Pastikan **Prototipe Aplikasi/website Utama **[NemuKos 'nemukos1'](https://github.com/fazifernaz/nemukos1)** sudah terpasang** di dalam direktori `C:\laragon\www\nemukos1\`

*  Pastikan file **[`Database` db_nemukos1](https://github.com/fazifernaz/nemukos1/tree/main/Database)** sudah dibuat dan diimpor melalui phpMyAdmin (file SQL tersedia pada folder `Database` di repositori [**`fazifernaz/nemukos1`**](https://github.com/fazifernaz/nemukos1)).

* Pastikan Koneksi internet aktif saat membuka web di browser untuk memuat pustaka **Tailwind CSS (CDN)**, **Font Awesome**, dan **Chart.js**.

## Cara Pemasangan & Menjalankan Panel Admin

Setelah database `db_nemukos1` siap, ikuti langkah berikut untuk memasang file kode/codingan aplikasi untuk role admin:

1. Buka **File Explorer** di Windows dan arahkan ke direktori web root Laragon:
   ```text
   This PC > Windows (C:) > laragon > www
   ```
2. Buat folder baru di dalam `C:\laragon\www\` dengan nama **`admin`** (sehingga path lengkapnya menjadi `This PC > Windows C:\laragon\www\admin`).
3.Kembali ke halaman utama repositori **[`fazifernaz/admin`](https://github.com/fazifernaz/admin)**, klik tombol hijau **`<> Code`** lalu klik logo **Download**, notes: download semua file meliputi:
   * **[index.php](https://github.com/fazifernaz/admin/blob/main/index.php)**

   * **[login.php](https://github.com/fazifernaz/admin/blob/main/login.php)** & **[logout.php](https://github.com/fazifernaz/admin/blob/main/logout.php)**

   * **[koneksi.php](https://github.com/fazifernaz/admin/blob/main/koneksi.php)**

   * **[users.php](https://github.com/fazifernaz/admin/blob/main/users.php)**

   * **[transactions.php](https://github.com/fazifernaz/admin/blob/main/transactions.php)**

   * **[categories.php](https://github.com/fazifernaz/admin/blob/main/categories.php)**

   * **[reports.php](https://github.com/fazifernaz/admin/blob/main/reports.php)**

   * **[settings.php](https://github.com/fazifernaz/admin/blob/main/settings.php)**

   *  **[audit_logs.php](https://github.com/fazifernaz/admin/blob/main/audit_logs.php)**

4. Setelah selesai mendownload semua file dan folder codingan tadi pindahkan file dan folder codingan aplikasi nya ke `C:\laragon\www\nemukos1`

5. Kemudian lakukan start pada apk Laragon agar bisa mengakses web tersebut

6. Buka browser Anda dan akses halaman login Panel Admin melalui alamat:

   ```
   http://localhost/admin/
   ```

## Fitur Utama Panel Admin

### 1. Autentikasi Portal Admin & Keamanan (`login.php`, `logout.php`, `koneksi.php`)

* **Validasi Hak Akses Khusus:** Hanya akun pada tabel `users` dengan `role = 'admin'` dan `status = 'Active'` yang dapat masuk ke sistem.

* **Proteksi CAPTCHA Matematika:** Dilengkapi verifikasi penjumlahan dua angka acak berbasis sesi PHP pada halaman login untuk mencegah akses otomatis (*spam/bot*), serta pembaruan waktu `last_login` secara otomatis.

### 2. Dashboard Infografis & Analitik (`index.php`)

* **3 Metrik Utama Platform:** Menampilkan akumulasi **Total Omzet Bersih** platform (berdasarkan pengaturan `fee_api`), **Total Pendapatan Mitra**, dan **Rata-Rata Harga Kos** aktif (`Approved`).

* **Visualisasi Grafik Interaktif (`Chart.js`):**

  * *Grafik Transaksi Harian:* Pergerakan omzet transaksi berhasil & cair selama 7 hari aktif terakhir.

  * *Klaster Pengguna:* Perbandingan persentase akun **Pembeli (Mahasiswa)** vs **Pemilik Kos (Mitra)**.

  * *Kategori Kos Terfavorit:* Statistik jumlah penyewaan berhasil dan ketersediaan unit pada kategori **Putra**, **Putri**, dan **Campur**.

* **Papan Peringkat Top 5:** Menampilkan **Top 5 Kos Paling Sering Disewakan** serta **Top Pendapatan Mitra Kos** dari transaksi yang telah selesai dan dicairkan.

### 3. Moderasi & Validasi Kelayakan Kos (`categories.php`)

* **Filter Kategori & Status Validasi:** Menyaring daftar properti berdasarkan tipe (`Putra`, `Putri`, `Campur`), status kelayakan (`Pending`, `Approved`, `Rejected`), maupun pencarian nama kos, alamat, dan kontak mitra.

* **Modal Inspeksi Detail Properti:** Memeriksa 3 foto properti kos langsung dari direktori `../nemukos1/uploads/`, kapasitas kamar, harga sewa, deskripsi, fasilitas, dan tata tertib sebelum memberikan persetujuan.

* **Aksi Validasi, Penolakan & Penghapusan:** Admin dapat menyetujui kos agar tayang di katalog utama (`Approved`), menolak pengajuan disertai alasan penolakan (`Rejected`), atau menghapus kos beserta ulasan dan file foto lokalnya.

### 4. Manajemen Pengguna Multi-Peran (`users.php`)

* **Pengelolaan Akun Terpisah per Tab:** Mengelola akun **Pembeli / Mahasiswa (`student`)**, **Penjual / Mitra (`seller`)**, dan **Tim Admin (`admin`)** lengkap dengan fitur pencarian, filter status (`Active`, `Suspended`, `Banned`), dan paginasi.

* **Kontrol Keamanan & Verifikasi:** Mendukung penambahan akun baru, edit profil, reset kata sandi, verifikasi mitra (`is_verified`), penangguhan (*Suspend*), pemblokiran (*Ban*), pemulihan akun, hingga ekspor data pengguna ke format **CSV**.

### 5. Monitoring Arus Transaksi & Rekber (`transactions.php`)

* **Pemantauan Dana Escrow (*View-Only*):** Memantau status transaksi penyewaan mulai dari dana ditahan menunggu *check-in* (`Pending`), dicairkan ke mitra (`Released`), hingga pengembalian dana (`Refunded`).

* **Tautan Bukti Pembayaran Resmi:** Terhubung langsung ke halaman kuitansi `../nemukos1/receipt.php` beserta kode referensi struk (`NMK-REC-...`) untuk setiap transaksi berstatus `Paid`.

### 6. Laporan Keuangan & Kinerja Mitra (`reports.php`)

* **Statistik Kinerja per Penjual:** Merangkum total transaksi, transaksi sukses (cair), gagal/pending, refund, serta estimasi pendapatan bersih untuk setiap mitra pemilik kos.

* **Rincian Potongan Biaya Layanan (`fee_api`) & Ekspor CSV:** Menampilkan rincian pemotongan biaya layanan aplikasi pada setiap transaksi lunas serta menyediakan tombol unduh laporan dalam format **CSV**.

### 7. Pengaturan Sistem & Audit Trail (`settings.php`, `audit_logs.php`)

* **Konfigurasi Dinamis (`settings.php`):** Mengubah nama situs (`site_name`), label payment gateway, besaran biaya layanan aplikasi per transaksi (`fee_api`), serta mengaktifkan/menonaktifkan **Mode Perawatan (`maintenance_mode`)**.

* **System Audit Trail (`audit_logs.php`):** Menampilkan 100 catatan riwayat aktivitas terbaru (waktu kejadian, aktor pengguna, peran, detail aksi, dan alamat IP) yang tercatat otomatis saat admin melakukan perubahan sistem maupun moderasi kos.

### Akses login/masuk ke website/aplikasi
Silahkan pakai akun yang telah disiapkan dibawah ini untuk bisa masuk sebagai admin
| Role akun | Email | Password |
| :--- | :--- | :--- |
| Admin | azminaja435@gmail.com | prabroro |

