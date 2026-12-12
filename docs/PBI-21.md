# PBI-21 — Melihat daftar pelanggan yang memiliki tunggakan

Key Jira: **PBI-22**. Aktor: **Bendahara**, dengan izin `finance.manage` dari
PBI-02. Ruang lingkup berupa membaca daftar dan rincian tunggakan; tidak ada
penambahan, perubahan, penghapusan tagihan atau pembuatan surat PBI-22.

## Akses dan alur

1. Login sebagai Bendahara, buka **Rekap → Tunggakan**.
2. Halaman `/bendahara/rekap/tunggakan` mengelompokkan tagihan per pelanggan.
   Satu pelanggan tetap muncul satu kali meskipun mempunyai beberapa meter
   atau beberapa periode tagihan.
3. Pencarian menerima nama/ID pelanggan; periode memakai format `YYYY-MM`.
   Ringkasan pelanggan, jumlah tagihan, dan total rupiah mengikuti seluruh
   hasil filter, bukan hanya halaman yang sedang dibuka. Reset menghapus filter.
4. Klik **Rincian** untuk melihat identitas, alamat, telepon, nomor meter,
   periode, jatuh tempo, nominal, dan status pembayaran terakhir pelanggan itu.
   Tombol kembali mempertahankan filter dan halaman daftar sebelumnya.

Tunggakan adalah tagihan aktif dengan `status` **unpaid/overdue** dan
`due_date` **lebih kecil** dari tanggal hari ini di **Asia/Jakarta**.
Tagihan jatuh tempo hari ini atau mendatang, lunas, dan yang terkena soft delete
tidak dihitung. Status `overdue` juga harus memenuhi batas tanggal tersebut.
Pembayaran `pending`, `rejected`, atau `cancelled` tidak melunasi tagihan.
Nominal menggunakan `total_amount`, termasuk biaya yang sudah ditetapkan saat
tagihan dibuat; tidak menghitung ulang tarif atau membuat nominal manual.

Setelah proses pembayaran tim mengubah `water_bills.status` menjadi `paid`,
tagihan tidak muncul lagi saat halaman tunggakan dimuat ulang. Membuka halaman
PBI-21 sendiri tidak menulis ulang status atau nilai pada database.

## Tabel yang dipakai

Tidak diperlukan database, tabel, kolom, migration, atau seeder baru.

| Tabel | Kolom/relasi | Penggunaan |
|---|---|---|
| `users` | `id`, `name`, `customer_id`, `role`, `phone`, `address` | Pelanggan masyarakat, pencarian, dan identitas rincian. |
| `water_bills` | `id`, `user_id`, `water_meter_id`, `billing_period`, `due_date`, `total_amount`, `status`, `deleted_at` | Sumber tunggakan dan agregasi jumlah tagihan, total rupiah, serta jatuh tempo terlama. |
| `water_meters` | `id`, `meter_number` | Nomor meter pada rincian, jika masih tersedia. Meter nonaktif tidak menghilangkan tunggakan yang belum lunas. |
| `payments` | `water_bill_id`, `status`, `paid_at`, `id` | Status pembayaran terakhir melalui relasi `WaterBill::payment()` yang sudah digunakan tim. `pending` dengan `paid_at` kosong berarti menunggu pembayaran; setelah terisi berarti menunggu verifikasi. |

Tabel lama `pelanggan`/`pencatatan_meter` tidak digunakan. Pembayaran dan
verifikasinya tetap melalui modul tim; PBI-21 hanya membaca hasilnya.

## Pengujian

Feature test: `tests/Feature/ArrearsTest.php` menggunakan SQLite **dalam memori**
sesuai `phpunit.xml`, terpisah dari database kerja.

```powershell
php vendor/bin/phpunit --filter ArrearsTest
```

Mencakup pengelompokan, nominal desimal, tanggal Jakarta, pencarian/periode,
pagination dan total semua halaman, rincian pelanggan, data kosong, validasi
filter, role/permission, tagihan tanpa meter, soft delete, serta integrasi
konfirmasi pembayaran. Snapshot database sebelum/sesudah GET diperiksa agar
pembacaan daftar dan rincian tidak mengubah tagihan atau pembayaran.

Laravel Dusk: `tests/Browser/TunggakanPelangganTest.php`, grup key **PBI-22**.
Menggunakan Laravel Dusk dan database uji `satuair_dusk_jira` milik tim; jangan menjalankan
tes browser terhadap database kerja. Lihat [panduan Dusk](laravel-dusk-tim.md).

```powershell
php artisan dusk --group=PBI-22 --browse
```

