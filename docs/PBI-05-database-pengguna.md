# PBI-5 — Manajemen pengguna dengan database `satuair`

PBI-5 memakai database MySQL lokal `satuair` dan tabel `users` yang sebelumnya berisi kolom `id`, `nama`, `email`, dan `peran`. Migrasi awal menyesuaikan struktur tersebut tanpa menghapus ID maupun empat akun, lalu menambahkan kolom yang dibutuhkan Laravel. Nilai `Admin` dipetakan ke `bendahara`, sedangkan `Masyarakat` dan `Petugas` dipertahankan sebagai peran aplikasi.

Database dicadangkan sebelum migrasi pada `storage/app/private/backups/satuair-before-pbi5.sql`. Empat akun lama mendapat kata sandi awal `password123`, karena tabel sumber tidak menyediakan kolom kata sandi. Login Bendahara menerima `bendahara@gmail.com` sebagai alias untuk akun tersimpan `admin@gmail.com`; kedua alamat bisa dipakai. Ganti kata sandi setelah login.

## Jalankan aplikasi

Nyalakan MySQL di XAMPP, lalu jalankan dari root proyek:

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Buka <http://127.0.0.1:8000/login>, pilih **Bendahara**, lalu masuk dengan `bendahara@gmail.com` / `password123` (atau `admin@gmail.com` / `password123`). Halaman Manajemen Pengguna tersedia di <http://127.0.0.1:8000/bendahara/pengguna>.

## Jalankan verifikasi Laravel Dusk

Tes Dusk otomatis menyalakan server Laravel jika belum aktif. Jalankan:

```powershell
php artisan dusk --filter=Pbi5UserManagementTest
```

Tes membuka halaman login di browser, masuk sebagai Bendahara, membuka Manajemen Pengguna, lalu memastikan keempat data dari database tampil. Output yang diharapkan:

```text
PASS  Tests\Browser\Pbi5UserManagementTest
Tests: 1 passed (8 assertions)
```

Jika ingin membuka tampilan aplikasi secara manual, jalankan `php artisan serve --host=127.0.0.1 --port=8000` di terminal lain. Jika versi Chrome berubah, pasang ChromeDriver yang cocok dengan versi browser melalui `php artisan dusk:chrome-driver <versi-utama>`.
