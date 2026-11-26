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
- [Firebird](#firebird)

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

Framework ini diuji di **Apple Container** (bukan Docker), lima container:

| Container | Image | Untuk |
| --- | --- | --- |
| `php72` | `php:7.2-apache` | Menjalankan TukangPHP |
| `mysql` | `mysql:8.0` | Driver MySQL |
| `postgresql` | `postgres:16` | Driver PostgreSQL |
| `firebird25` | `jacobalberty/firebird:2.5-sc` | Driver Firebird 2.5 |
| `firebird30` | `jacobalberty/firebird:3.0` | Driver Firebird 3.0 |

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

Untuk `pdo_firebird`, lihat [Firebird → Compile `pdo_firebird`](#compile-pdo_firebird) di bawah — jebakannya beda lagi, jadi dipisah sendiri.

### Isi suite

| Berkas | Isi |
| --- | --- |
| `tests/lib.php` | Harness assertion, tanpa dependency |
| `tests/core.php` | Autoload, bootstrap, Validator, Cors, Upload, transaksi |
| `tests/database.php` | Layer database — skenario sama dijalankan di kelima driver (sqlite, mysql, pgsql, firebird 2.5, firebird 3.0) |
| `tests/http.php` | Route `/contoh` lewat HTTP: status, Content-Type, isi, dua mode error handler, negosiasi Accept, proteksi berkas |
| `tests/run.php` | Menjalankan semuanya, satu proses per suite |

312 test. Kegagalan dilaporkan per berkas/route, bukan sebagai satu angka total.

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

---

## Firebird

Dukungan Firebird (2.5 dan 3.0, satu jalur kode yang sama — lihat `core/classes/DB.php`/`QueryBuilder.php`/`Schema.php`) lewat `pdo_firebird`. Semua yang tertulis di bawah ini **sudah diverifikasi langsung** terhadap server Firebird 2.5.9 dan 3.0.10 sungguhan, bukan dari dokumentasi PDO — jadi anggap ini daftar jebakan yang sudah kejadian, bukan tebakan.

### Compile `pdo_firebird`

Sama seperti `pdo_pgsql`, image `php:7.2-apache` tidak membawa `pdo_firebird` bawaan:

```bash
apt-get update
apt-get install -y firebird-dev libfbclient2   # klien Firebird, dari archive.debian.org
docker-php-ext-install pdo_firebird
docker-php-ext-enable pdo_firebird
apachectl -k graceful                          # kalau jalan lewat Apache, bukan php -S
```

Paket `firebird-dev`/`libfbclient2` di Debian buster itu klien **Firebird 3.0**, tapi tetap kompatibel dipakai konek ke server 2.5 — sudah dites langsung, bukan cuma diasumsikan (bug rollback di bawah juga direproduksi di kedua versi server dengan klien yang sama, jadi bukan soal mismatch versi).

Kalau container Firebird-nya terpisah dari container PHP (pola yang sama seperti `mysql`/`postgresql`), tambahkan IP-nya ke `/etc/hosts` milik container PHP — DNS antar container butuh hak admin, sama seperti dijelaskan di [tiga jebakan setup.sh](#tiga-jebakan-yang-ditangani-setupsh) di atas.

### Batasan yang dikonfirmasi (bukan sekadar catatan kaki)

**1. `DB::transaction()` tidak didukung — akan `throw DatabaseException`.**

`pdo_firebird` punya bug: `PDO::rollBack()` **tidak benar-benar membatalkan perubahan**. Direproduksi dua kali, di Firebird 2.5.9 maupun 3.0.10 (klien sama di kedua kasus) — jadi bukan soal versi klien/server yang tidak cocok, ini bug nyata di ekstensinya. Insert yang di-`rollBack()` tetap muncul di query berikutnya, bahkan dari koneksi baru. Sempat juga ditemukan transaksi yang "sudah di-rollback" ternyata masih menahan lock di server sampai koneksinya benar-benar ditutup paksa.

Konsekuensinya: `DB::transaction($callback, $con)` langsung melempar `DatabaseException` di awal kalau `$con` firebird, tanpa menjalankan `$callback` sama sekali. Operasi satuan (`insert()`, `update()`, `delete()`, `insertGetId()`) tetap aman — sudah diverifikasi persist dengan benar walau `$pdo->inTransaction()` otomatis jadi `true` setelah statement pertama (Firebird selalu berjalan di dalam transaksi implisit; auto-commit terjadi saat koneksi ditutup di akhir request, bukan per-statement).

**2. `DB::lastInsertId($con)` tanpa argumen kedua juga `throw`.**

`pdo_firebird` sendiri tidak mengimplementasikan `PDO::lastInsertId()` sama sekali (`SQLSTATE[IM001]`). Firebird juga tidak punya padanan `lastval()` PostgreSQL yang session-scoped — generator (`GEN_ID`) itu global, bukan per-sesi. Jadi:

- Selalu pakai `insertGetId()` untuk kasus normal — itu pakai `INSERT ... RETURNING`, tidak bergantung `lastInsertId()` sama sekali.
- Kalau memang butuh `DB::lastInsertId()` langsung, wajib sebut nama generator-nya: `DB::lastInsertId($con, DB::sequenceName($table, 'id', $con))`.

**3. Tidak ada `CREATE TABLE IF NOT EXISTS` / `DROP TABLE IF EXISTS` sama sekali.**

Dikonfirmasi gagal (`-104 Token unknown`) di Firebird 2.5 **maupun** 3.0 — bukan cuma keterbatasan versi lama. `Schema::create()`/`Schema::drop()` sudah menangani ini dengan mengecek lewat `Schema::hasTable()` di PHP dulu. Kalau menulis DDL mentah sendiri di luar `Schema`, cek eksistensinya manual juga.

**4. Identifier tanpa kutip dilipat jadi UPPERCASE.**

Ini yang paling gampang bikin bingung kalau tidak tahu. `Schema::create()` selalu men-quote identifier (huruf kecil apa adanya, sama seperti perlakuan untuk sqlite/pgsql), jadi tabel/kolom yang dibuat lewat `Schema` otomatis konsisten dan `QueryBuilder` (yang juga selalu men-quote) akan menemukannya tanpa masalah.

Yang perlu hati-hati: **SQL mentah** lewat `DB::sql()`/`DB::fetchAll()`/`whereRaw()` — itu tidak melalui `DB::quote()` otomatis, jadi identifier yang ditulis tanpa kutip di sana dicocokkan Firebird dengan aturan uppercase-nya sendiri:

```php
// tabel 'produk' dibuat lewat Schema::create() -> tersimpan sebagai "produk" (quoted, huruf kecil)
DB::fetchAll('SELECT nama FROM produk WHERE ...', [], $con);        // SALAH di firebird: Firebird nyari PRODUK, ora ketemu
DB::fetchAll('SELECT nama FROM "produk" WHERE ...', [], $con);      // BENER: kutip nyocokna huruf asline
```

**Konek ke database Firebird yang SUDAH ADA** (kasus paling umum — aplikasi legacy) itu kebalikannya: tabel-tabel lama biasanya dibuat tanpa kutip, jadi namanya UPPERCASE di katalog. Tulis nama tabel/kolomnya **persis UPPERCASE** waktu memanggil `DB::table()`/`where()`/dst (atau raw SQL tanpa kutip, karena Firebird toh akan melipatnya ke uppercase juga):

```php
// tabel lawas EBUD_KONTRAK, dibuat tanpa kutip -> tersimpan UPPERCASE
DB::table('EBUD_KONTRAK', $con)->where('STATUS', 'aktif')->get();   // BENER
DB::table('ebud_kontrak', $con)->get();                             // SALAH: dikutip huruf kecil, ora ketemu tabel aslin
```

**5. `AVG()` pada kolom `INTEGER` melakukan pembagian bilangan bulat.**

`AVG(kolom_integer)` di Firebird membulatkan ke bawah (`50 / 4` jadi `12`, bukan `12.5`) — tiga driver lain otomatis mempromosikan ke desimal. `QueryBuilder::aggregate()` sudah menangani ini (cast eksplisit ke `DOUBLE PRECISION` khusus untuk `AVG` di firebird), jadi `->avg()` tetap konsisten. SQL mentah yang menulis `AVG()` sendiri di luar query builder perlu `CAST` manual.

**6. Charset harus disetel sesuai database aslinya.**

Banyak database Firebird lawas (aplikasi Delphi/ERP era 2000-an, umum di Indonesia) memakai `WIN1252` atau `NONE`, bukan `UTF8`. Config Firebird punya key `charset` (sama pola seperti `charset` di config mysql) — kalau salah setel, teks berbahasa Indonesia yang mengandung karakter di luar ASCII bisa rusak diam-diam.

```php
'firebird' => [
    'driver' => 'firebird',
    'host' => '127.0.0.1',
    'port' => 3050,
    'username' => 'SYSDBA',
    'password' => '...',
    'database' => '/path/menyang/APLIKASI.FDB',
    'charset' => 'WIN1252', // cek charset asli database, jangan asal UTF8
],
```

**7. Integer ke kolom `NUMERIC`/`DECIMAL`: bug driver, sudah ditangani di `DB::bindParam()`.**

`pdo_firebird` mengirim `PDO::PARAM_INT` mentah tanpa memperhitungkan skala kolom: `150000` di `NUMERIC(15,2)` tersimpan `1500.00`, tanpa error. Parameter di `WHERE` ikut salah, jadi `update()`/`delete()` bisa mengenai baris yang keliru. Terbukti di PHP 7.2 dan 8.5.13 dengan Firebird 2.5 dan 3.0. Query lewat `DB`/`QueryBuilder` sekarang mengirim integer sebagai string, sehingga server yang mengonversi.

- Kalau memakai PDO langsung (`DB::connection()`), **jangan pakai `PDO::PARAM_INT`**; kirim sebagai string.
- Data nominal yang pernah ditulis sebagai integer lewat versi lama **harus diperiksa**. Perbaikan ini tidak mengubah data yang sudah tersimpan.

**8. Desimal ke kolom bulat dibulatkan diam-diam.**

`'15.5'` ke `INTEGER` tersimpan `16`. Parameter `WHERE` juga dibulatkan: `where('stok', '<', '10.4')` diperlakukan sebagai `< 10`. Validasi tipenya di aplikasi (`Validator`) sebelum query.