Chrome terlihat dan jeda bawaan satu detik per aksi. Nyalakan MySQL XAMPP sebelum
menjalankan perintah. Tidak perlu `artisan serve` tambahan: bootstrap khusus tes
menyiapkan database uji dan server port 8002, lalu menutup server saat selesai.
Perintah menjalankan Laravel Dusk asli, tanpa memanggil script PowerShell.

Untuk satu skenario sesuai contoh flag filter pada modul:

```powershell
php artisan dusk --filter=test_tc01_daftar_pelanggan_dikelompokkan_dan_total_tunggakan_benar --browse
```

| TC Dusk | Skenario dan input | Hasil yang diharapkan |
|---|---|---|
| TC-01 | Membuka daftar dengan Budi mempunyai dua tunggakan Rp100.000 + Rp125.000, tagihan lunas Rp90.000 dan soft delete Rp50.000. | Budi muncul satu kali dengan 2 tagihan dan total Rp225.000. Tagihan lunas/dihapus tidak dihitung. Membuka daftar tidak mengubah tagihan maupun pembayaran. |
| TC-02 | Tagihan Budi jatuh tempo kemarin; tagihan Rina hari ini dan besok dengan status `unpaid` maupun `overdue`. | Hanya Budi muncul, 1 tagihan Rp100.000. Hari ini dan besok dikecualikan. Rincian menunjukkan tanggal kemarin. |
| TC-03 | Cari `Budi`, kemudian `CUST-00002` dengan periode `2026-10`, lalu Reset. | Nama/ID menemukan Budi; periode Oktober menyisakan 1 tagihan Rp125.000 beserta jatuh tempo sesuai periode. Reset mengosongkan filter dan mengembalikan 2 tagihan Rp225.000. |
| TC-04 | Buka rincian Budi saat pelanggan lain juga memiliki tunggakan. Buka ulang dengan filter Oktober lalu kembali. | Rincian hanya berisi tagihan Budi yang belum lunas dan tidak dihapus. Total Rp225.000 tanpa filter, Rp125.000 untuk Oktober. Filter tetap saat kembali; data tagihan/pembayaran tidak berubah. |
| TC-05 | Buka daftar tanpa tagihan; siapkan data contoh kemudian cari pelanggan yang tidak tersedia. | Pesan tanpa tunggakan dan tanpa hasil pencarian sesuai konteks; jumlah pelanggan/tagihan dan total semuanya nol; respons HTTP 200. |
| TC-06 | Tagihan Oktober Rp125.000 memiliki pembayaran `pending`; ubah fixture menjadi pembayaran `verified` dan tagihan `paid`, lalu muat ulang. | Pending tetap dihitung pada total Rp225.000. Setelah lunas, hanya September Rp100.000 yang tersisa pada rincian dan daftar. |
| TC-07 | Buka URL daftar dan rincian sebagai tamu, Bendahara berizin, Petugas, Masyarakat, dan Bendahara tanpa `finance.manage`. | Tamu diarahkan ke login. Bendahara berizin mendapat HTTP 200. Kedua role lain dan Bendahara tanpa izin mendapat HTTP 403. |

Setiap TC merupakan satu metode Dusk, sesuai TC-01 sampai TC-07 pada deskripsi
Jira. Fixture disiapkan ulang sebelum setiap tes. Tanggal T diambil dari hari
pengujian Asia/Jakarta; tanggal kemarin/hari ini/besok dibuat relatif terhadap T.
Nomor periode September/Oktober dipakai agar mudah mengikuti contoh Jira.
TC-06 mengubah kondisi pembayaran pada fixture database uji; tidak mengambil
alih pengujian alur verifikasi pembayaran milik PBI lain.

| TC | Nama metode dalam `TunggakanPelangganTest.php` |
|---|---|
| TC-01 | `test_tc01_daftar_pelanggan_dikelompokkan_dan_total_tunggakan_benar` |
| TC-02 | `test_tc02_batas_jatuh_tempo_kemarin_hari_ini_dan_besok` |
| TC-03 | `test_tc03_pencarian_nama_id_filter_periode_dan_reset` |
| TC-04 | `test_tc04_rincian_hanya_pelanggan_terpilih_dan_filter_tetap_saat_kembali` |
| TC-05 | `test_tc05_tanpa_tunggakan_dan_pencarian_tidak_ditemukan` |
| TC-06 | `test_tc06_pending_tetap_menunggak_dan_lunas_mengurangi_total` |
| TC-07 | `test_tc07_hak_akses_daftar_dan_rincian_diperiksa_server` |

Tambahan validasi server mencakup akses langsung oleh tamu/Petugas/Masyarakat,
Bendahara tanpa izin, format filter salah, ID pelanggan tidak ditemukan, dan
penolakan metode POST/PATCH/DELETE pada halaman PBI-21.

