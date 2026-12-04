# TOPANG+ — Sistem Pengelolaan & Peminjaman Sarpras

Aplikasi peminjaman sarana dan prasarana Bapekom PU Wilayah VI Surabaya (`topang.bapekom6sby.com`).

## Stack & Persyaratan Sistem

- **Framework:** Laravel `^12.0` (`v12.75.0`)
- **PHP:** `^8.3` (diuji pada PHP `8.3.21` lokal Laragon dan kompatibel penuh dengan **PHP 8.5 / `ea-php85`** di cPanel)
- **Database:** MySQL / MariaDB
- **Export Excel:** `maatwebsite/excel ^4.0` (`phpoffice/phpspreadsheet ^5.12`)
- **Export PDF:** `barryvdh/laravel-dompdf ^3.1` (`dompdf/dompdf ^3.1`)
- **Autentikasi & API:** `laravel/sanctum ^4.0`, `laravel/breeze ^2.3`
- **Testing:** `phpunit/phpunit ^11.5`, `nunomaduro/collision ^8.6`
- **Ekstensi PHP Wajib (Server & Lokal):** `pdo_mysql`, `mbstring`, `xml`, `dom`, `zip`, `gd`, `fileinfo`, `openssl`, `curl`, `bcmath`, `intl`

## Pengembangan Lokal

```powershell
composer install
php artisan optimize:clear
```

> **Catatan Windows SSL Git:** Jika perintah remote Git terkena error `schannel: SEC_E_UNTRUSTED_ROOT`, gunakan:
> ```powershell
> git -c http.sslBackend=openssl push -u origin <branch>
> ```

## Menjalankan Automated Tests (Aman untuk Database Development)

Seluruh feature test proyek menggunakan trait `DatabaseTransactions` terhadap database MySQL lokal sehingga tidak menghapus data development. **Jangan** menjalankan seluruh direktori `tests/Feature/Auth` atau `ProfileTest` secara massal karena file bawaan Breeze menggunakan `RefreshDatabase`.

Jalankan suite test proyek dengan perintah berikut:

```powershell
php vendor/bin/phpunit tests/Feature/PropertyAvailabilityTest.php tests/Feature/AdminTransactionsPaginationTest.php tests/Feature/DashboardAccuracyTest.php tests/Feature/ExportsAndPdfTest.php
```

Cakupan suite test:
- `PropertyAvailabilityTest`: Validasi ketersediaan ruangan, overlap tanggal & jam fasilitas, peak daily usage multi-unit, pencegahan double-booking server-side.
- `AdminTransactionsPaginationTest`: Server-side DataTables `/transactions/data`, lazy-loaded modals detail & rooms, otorisasi role admin.
- `DashboardAccuracyTest`: Akurasi stok properti aktif, transaksi approved hari ini, dan clamping perhitungan transaksi lintas bulan/tahun.
- `ExportsAndPdfTest`: Seluruh 7 class export Excel (`app/Exports/`), generasi PDF E-Ticket (`DomPDF`), dan format rentang tanggal 1 hari Carbon 3 pada halaman kamar terpakai.

## Panduan Deploy ke cPanel (`ea-php85`)

> **Penting:** Jangan pernah menjalankan `git clean` atau menghapus `public/error_log` maupun direktori untracked `public/uploads/` di server produksi (`~/public_html/topang.bapekom6sby.com/pengelolaan_sarpras`).

1. **Verifikasi ekstensi `ea-php85` di cPanel Terminal/SSH:**
   ```bash
   /usr/local/bin/ea-php85 -v
   /usr/local/bin/ea-php85 -m | grep -E 'pdo_mysql|mbstring|xml|zip|gd|dom|fileinfo|openssl|curl|bcmath|intl'
   ```
2. **Pull & install dependensi dengan PHP 8.5:**
   ```bash
   cd ~/public_html/topang.bapekom6sby.com/pengelolaan_sarpras
   /usr/local/bin/ea-php83 artisan down --retry=60
   git fetch origin
   git pull origin main
   /usr/local/bin/ea-php85 ~/composer.phar install --no-dev --optimize-autoloader --no-interaction
   /usr/local/bin/ea-php85 artisan optimize:clear
   /usr/local/bin/ea-php85 artisan config:cache
   /usr/local/bin/ea-php85 artisan route:cache
   /usr/local/bin/ea-php85 artisan view:cache
   ```
3. **Switch versi PHP di cPanel → MultiPHP Manager** untuk domain `topang.bapekom6sby.com` ke **`ea-php85`** (memperbarui handler di `public/.htaccess` ke `ea-php85___lsphp`).
4. **Aktifkan kembali aplikasi:**
   ```bash
   /usr/local/bin/ea-php85 artisan up
   ```

### Rollback Cepat (Jika Diperlukan)

1. Ubah kembali MultiPHP Manager domain ke **`ea-php83`**.
2. Kembalikan ke commit stabil Laravel 10 sebelumnya (`57953d3`) tanpa `git clean`:
   ```bash
   cd ~/public_html/topang.bapekom6sby.com/pengelolaan_sarpras
   /usr/local/bin/ea-php83 artisan down --retry=60
   git checkout 57953d3
   /usr/local/bin/ea-php83 ~/composer.phar install --no-dev --optimize-autoloader --no-interaction
   /usr/local/bin/ea-php83 artisan optimize:clear
   /usr/local/bin/ea-php83 artisan up
   ```
