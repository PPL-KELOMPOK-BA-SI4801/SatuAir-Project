# SatuAir

Aplikasi layanan air BUMDes berbasis Laravel. README ini menjadi panduan anggota
kelompok untuk menyiapkan dan menjalankan automatic testing Laravel Dusk pada Windows.

Paket pengujian Sprint 1 berisi **51 test case untuk 7 PBI**, mengikuti deskripsi Jira tim.
Nomor fitur PBI dan key Jira berbeda; opsi `-Group` selalu menggunakan **key Jira**.

Sprint 2: PBI-21 — Daftar dan rincian tunggakan dapat dibuka
melalui **Rekap → Tunggakan** oleh Bendahara. Menggunakan tabel yang sudah ada.
Tujuh tes browser PBI-21 dijalankan dengan `php artisan dusk --group=PBI-22 --browse`
(key Jira **PBI-22**). Rincian kebutuhan dan skenario tersedia pada issue Jira PBI-22.
Pencarian tunggakan menerima nama/ID seperti `CUST-00002`, menolak input yang
hanya angka, dan menerima maksimal 120 karakter (tepat 120 valid, 121 ditolak).

PBI 22 — Surat tagihan (key Jira **PBI-23**) menyediakan CRUD draf,
penerbitan, riwayat, dan cetak A4 melalui **Rekap → Surat Tagihan**.
Buat surat dari rincian tunggakan pelanggan. Setelah menarik kode, jalankan
`php artisan migrate` untuk menambahkan `billing_notices` dan `billing_notice_items`.
Kop surat menggunakan `BUMDES_NAME` dan `BUMDES_ADDRESS` pada `.env` lokal;
isi sesuai identitas BUMDes sebelum menerbitkan surat resmi. Isi surat terbit
disimpan sebagai snapshot sehingga cetak ulang tidak mengikuti perubahan data sumber.
Jalankan tujuh TC dengan `php artisan dusk --group=PBI-23 --browse`.
Dialog cetak/Save as PDF diperiksa manual; Dusk memeriksa isi halaman cetak.

Pembatalan draf menghapus surat dan rinciannya secara permanen; tagihan sumber
tetap tersimpan. Surat terbit tetap dikunci. Kolom `deleted_at` dipertahankan untuk
kompatibilitas data lama; draf yang dibatalkan sebelum perubahan ini tidak dibersihkan otomatis.

## 1. Prasyarat

- Windows dengan PowerShell, Git, dan Composer.
- PHP CLI **8.2 atau lebih baru** dengan ekstensi yang dibutuhkan Composer, termasuk
  `pdo_mysql`, `curl`, `mbstring`, `fileinfo`, `zip`, `dom`, dan `xml`.
- Google Chrome terpasang.
- MySQL pada XAMPP aktif di `127.0.0.1:3306`. Apache tidak diperlukan oleh runner Dusk.
- Akses internet untuk instalasi dependency/ChromeDriver serta aset Tailwind,
  Alpine.js, dan font yang masih menggunakan CDN pada aplikasi.

Periksa terminal yang dipakai:

```powershell
php -v
composer --version
git --version
where.exe php
```

Pengujian pada laporan telah dijalankan dengan PHP 8.4.27, Laravel 12, Dusk 8.8,
dan MariaDB XAMPP 10.4.32. Hasil pada laptop masing-masing tetap perlu diverifikasi.

## 2. Ambil kode dan pasang dependency

Jika belum memiliki repository:

```powershell
git clone https://github.com/PPL-KELOMPOK-BA-SI4801/SatuAir-Project.git
cd SatuAir-Project
```

Jika sudah memiliki repository, simpan perubahan lokal terlebih dahulu sebelum
berpindah branch. Dari folder repository, ambil versi `main` terbaru:

```powershell
git fetch origin
git switch main
git pull --ff-only origin main
```

Lalu jalankan dari **root repository**, yaitu folder yang berisi file `artisan`:

```powershell
composer install

# Hanya membuat konfigurasi bila .env belum tersedia.
if (-not (Test-Path .env)) {
    Copy-Item .env.example .env
    php artisan key:generate
}

php artisan dusk:chrome-driver --detect
```

Gunakan `composer install` beserta dependency development; Dusk berada pada
`require-dev`. Tidak perlu menyalin `vendor`, `node_modules`, `.env`, atau file
database dari laptop anggota lain. Halaman yang diuji saat ini memakai aset CDN,
sehingga setup Dusk ini tidak membutuhkan `npm run dev`.

## 3. Database percobaan

Nyalakan **MySQL** di XAMPP Control Panel. Runner memakai konfigurasi berikut:

