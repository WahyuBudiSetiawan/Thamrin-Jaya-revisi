# Portal PT Thamrin Jaya Group

Portal profil perusahaan dan CMS untuk mengelola enam unit usaha PT Thamrin Jaya Group dalam satu tempat. Setiap unit memiliki halaman profil, katalog, proses, informasi kontak, dan pengelolaan inquiry masing-masing.

## Pratinjau

![Pratinjau halaman utama Portal PT Thamrin Jaya Group](docs/assets/homepage-preview.jpg)

*Tampilan area hero halaman utama dari lingkungan lokal. Konten dan gambar dapat berubah sesuai data CMS.*

## Fitur

### Portal publik

- Halaman utama sebagai pintu masuk ke enam unit usaha.
- Profil perusahaan dengan layanan, produk, keunggulan, proses, galeri, serta informasi kontak.
- Formulir inquiry yang terhubung ke unit usaha terkait.
- Tampilan responsif untuk desktop dan perangkat seluler.

### CMS administrator

- Kelola profil, foto kartu, banner, warna identitas, status publikasi, serta kontak tiap unit.
- Tambah dan susun katalog produk, keunggulan, proses, galeri aset, dan konten profil.
- Kelola inbox inquiry: filter, baca, ubah status, balas melalui aplikasi email, atau hapus.
- Kelola akun administrator dan ganti password.

## Teknologi

| Area | Teknologi |
| --- | --- |
| Backend | PHP 8.5, Laravel 13 |
| Tampilan | Blade, Tailwind CSS 4 |
| Asset bundling | Vite 8, Node.js 24 |
| Database lokal | SQLite |
| Database produksi | SQLite atau MySQL |

## Menjalankan proyek

Gunakan PHP 8.5 dan Node.js 24 agar selaras dengan lingkungan yang digunakan untuk lock file.

```bash
composer dev
```

Buka `http://localhost:8000`. Portal publik tersedia di `/`, login administrator di `/login`, dan CMS di `/admin`.

## Instalasi baru

```bash
composer install
cp .env.example .env
php artisan key:generate
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate --seed
php artisan storage:link
npm ci
npm run build
php artisan admin:create admin@example.com
```

Ganti `admin@example.com` dengan alamat administrator yang sebenarnya. Perintah `admin:create` meminta password minimal 12 karakter yang berisi huruf dan angka. Opsi `--generate` membuat password acak dan menampilkannya satu kali. Perintah ini menolak menimpa akun yang sudah ada; tidak ada password default atau pendaftaran publik.

Sebagai alternatif, admin dapat dibuat melalui seeder dengan mengisi `ADMIN_SEED_NAME`, `ADMIN_SEED_EMAIL`, dan `ADMIN_SEED_PASSWORD` pada `.env` sebelum menjalankan `php artisan migrate --seed`. Password harus minimal 12 karakter dan berisi huruf serta angka. Seeder hanya berjalan di lingkungan `local` atau `testing`, melewati pembuatan jika email dan password kosong, serta tidak mengubah atau menaikkan hak akses akun yang sudah ada. Jangan commit kredensial ke repository. Gunakan salah satu cara pembuatan admin, bukan keduanya dengan email yang sama.

## Konten dan media

Seeder menyediakan konten demonstrasi dan ilustrasi SVG lokal—bukan pengganti informasi resmi perusahaan. Beberapa informasi kontak sengaja kosong. Verifikasi dan perbarui materi melalui CMS sebelum digunakan untuk publikasi.

Upload gambar menerima JPG, PNG, atau WebP hingga 5 MB dan disimpan pada disk `public`. Sesuaikan `upload_max_filesize` dan `post_max_size` PHP bila diperlukan. Pastikan `public/storage` terhubung melalui `php artisan storage:link`. File lama dibersihkan saat media diganti atau dihapus.

## Email dan MySQL

Untuk lingkungan lokal, `MAIL_MAILER=log` menulis tautan reset password ke `storage/logs/laravel.log`, bukan mengirimkannya. Untuk email sungguhan, konfigurasi mailer/SMTP dan `MAIL_FROM_ADDRESS` pada `.env`. Tetapkan `APP_URL` sesuai domain agar tautan yang dikirim benar.

Untuk menggunakan MySQL, buat database kosong dan atur `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, serta `DB_PASSWORD` pada `.env`, kemudian jalankan:

```bash
php artisan migrate --seed
```

Migrasi membuat struktur database baru; data SQLite tidak dipindahkan otomatis. MySQL belum diverifikasi di lingkungan lokal proyek ini.

## Pemeriksaan

```bash
php artisan test --compact
vendor/bin/pint --format agent
npm run build
```

Tes mencakup portal unit usaha, isolasi katalog dan inquiry, hak akses administrator, autentikasi dan reset password, pembatasan request, CRUD konten, upload, serta pengelolaan inbox.

## Sebelum publikasi

- Ganti seluruh konten demonstrasi dengan informasi dan kontak resmi yang telah diverifikasi.
- Konfigurasikan database, mailer, domain, dan `APP_URL` untuk lingkungan produksi.
- Gunakan HTTPS dan set `APP_DEBUG=false`.
- Arahkan document root web server ke direktori `public`.
- Jangan commit file `.env`, password, atau kredensial lain.
