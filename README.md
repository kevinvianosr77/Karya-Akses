# KaryaAkses — Portal Seleksi Beasiswa & Manajemen Akun (PHP)

Replika fungsional dari proyek manajemen user & login multi-peran dengan studi kasus **Portal Seleksi Beasiswa (KaryaAkses)**. Dibangun dengan PHP 8+, PDO (SQLite / MySQL), dan Bootstrap 5.

## Fitur Utama
- **Login Multi-Peran (4 Role):** `admin`, `koordinator`, `reviewer`, `mahasiswa`.
- **Keamanan Autentikasi:** `password_hash()` / `password_verify()`, regenerasi session ID saat login, tabel `app_sessions` dengan hash SHA-256 ID sesi, dan `auth_version` (perubahan email/peran/sandi otomatis mencabut sesi lama).
- **Proteksi Rute & Kepemilikan:** `requireRole()` mengembalikan HTTP 403 untuk peran tidak sesuai; unduhan dokumen hanya diizinkan untuk Admin, Reviewer, dan pemilik pendaftaran.
- **CRUD Manajemen Akun (Admin):** Pencarian nama/email/ID, filter peran, paginasi 12 data/halaman, token CSRF di semua form POST, proteksi akun sendiri, Admin terakhir, dan `ON DELETE RESTRICT` untuk akun dengan riwayat pendaftaran.
- **Alur Beasiswa & Revisi Berkas:** Mahasiswa mengisi NIM, HP, skema, dan mengunggah dokumen PDF/JPG/PNG maks. 1 MB. Reviewer memverifikasi (**Terverifikasi** / **Perlu revisi** + catatan). Mahasiswa dapat mengirim ulang dokumen revisi.

## Cara Menjalankan (Lokal - SQLite Otomatis)
```bash
php -S localhost:8000 -t public
```
Buka `http://localhost:8000`. Database SQLite dan akun demo dibuat otomatis pada akses pertama:
- **Admin:** `admin@karyaakses.test` / `Admin123!`
- **Koordinator:** `koordinator@karyaakses.test` / `Koord123!`
- **Reviewer:** `reviewer@karyaakses.test` / `Review123!`
- **Mahasiswa:** `ayu@karyaakses.test` / `Mhs123!`
- **Mahasiswa (Revisi):** `dimas@karyaakses.test` / `Mhs123!`

## Deploy dengan MySQL / MariaDB
1. Impor `database/mysql.sql` ke database MySQL/MariaDB.
2. Salin `.env.example` menjadi `.env`, ubah `DB_DRIVER=mysql`, lalu sesuaikan kredensial.
3. Buat akun Admin pertama melalui CLI:
   ```bash
   php scripts/create-admin.php "Admin Utama" admin@kampus.ac.id Rahasia123!
   ```
4. Arahkan document root web server (Nginx/Apache) ke folder `public/`.
