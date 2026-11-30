# Aplikasi Peminjaman Alat dan Barang Laboratorium RPL (PHP 8 Native)

Aplikasi web responsif untuk mengelola inventaris, peminjaman, pengembalian, denda, laporan, dan log aktivitas alat/barang Laboratorium RPL sekolah menggunakan **PHP 8 native (PDO)**, **MariaDB/MySQL**, **Bootstrap 5**, **Chart.js**, dan **JavaScript (`fetch`)**.

> **Tahap 1:** Portal Administrator (`admin/`). Struktur autentikasi (`includes/auth.php`) dan folder dirancang modular agar portal `petugas` dan `peminjam` mudah ditambahkan pada tahap berikutnya.

## Struktur Folder

```text
peminjaman-alat/
├── config/
│   └── database.php        # Koneksi PDO & kredensial database
├── includes/
│   ├── auth.php            # Middleware session & role
│   ├── functions.php       # CSRF, flash, format, error DB, paginasi
│   ├── header.php          # Topbar, dark/light mode, alert flash
│   ├── sidebar.php         # Sidebar responsif (offcanvas di mobile)
│   └── footer.php          # Toast container & script Bootstrap/Chart.js
├── admin/
│   ├── dashboard.php       # Ringkasan, grafik Chart.js, aksi cepat
│   ├── peminjaman.php      # Filter, setujui/tolak/pengembalian AJAX
│   ├── peminjaman_detail.php
│   ├── alat.php            # CRUD alat + v_inventaris_alat
│   ├── kategori.php        # CRUD kategori
│   ├── pengguna.php        # CRUD pengguna (password_hash)
│   ├── laporan.php         # Filter periode, total denda, cetak & CSV
│   └── log_aktivitas.php   # Log aktivitas baca saja
├── api/
│   ├── peminjaman_aksi.php # Endpoint JSON untuk sp_setujui/tolak/pengembalian
│   └── search.php          # Endpoint JSON untuk pencarian instan
├── assets/
│   ├── css/style.css
│   └── js/app.js
├── index.php
├── login.php
└── logout.php
```

## Cara Instal & Menjalankan (XAMPP / Laragon)

1. Pastikan folder `peminjaman-alat/` berada di dalam direktori web server (mis. `C:\xamppPUTRA\htdocs\peminjaman_alat\peminjaman-alat\`).
2. **Import Database:** Buka phpMyAdmin atau CLI MySQL, buat database `db_peminjaman_alat`, lalu import file `db_peminjaman_alat.sql`.
3. **Buat User Database Non-Root (Wajib):**
   Jangan gunakan `root` untuk aplikasi. Jalankan perintah SQL berikut di MariaDB/MySQL:

   ```sql
   CREATE USER IF NOT EXISTS 'app_peminjaman'@'localhost'
     IDENTIFIED BY 'PeminjamanRPL2026!';

   GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE
     ON db_peminjaman_alat.*
     TO 'app_peminjaman'@'localhost';

   FLUSH PRIVILEGES;
   ```

4. **Konfigurasi `config/database.php`:**
   Sesuaikan `DB_HOST`, `DB_NAME`, `DB_USER`, dan `DB_PASS` di `config/database.php` sesuai user yang dibuat pada langkah 3.
5. **Jalankan Apache & MySQL** di XAMPP/Laragon, lalu buka di browser:
   `http://localhost/peminjaman_alat/peminjaman-alat/`

## Akun Contoh

| Peran | Username | Password | Keterangan |
| --- | --- | --- | --- |
| Administrator | `admin` | `admin123` | Aktif (hash SHA2-256 otomatis di-upgrade ke `password_hash()` saat login pertama) |
| Petugas *(Tahap berikutnya)* | `petugas1` | `petugas123` | Menampilkan pesan "Halaman Belum Tersedia" |
| Peminjam *(Tahap berikutnya)* | `siswa1` | `siswa123` | Menampilkan pesan "Halaman Belum Tersedia" |
