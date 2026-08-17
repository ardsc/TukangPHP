# Deploy TukangPHP

Menaikkan aplikasi ke server, plus environment test yang dipakai framework ini sendiri.

- [Checklist produksi](#checklist-produksi)
- [Apache](#apache)
- [Nginx](#nginx)
- [Keamanan berkas](#keamanan-berkas)
- [Deploy lewat FTP](#deploy-lewat-ftp)
- [Beberapa environment](#beberapa-environment)
- [Memantau error](#memantau-error)
- [Environment test](#environment-test)

---

## Checklist produksi

Lakukan berurutan sebelum aplikasi dibuka untuk umum.

**1. Matikan mode debug**

```php
const APP_DEBUG = false;
```

Kalau lupa, tiap error 500 akan menampilkan path berkas, SQL yang gagal, dan stack trace lengkap ke siapa pun yang memicunya.

Cek dengan memanggil endpoint yang pasti error:

```bash
curl -H 'Accept: application/json' https://api.contoh.id/route-yang-tidak-ada
# {"message":"Not Found","status":404,"id":"…"}      <- benar
```

Kalau muncul blok `"debug"`, `APP_DEBUG` masih `true`.

**2. Pastikan `.htaccess` ikut terkirim**

Berkas berawalan titik sering tidak ikut waktu upload karena tersembunyi di FTP client. Padahal di situ letak proteksi log dan berkas database.

```bash
curl -o /dev/null -w '%{http_code}\n' https://api.contoh.id/storage/logs/error-2026-08-17.log
# 403     <- benar
# 200     <- log kamu bisa diunduh siapa saja
```

**3. Izin folder**

```bash
chmod -R 775 storage tmp
```

Yang perlu bisa ditulisi hanya `storage/` dan `tmp/`. Sisanya cukup baca.

**4. Sesuaikan `BASE_URL`**

```php
const BASE_URL = 'https://api.contoh.id';
```

Salah di sini bikin `STORAGE_URL` menunjuk domain yang keliru, jadi semua URL berkas upload rusak.

**5. Batasi CORS**

Kalau API dipakai browser, jangan biarkan `['*']` di produksi:

```php
const CORS = [
    'origins' => ['https://app.contoh.id'],
    'credentials' => true,
    …
];
```

**6. Periksa ekstensi PHP**

```bash
php -m | grep -E 'PDO|pdo_|fileinfo'
```

Butuh `PDO`, driver database yang dipakai, dan `fileinfo` kalau ada upload.

**7. Uji tiga endpoint**

```bash
curl -i https://api.contoh.id/                       # route utama
curl -i https://api.contoh.id/tidak-ada              # 404 tanpa detail
curl -i -X POST https://api.contoh.id/route-get      # 405 + header Allow
```

---

## Apache

`.htaccess` sudah disertakan dan tidak perlu diubah. Yang dibutuhkan:

- `mod_rewrite` aktif
- `AllowOverride All` untuk folder aplikasi

```apache
<Directory /var/www/api.contoh.id>
    AllowOverride All
    Require all granted
</Directory>
```

Kalau `AllowOverride None`, `.htaccess` diabaikan diam-diam — routing tidak jalan **dan** proteksi berkas hilang. Ini gagal tanpa pesan, jadi selalu diuji dengan langkah 2 di checklist.

### Dipasang di subfolder

Framework menangani `https://host/nama_project/...` secara otomatis; `Request::base()` memotong bagian subfoldernya. Tidak ada yang perlu dikonfigurasi.

### Setelah menambah ekstensi PHP

mod_php memuat ekstensi **sekali saja**, waktu Apache start. Kalau ekstensi dipasang setelah Apache jalan, `php -m` di CLI menunjukkan ada tapi request lewat browser tetap kena `could not find driver`:

```bash
apachectl -k graceful
```

Verifikasinya lewat request HTTP betulan, bukan lewat CLI — karena CLI-nya justru yang menipu.

---

## Nginx

`.htaccess` **tidak dibaca** nginx. Aturannya harus diterjemahkan, kalau tidak log dan berkas database bisa diunduh siapa saja.

```nginx
server {
    listen 80;
    server_name api.contoh.id;
    root /var/www/api.contoh.id;

    index index.php;

    # front controller
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php7.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    # --- padanan proteksi .htaccess ---

    location ~ ^/(core|routes|tests|container)/     { deny all; }
    location ~ ^/storage/logs/                      { deny all; }
    location ~ ^/tmp/                               { deny all; }
    location ~ ^/config(\.example)?\.php$           { deny all; }
    location ~ \.(sqlite|sqlite3|db|log|sh|ini|md)$ { deny all; }

    # berkas unggahan tidak boleh dieksekusi
    location ~ ^/(storage|tmp)/.*\.(php|phtml|php[0-9]|phar|pl|py|cgi)$ { deny all; }
}
```

Urutan `location` di nginx tidak seperti Apache — blok regex dievaluasi berdasarkan kecocokan, bukan urutan penulisan. Setelah pasang, **uji satu per satu**:

```bash
for p in /storage/logs/error-2026-08-17.log /storage/tukang.sqlite \
         /core/classes/DB.php /config.php; do
    printf '%-40s ' "$p"
    curl -s -o /dev/null -w '%{http_code}\n' "https://api.contoh.id$p"
done
# semua harus 403 atau 404
```

### Cara yang lebih tahan banting

Daripada bergantung pada konfigurasi web server, pindahkan yang sensitif ke luar document root:

```php
const LOG_PATH = __DIR__ . '/../tukang-logs';

const DATABASE = [
    'default' => [
        'driver' => 'sqlite',
        'database' => __DIR__ . '/../tukang-data/app.sqlite',
    ],
];
```

Dengan begitu tidak ada yang perlu diblokir, dan salah konfigurasi web server tidak lagi berakibat kebocoran. Ini yang direkomendasikan kalau kamu punya kendali atas struktur folder di server.

---

## Keamanan berkas

Front controller memakai `RewriteCond %{REQUEST_FILENAME} !-f`, artinya **berkas yang benar-benar ada di disk dilayani langsung web server**, tidak lewat `index.php`. Tanpa penjagaan, `storage/logs/error-*.log` (berisi stack trace, path berkas, dan SQL lengkap) serta `storage/*.sqlite` bisa diunduh siapa saja — yang membuat mode produksi jadi percuma.

`.htaccess` menutup itu:

```apache
RewriteRule ^(core|routes|tests|container)/ - [F,L]
RewriteRule ^storage/logs/ - [F,L]
RewriteRule ^tmp/ - [F,L]
RewriteRule ^config(\.example)?\.php$ - [F,L]
RewriteRule \.(sqlite|sqlite3|db|log|sh|ini|md)$ - [F,L]
RewriteRule ^(storage|tmp)/.*\.(php|phtml|phps|php[0-9]|phar|pl|py|cgi|shtml|htaccess)$ - [F,L]
```

`storage/` sendiri sengaja tetap terbuka karena `STORAGE_URL` memang untuk menyajikan berkas upload — yang ditutup hanya isinya yang sensitif, plus larangan mengeksekusi `.php` di sana.

Server bawaan PHP (`php -S … index.php`) melewatkan semua request ke `index.php`, jadi tidak pernah menyajikan berkas nyata — aman secara kebetulan, tapi **jangan dipakai di produksi**: single-threaded dan tidak dirancang untuk itu.

---

## Deploy lewat FTP

Kondisi yang umum di server warisan. Yang perlu diperhatikan:

**Berkas yang di-upload:**

```
.htaccess          <- sering terlewat, pastikan FTP client menampilkan berkas tersembunyi
index.php
config.php         <- versi server, bukan versi lokal
core/
routes/
storage/           <- folder saja, isinya tidak perlu
tmp/               <- folder saja
```

**Yang tidak perlu naik:** `docs/`, `tests/`, `container/`, `config.example.php`, `README.md`.

**`config.php` jangan ditimpa** kalau di server sudah ada versinya sendiri dengan kredensial berbeda. Kesalahan paling sering: menyalin `config.php` lokal (SQLite, `APP_DEBUG = true`) ke server.

**Urutan aman saat memperbarui:** upload `core/` dan `routes/` dulu, `index.php` terakhir. Kalau ada yang gagal di tengah, front controller lama masih menunjuk kode lama yang utuh.

---

## Beberapa environment

`APP_DEBUG` bisa dibaca dari environment variable, jadi satu kode bisa dipakai dua mode tanpa mengedit berkas:

```php
define('APP_DEBUG', false === getenv('APP_DEBUG')
    ? false
    : filter_var(getenv('APP_DEBUG'), FILTER_VALIDATE_BOOLEAN));
```

Defaultnya `false` — kalau environment variable-nya tidak diset, server berperilaku sebagai produksi. Cara ini yang dipakai `container/serve.sh` untuk menjalankan dua server dari kode yang sama persis: `:8080` dengan `APP_DEBUG=1` dan `:8081` dengan `APP_DEBUG=0`.

Untuk kredensial database, pola yang sama berlaku:

```php
const DATABASE = [
    'default' => [
        'driver' => 'mysql',
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'username' => getenv('DB_USER') ?: 'root',
        'password' => getenv('DB_PASS') ?: '',
        'database' => getenv('DB_NAME') ?: 'katalog',
    ],
];
```

Di Apache, environment variable diset lewat `SetEnv` di vhost.

---

## Memantau error

Log ada di `storage/logs/`, satu berkas per hari per saluran:

```
storage/logs/error-2026-08-17.log
storage/logs/akses-2026-08-17.log     <- kalau kamu menulisnya sendiri
```

Log **selalu lengkap**, di mode debug maupun produksi. Yang dibatasi mode hanya apa yang dilihat klien.

Tiap response error membawa `id`, juga di header `X-Error-Id`. Kalau ada yang melapor error, minta id-nya:

```bash
grep -A20 53175a8f22054421 storage/logs/error-*.log
```

Isi satu entri: waktu, id, status, method + URI, IP, jenis exception, pesan, `file:line`, SQL + binding (kalau error database), stack trace, dan rantai `previous`.

### Rotasi log

Tidak ada rotasi otomatis. Berkas per hari sudah membatasi ukurannya, tapi jumlah berkasnya tumbuh terus. Kalau ada cron:

```bash
find /var/www/api.contoh.id/storage/logs -name '*.log' -mtime +30 -delete
```

Kalau tidak ada akses cron, hapus manual sesekali — atau tambahkan pembersihan di skrip yang memang sudah jalan rutin.

---

## Environment test

Framework ini diuji di **Apple Container** (bukan Docker), tiga container:

| Container | Image | Untuk |
| --- | --- | --- |
| `php72` | `php:7.2-apache` | Menjalankan TukangPHP |
| `mysql` | `mysql:8.0` | Driver MySQL |
| `postgresql` | `postgres:16` | Driver PostgreSQL |

SQLite tidak butuh container sendiri — berbasis berkas, diuji langsung di `php72`.

```bash
sh container/setup.sh    # siapkan container, ekstensi, database, jaringan
sh container/test.sh     # cek environment -> nyalakan server -> jalankan test
```

`setup.sh` idempotent dan **tidak membubarkan container yang sudah ada** — kalau `php72` juga dipakai project lain, dia hanya menambal yang kurang.

### Tiga jebakan yang ditangani setup.sh

**1. `pdo_pgsql` tidak ada di image `php:7.2-apache`.** Dikompilasi otomatis (`libpq-dev` + `docker-php-ext-install`, sekitar dua menit). Debian buster-nya sudah pensiun, jadi apt harus mengarah ke `archive.debian.org`. `container/Dockerfile` menyediakan versi image yang bersih kalau mau rebuild dari nol.

**2. DNS antar container butuh hak admin.** `container system dns create` minta password, jadi `setup.sh` menulis IP `mysql` dan `postgresql` ke `/etc/hosts` milik `php72`. Efeknya sama tanpa sudo. **IP bisa berubah kalau container dibuat ulang** — jalankan `setup.sh` lagi.

**3. MySQL 8 default-nya `caching_sha2_password`,** yang belum dikenal mysqlnd PHP 7.2. `setup.sh` memaksa user `root` memakai `mysql_native_password`.

Ditambah satu lagi: setelah memasang ekstensi, `setup.sh` melakukan `apachectl -k graceful` lalu memverifikasinya lewat request HTTP betulan — karena `php -m` di CLI akan bilang "ada" padahal Apache belum memuatnya.

### Isi suite

| Berkas | Isi |
| --- | --- |
| `tests/lib.php` | Harness assertion, tanpa dependency |
| `tests/core.php` | Autoload, bootstrap, Validator, Cors, Upload, transaksi |
| `tests/database.php` | Layer database — skenario sama dijalankan di ketiga driver |
| `tests/http.php` | Route `/contoh` lewat HTTP: status, Content-Type, isi, dua mode error handler, negosiasi Accept, proteksi berkas |
| `tests/run.php` | Menjalankan semuanya, satu proses per suite |

233 test. Kegagalan dilaporkan per berkas/route, bukan sebagai satu angka total.

Test proteksi berkas hanya berjalan lewat Apache — server bawaan PHP tidak membaca `.htaccess`, jadi di sana test-nya tidak ada artinya. `container/test.sh` mengisi `TEST_APACHE_URL` otomatis kalau Apache terdeteksi jalan.

### Menjalankan sebagian

```bash
container exec php72 sh -c 'cd /var/www/html/simple_php_framework && php tests/database.php'
```

Atau bandingkan dua mode error handler dengan mengarahkan URL-nya:

```bash
TEST_PROD_URL=http://127.0.0.1:8080 php tests/http.php   # produksi diarahkan ke server debug
```

Test kebocoran akan merah — itu memang yang diharapkan, dan cara cepat memastikan test-nya masih berfungsi.