| Pengaturan | Nilai bawaan |
|---|---|
| Koneksi | MySQL / MariaDB |
| Host | `127.0.0.1` |
| Port MySQL | `3306` |
| Database pengujian | **`satuair_dusk_jira`** |
| Username | `root` |
| Password | Kosong |
| Server aplikasi pengujian | `http://127.0.0.1:8002` |

Runner akan **membuat database uji bila belum ada**, menjalankan migration di
database tersebut, dan menyiapkan data contoh untuk setiap test case. Tidak perlu
mengimpor SQL atau menjalankan seeder secara manual untuk Dusk.

**Isi `satuair_dusk_jira` direset sebelum setiap test case. Jangan menyimpan data
kerja di database ini.** Database aplikasi biasa, misalnya `satuair`, tetap terpisah.
Runner tidak mengganti file `.env` dan tidak menjalankan `migrate:fresh` pada
database kerja. Pengaturan koneksi tes berlaku hanya pada proses pengujian.

Jika akun MySQL lokal memakai username/password berbeda, atur pada terminal yang
sama sebelum menjalankan tes:

```powershell
$env:DUSK_DB_USERNAME = "username_mysql_anda"
$env:DUSK_DB_PASSWORD = "password_mysql_anda"
```

Akun tersebut harus memiliki izin membuat database uji dan menjalankan migration
serta reset tabel di dalamnya. Host dan port mengikuti tabel di atas.

Data contoh otomatis meliputi Bendahara, Petugas, dua pelanggan, permission,
periode aktif bulan berjalan, dan pencatatan sesuai kebutuhan kasus. Data ini
dibuat di database uji; akun pada database kerja tidak digunakan untuk login tes.

## 4. Menjalankan seluruh automatic testing

Jalankan langsung dari root repository, sesuai perintah pada modul praktikum:

```powershell
php artisan dusk --browse
```

Chrome akan terbuka dan digerakkan otomatis dengan jeda **1.000 ms antar aksi**.
Bootstrap khusus Dusk menyalakan server uji pada port 8002 dan menutupnya ketika selesai.
Tidak perlu menjalankan `php artisan serve` untuk tes ini. Aplikasi kerja pada
port 8000 boleh tetap berjalan.

Untuk PBI-21 saja (key Jira PBI-22):

```powershell
php artisan dusk --group=PBI-22 --browse
```

Untuk satu skenario memakai flag filter pada modul:

```powershell
php artisan dusk --filter=test_tc01_daftar_pelanggan_dikelompokkan_dan_total_tunggakan_benar --browse
```

Ini perintah bawaan Laravel Dusk, tanpa menjalankan script PowerShell.
`phpunit.dusk.xml` memuat `tests/Browser/bootstrap.php` untuk menyiapkan koneksi,
server, dan pelindung reset database uji. `--browse` membuka Chrome yang terlihat;
tanpa flag tersebut konfigurasi proyek ini juga memakai browser terlihat secara
bawaan. Jeda satu detik sudah otomatis, tidak memerlukan pengaturan terminal.

## 5. Command automatic testing setiap PBI

Tabel berikut adalah paket Sprint 1. Perintah tanpa `--group` menjalankan semua
file browser pada versi repository, termasuk tes tambahan Sprint 2.

| Anggota | Nomor fitur | Key Jira / grup Dusk | Jumlah tes |
|---|---|---|---:|
| Saptya | PBI-01 Registrasi, login, logout Masyarakat | `PBI-7` | 7 |
| Saptya | PBI-02 Pengaturan hak akses | `PBI-8` | 8 |
| Niswah | PBI-11 Riwayat input meter | `PBI-3` | 2 |
| Zahwah | PBI-05 Filter pengguna berdasarkan peran | `PBI-9` | 8 |
| Zahwah | PBI-06 Melihat dan mengubah detail pelanggan | `PBI-10` | 8 |
| Fadhil | PBI-09 Menghitung selisih angka meter | `PBI-1` | 9 |
| Fadhil | PBI-10 Pemeriksaan pemakaian sebelum tagihan | `PBI-2` | 9 |
| **Total** | | | **51** |

Pilih dan jalankan command sesuai PBI yang ingin diuji:

```powershell
# Saptya: PBI-01, key Jira PBI-7
php artisan dusk --group=PBI-7 --browse

# Saptya: PBI-02, key Jira PBI-8
php artisan dusk --group=PBI-8 --browse

# Niswah: PBI-11, key Jira PBI-3
php artisan dusk --group=PBI-3 --browse

# Zahwah: PBI-05, key Jira PBI-9
php artisan dusk --group=PBI-9 --browse

# Zahwah: PBI-06, key Jira PBI-10
php artisan dusk --group=PBI-10 --browse

# Fadhil: PBI-09, key Jira PBI-1
php artisan dusk --group=PBI-1 --browse

# Fadhil: PBI-10, key Jira PBI-2
php artisan dusk --group=PBI-2 --browse
```