## Hasil verifikasi lokal — 12 Desember 2026

- Verifikasi implementasi sebelumnya pada suite Unit/Feature: **134 tes, 1.019 assertion lulus**. Termasuk
  **23 tes PBI-21** beserta variasi filter tidak valid.
- Paket Dusk lengkap TC-01 sampai TC-07: **7 tes, 148 assertion lulus**,
  **0 failure, 0 error, 0 skipped**. Dijalankan dengan Chrome terlihat dan
  jeda satu detik, melalui perintah Artisan asli. Durasi lokal sekitar 5 menit.
- TC-06 memverifikasi perubahan total Rp225.000 menjadi Rp100.000 setelah
  fixture tagihan Oktober dilunasi. TC-07 memeriksa akses kedua URL untuk tamu,
  Bendahara berizin, Petugas, Masyarakat, dan Bendahara tanpa izin keuangan.
- Perintah yang dipakai untuk run final beserta laporan:

  ```bash
  php artisan dusk --group=PBI-22 --browse --without-tty --testdox --log-junit=tests/Browser/artifacts/junit-PBI-22.xml
  ```

- Hasil terminal: `OK (7 tests, 148 assertions)`.
- Tampilan daftar dan rincian diperiksa dari screenshot browser. Bukti Dusk
  tersimpan di `tests/Browser/screenshots/PBI-22-*.png`. Log server berada di
  `tests/Browser/artifacts/`; laporan final berada pada
  `tests/Browser/artifacts/junit-PBI-22.xml`. Hasil pengujian diabaikan Git.
  Lima screenshot paket lama 3 TC dipertahankan di
  `tests/Browser/artifacts/pbi-22-legacy-3tc/` agar tidak tertukar dengan TC baru.
- ChromeDriver lokal disesuaikan dengan Chrome terpasang. `tests/DuskTestCase.php`
  menunggu port driver siap sebelum menjalankan tes pertama, agar peluncuran
  driver yang lambat tidak menimbulkan kegagalan koneksi.
- Pemeriksaan kesiapan server menunggu header database uji. Waktu tunggu startup
  disesuaikan untuk pemuatan awal aplikasi Windows; kriteria kelulusan TC tidak
  dilonggarkan. Percobaan saat MySQL menolak koneksi tidak dianggap hasil lulus;
  run final dilakukan setelah MySQL aktif dan seluruh fixture disiapkan ulang.

Pengujian memakai database dalam memori atau database khusus Dusk. Tidak ada
perubahan skema maupun data pada database kerja, dan tidak ada commit/push.

## Integrasi main — 13 Desember 2026

Integrasi mengambil `origin/main` pada commit `4aab7bd` ke branch PBI-21,
bukan menggabungkan PBI-21 ke `main`. Riwayat fitur tim tetap dipertahankan.

- Konflik import pada `routes/web.php` diselesaikan dengan mempertahankan
  `ArrearsController` dan `LayananController as BendaharaLayananController`.
- Route daftar/rincian tunggakan serta route daftar/perubahan layanan tetap ada
  di grup Bendahara dengan middleware autentikasi, role, dan `finance.manage`.
- Tampilan Rekap mempertahankan laporan keuangan PBI-23 dari `main` serta tab
  navigasi Tunggakan PBI-21. Fitur Layanan PBI-24 dan pengujiannya ikut dari `main`.
- Seluruh suite Unit/Feature setelah integrasi: **160 tes, 1.158 assertion lulus**,
  termasuk pengujian tunggakan, rekap keuangan, dan pengelolaan layanan.
- Dusk setelah integrasi: **7 tes, 148 assertion lulus**, tanpa failure/error/skip,
  melalui `php artisan dusk --group=PBI-22 --browse`. Laporan JUnit tersimpan
  lokal di `tests/Browser/artifacts/junit-PBI-22-integrasi-main.xml` dan diabaikan
  Git. Hash file `.env` sebelum/sesudah pengujian tetap sama.
- Percobaan browser sempat tertahan karena DNS CDN Alpine.js gagal; setelah
  koneksi CDN kembali memberi HTTP 200, satu tes login/alur pembuka diverifikasi
  dan seluruh paket Dusk dijalankan ulang sampai lulus. Tidak ada langkah login
  atau assertion yang dilewati untuk mengatasi masalah koneksi tersebut.

`main` membawa migration tabel `expenses` serta status layanan pada `water_meters`
dan tabel `service_status_logs`. Pengujian menjalankannya pada database tes saja.
Untuk database kerja yang belum memiliki perubahan tersebut, jalankan
`php artisan migrate` saat menyiapkan aplikasi; jangan memakai `migrate:fresh`.