Beberapa PBI dapat digabung dalam satu run. Contoh seluruh tes Fadhil:

```powershell
php artisan dusk --group="PBI-1,PBI-2" --browse
```

Untuk menjalankan satu kasus dan melihat data akhirnya di phpMyAdmin:

```powershell
php artisan dusk --group=PBI-1 --filter=test_tc02_meter_342 --browse
```

Sesudah kasus ini selesai, pilih database `satuair_dusk_jira` pada phpMyAdmin.
Tabel `meter_readings` memuat meter awal `317.00` dan meter akhir `342.00` untuk
pencatatan baru. Hasil pemakaian adalah `25.00`. Run berikutnya akan mereset fixture.

## 6. Membaca hasil dan bukti Jira

Tes berhasil jika terminal menampilkan semua kasus lulus, tanpa failed/error/skipped,
dan ringkasan seperti `OK (51 tests, 392 assertions)` untuk paket lengkap yang
tercatat pada laporan. Jumlah assertion dapat berubah jika tes diperbarui.
Pada kasus negatif, penolakan input/akses yang benar berarti **tes lulus**.

| Bukti | Lokasi |
|---|---|
| Kode tes per PBI | `tests/Browser/*Test.php` |
| Screenshot per kasus | `tests/Browser/screenshots/PBI-<key>-TC<nomor>.png` |
| Screenshot ketika gagal | `tests/Browser/screenshots/failure-*.png` |
| Hasil tes | Terminal tempat `php artisan dusk` dijalankan |
| Laporan JUnit opsional | Tambahkan `--log-junit=tests/Browser/artifacts/junit.xml` |
| Log server uji | `tests/Browser/artifacts/server-<waktu>.*.log` |

Screenshot dan log dibuat pada laptop yang menjalankan tes dan diabaikan Git.
Untuk bukti Jira, unggah hasil run yang lulus sesuai key dan TC masing-masing.
Folder cache, session, compiled views, database lokal, dan dependency tidak ikut
dibagikan melalui Git. Placeholder `.gitignore` tetap menjaga struktur folder.

Tes server Unit/Feature adalah suite terpisah dari browser Dusk:

```powershell
php vendor/bin/phpunit --do-not-cache-result
```

## 7. Kendala umum

| Kendala | Penanganan |
|---|---|
| `php` / Composer tidak ditemukan atau versi PHP tidak cocok | Periksa `where.exe php`, PATH, versi PHP, dan ekstensi pada PHP CLI yang aktif. |
| `could not find driver` | Aktifkan `pdo_mysql` pada PHP CLI yang dipakai terminal. |
| MySQL menolak koneksi | Nyalakan MySQL XAMPP di port 3306; periksa kredensial `DUSK_DB_USERNAME` / `DUSK_DB_PASSWORD`. |
| ChromeDriver tidak cocok dengan Chrome | Jalankan kembali `php artisan dusk:chrome-driver --detect` setelah Chrome diperbarui. |
| Port 8002 sudah dipakai | Hentikan server uji sebelumnya. Jangan menyalakan dua run Dusk bersamaan. |
| File `run.lock` sedang dipakai | Ada run Dusk yang belum selesai. Tutup melalui terminal run tersebut sebelum memulai run baru. |
| Login/tab role atau styling tidak dimuat | Periksa internet dan akses CDN Alpine.js/Tailwind. |
| Ada `.env.dusk` / `.env.dusk.local` | Konfigurasi tes sudah otomatis. File tersebut tidak diperlukan; Laravel Dusk standar dapat menukar `.env` jika file itu tersedia. |
| Pesan guard database | Jalankan `php artisan dusk` dari root proyek dengan `phpunit.dusk.xml`; nama database tes harus tepat `satuair_dusk_jira`. |
| Tes gagal | Baca log terminal, screenshot `failure-*`, dan log server. Jangan mengganti hasil yang diharapkan hanya agar lulus. |

## Dokumentasi lanjutan

- [Rincian tes dan pemetaan Jira](docs/laravel-dusk-tim.md).
- [Hasil pengujian yang sudah dijalankan](docs/hasil-dusk-tim.md).
- [Setup MySQL aplikasi kerja](docs/database-mysql-lokal.md), terpisah dari database Dusk.

Laravel adalah framework open source berlisensi [MIT](https://opensource.org/licenses/MIT).
