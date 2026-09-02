# Referensi TukangPHP

Seluruh class dan method, satu per satu. Untuk belajar dari nol, mulai dari [Panduan](panduan.md).

Semua pustaka berupa **class dengan static method**, dimuat lewat autoloader. Yang tetap fungsi biasa hanya helper kecil.

- [Peta API](#peta-api)
- [Konfigurasi](#konfigurasi)
- [Routing](#routing)
- [Request](#request)
- [Response](#response)
- [Validator](#validator)
- [DB](#db)
- [QueryBuilder](#querybuilder)
- [Schema](#schema)
- [Upload](#upload)
- [Cors](#cors)
- [ErrorHandler](#errorhandler)
- [Log](#log)
- [Exception](#exception)
- [Helper](#helper)
- [Autoload dan bootstrap](#autoload-dan-bootstrap)

---

## Peta API

| Class | Untuk apa |
| --- | --- |
| `Config` | Baca konstanta `config.php` |
| `Router` | Resolusi URL, ruas dinamis, dispatch |
| `Request` | Baca request, validasi |
| `Response` | Kirim response, negosiasi `Accept` |
| `Validator` | Jalankan aturan validasi, daftarkan aturan baru |
| `DB` | Koneksi, query mentah, query builder |
| `QueryBuilder` | Hasil dari `DB::table()` |
| `Schema` | Bikin/hapus tabel lintas driver |
| `Upload` | Terima berkas upload dengan aman |
| `Cors` | Header CORS + preflight |
| `ErrorHandler` | Tangkap & render error |
| `Log` | Tulis ke `storage/logs/` |

Patokan pembagian class vs fungsi: kalau perlu menyimpan state, punya kerabat yang saling terkait, atau bakal tumbuh — jadi class. Kalau cuma satu operasi pendek tanpa state — cukup fungsi.

---

## Konfigurasi

Semua konfigurasi berupa konstanta di `config.php`.

| Konstanta | Wajib | Arti |
| --- | --- | --- |
| `APP_DIR` | ya | Folder route, biasanya `__DIR__ . '/routes'` |
| `BASE_URL` | ya | URL dasar, dipakai `STORAGE_URL` |
| `APP_DEBUG` | tidak | `true` = tampilkan detail error. Default **`false`** |
| `DATABASE` | ya | Daftar koneksi |
| `CORS` | tidak | Setelan CORS; ada default aman |
| `STORAGE_PATH` | ya | Folder berkas permanen |
| `STORAGE_URL` | ya | URL publik untuk `STORAGE_PATH` |
| `TEMP_PATH` | ya | Folder berkas sementara |
| `LOG_PATH` | tidak | Folder log. Default `storage/logs` |

`APP_DEBUG` defaultnya `false` kalau tidak didefinisikan — lebih baik lupa menyalakan debug daripada lupa mematikannya di server.

### Class `Config`

| Method | Kembalian |
| --- | --- |
| `Config::get($nama, $default = null)` | Nilai konstanta, atau `$default` |
| `Config::debug()` | `bool` — status `APP_DEBUG` |
| `Config::basePath()` | Path akar project |
| `Config::appDir()` | `APP_DIR` tanpa garis miring di akhir |
| `Config::logPath()` | Folder log |
| `Config::database($con = 'default')` | Setelan koneksi yang sudah dinormalkan |
| `Config::connections()` | Daftar nama koneksi |
| `Config::forget()` | Kosongkan cache setelan koneksi |

`Config::database()` mengisi default, menormalkan nama driver (`postgres` → `pgsql`, `mariadb` → `mysql`), dan melempar `DatabaseException` untuk driver yang tidak didukung. Hasilnya di-cache per request.

---

## Routing

URL dipetakan ke path berkas di dalam `APP_DIR`. Tidak ada daftar route.

Syarat sebuah berkas jadi route — kalau salah satu tidak terpenuhi, **404**:

1. `return` sebuah Closure
2. Ada docblock `@method` tepat di atas Closure
3. Method di docblock cocok dengan method request

```php
/**
* @method GET|POST
*/
return function () { … };
```

Method tidak cocok → **405** + header `Allow`. `HEAD` otomatis dilayani route `@method GET`.

Method bisa di-override lewat field `_method` atau header `X-HTTP-Method-Override`.

### Ruas dinamis

Berkas atau folder bernama `[nama]` menangkap satu ruas.

```
routes/produk/[id].php               ->  /produk/42
routes/toko/[kode]/produk/[id].php   ->  /toko/abc/produk/42
```

Urutan pencarian per ruas, berhenti di yang pertama cocok:

1. berkas harfiah — `routes/produk/tambah.php`
2. folder harfiah — `routes/produk/tambah/index.php`
3. berkas dinamis — `routes/produk/[id].php`
4. folder dinamis — `routes/produk/[id]/index.php`

Ruas harfiah selalu menang atas ruas dinamis.

### Class `Router`

| Method | Kembalian |
| --- | --- |
| `Router::param($key = null)` | Nilai satu ruas, atau semuanya sebagai array |
| `Router::dispatch()` | Jalankan request. Dipanggil `index.php` |
| `Router::segments($url)` | URL dipecah jadi array ruas, atau `null` kalau tidak aman |
| `Router::resolve($dir, $segments)` | `['file' => …, 'params' => …]` atau `null` |
| `Router::middleware($file)` | Closure middleware yang berlaku, atau `null` |
| `Router::methods($handler)` | Daftar method dari docblock, atau `null` |

Nilai ruas selalu `string` dan **tidak divalidasi**.

### Keamanan router

- Ruas `.` dan `..` ditolak, termasuk bentuk ter-encode `%2e%2e` — pemeriksaannya dilakukan **setelah** decode.
- Ruas mengandung `/`, `\`, atau NUL ditolak.
- `middleware.php` tidak bisa diminta langsung sebagai route.
- Berkas yang tidak mengembalikan Closure tidak dianggap route.

### Middleware

`middleware.php` di sebuah folder berlaku untuk semua route di dalamnya.

```php
return function ($next) {

    $token = Request::bearerToken();

    if (null === $token) abort(401);

    return $next(['id' => 1, 'nama' => 'Budi']);
};
```

Apa pun yang dilewatkan ke `$next()` jadi argumen pertama handler. Karena middleware yang memanggil `$next()`, dia bisa bekerja sebelum **dan** sesudah handler.

> **Batasan:** pencarian berjalan dari folder terluar ke dalam dan **berhenti di yang pertama ketemu** — middleware terluar yang menang, bukan yang paling spesifik, dan middleware **tidak bisa dirantai**. Gabungkan beberapa perilaku dalam satu berkas.

---

## Request

Diisi `Request::boot()` di `index.php`, sebelum router jalan.

| Method | Kembalian |
| --- | --- |
| `Request::method()` | `'GET'`, `'POST'`, … sudah termasuk override |
| `Request::url()` | Path tanpa query string, base subfolder sudah dipotong |
| `Request::base()` | Path subfolder tempat project dipasang |
| `Request::body()` | Body mentah, atau `null` |
| `Request::query($key = null)` | Query string |
| `Request::data($key = null)` | Body — JSON atau form |
| `Request::file($key = null)` | Entri `$_FILES` |
| `Request::bearerToken()` | Token dari header `Authorization`, atau `null` |
| `Request::validate(array $rules)` | Data tervalidasi; auto-`422` kalau gagal |

`Request::data()` mem-parse body sebagai JSON kalau `Content-Type`-nya `application/json`. Body JSON yang rusak dibalas **400**, bukan diam-diam jadi array kosong.

`Request::validate()` mengambil data dari query string untuk `GET`, dan dari body + upload untuk `POST`. Untuk `PUT`/`PATCH`, ambil sendiri lewat `Request::data()` lalu pakai `Validator::make()`.

---

## Response

| Method | Arti |
| --- | --- |
| `Response::send($hasil)` | Aturan inti — dipakai router |
| `Response::json($data, $status = null)` | Kirim JSON |
| `Response::text($body, $status = null)` | Kirim `text/plain` |
| `Response::html($body, $status = null)` | Kirim `text/html` |
| `Response::wantsJson()` | Apakah klien minta JSON |
| `Response::statusText($status)` | `404` → `'Not Found'` |
| `Response::acceptQuality($accept, $mime)` | Nilai q untuk satu mime |

### Aturan inti

| Yang di-`return` handler | Response |
| --- | --- |
| `array` | `application/json; charset=UTF-8` |
| string / angka | `text/plain; charset=UTF-8` |
| `null` | tidak ada yang dikirim — route mengurus sendiri |

```php
Response::json(['id' => 7], 201);

return null;
```

`Response::json()` melempar `RuntimeException` kalau `json_encode` gagal — misalnya ada data non-UTF-8 dari kolom lama. Lebih baik 500 yang tercatat daripada 200 dengan body kosong.

### Negosiasi Accept

| `Accept` | Hasil |
| --- | --- |
| `application/json`, `application/vnd.*+json` | JSON |
| `text/html` | HTML |
| `text/html;q=0.3, application/json;q=0.9` | JSON |
| `*/*`, seri, atau tidak ada | HTML |

---

## Validator

| Method | Arti |
| --- | --- |
| `Validator::make($data, $rules)` | `['data' => …, 'errors' => …]` |
| `Validator::extend($rule, $callback)` | Daftarkan rule baru |
| `Validator::forget($rule)` | Hapus rule yang didaftar |

### Rule bawaan

| Rule | Arti |
| --- | --- |
| `required` | Tidak boleh kosong |
| `int` | Angka bulat → hasil `int` |
| `numeric` | Angka format Indonesia (`1.500,25`) → hasil `float` |
| `string` | Penanda tipe → hasil `string` |
| `email` | Format email |
| `date` | `YYYY-MM-DD` |
| `time` | `HH:MM` atau `HH:MM:SS` |
| `daterange` | `YYYY-MM-DD to YYYY-MM-DD` |
| `money` | Format uang Indonesia |
| `min:n` | Nilai minimum (`int`/`numeric`) atau panjang minimum |
| `max:n` | Nilai maksimum (`int`/`numeric`) atau panjang maksimum |
| `length:n` | Panjang persis n karakter |
| `in:a,b,c` | Harus salah satu dari daftar |
| `confirmation:field` | Harus sama dengan field lain |

Rule hanya dijalankan kalau field-nya terisi — kecuali `required`. Field kosong di-set `null`.

Kalau satu field gagal beberapa rule, yang dilaporkan **pesan pertama**.

### Cast tipe

| Rule | Hasil | Contoh |
| --- | --- | --- |
| `int` | `int` | `'30'` → `30`, `'30.5'` → `30` |
| `numeric` | `float` | `'1.500,25'` → `1500.25` |
| `string` | `string` | `12345` → `'12345'` |
| tanpa rule tipe | tidak diubah | `'007'` → `'007'` |

Cast jalan **setelah** semua rule lolos. Nilai yang gagal dikembalikan apa adanya. Field kosong tetap `null`. Field berupa array di-cast per elemen.

`int` **tidak** membuang titik — hanya `numeric` yang mengenal format Indonesia.

### Rule buatan sendiri

```php
Validator::extend('telepon', function ($rules, $data, $field) {

    if (preg_match('/^08[0-9]{8,11}$/', $data[$field])) return [];

    return [$field => 'Harus berformat nomor telepon'];
});
```

Urutan pencarian: `Validator::extend()` → rule bawaan → fungsi global `{rule}Check`.

Cara ketiga itu berbasis konvensi: definisikan fungsi bernama `{rule}Check` di mana pun, dan rule-nya langsung bisa dipakai tanpa didaftarkan. Berguna kalau kamu ingin menyimpan rule di berkas terpisah dan memuatnya sekali saja.

---

## DB

| Method | Kembalian |
| --- | --- |
| `DB::table($tabel, $con = 'default')` | `QueryBuilder` |
| `DB::sql($sql, $bind = [], $con)` | `PDOStatement` |
| `DB::fetchAll($sql, $bind = [], $con)` | Array baris |
| `DB::fetchOne($sql, $bind = [], $con)` | Baris pertama, atau `null` |
| `DB::lastInsertId($con, $sequence = null)` | Id terakhir sebagai string, atau `null` |
| `DB::sequenceName($tabel, $kolom, $con)` | Nama sequence Postgres/generator Firebird, atau `null` |
| `DB::transaction($callback, $con)` | Nilai kembalian callback — **lempar `DatabaseException` untuk firebird**, lihat [Firebird](#firebird) |
| `DB::connection($con)` | Objek `PDO` |
| `DB::driver($con)` | `'sqlite'` \| `'mysql'` \| `'pgsql'` \| `'firebird'` |
| `DB::quote($nama, $con)` | Identifier yang sudah di-quote |
| `DB::forget($con = null)` | Tutup cache koneksi |
| `DB::opened()` | Daftar koneksi yang sudah dibuka |

### Binding

Placeholder `{nama}` adalah prepared statement betulan. Kutip yang mengelilinginya ikut dimakan:

```php
DB::fetchAll("SELECT * FROM produk WHERE kategori = '{kategori}' LIMIT {limit}", [
    'kategori' => 'aksesoris',
    'limit' => 50,
]);
```

Placeholder yang tidak ada di `$bind` dibiarkan apa adanya. Placeholder **tidak bisa** dipakai untuk nama tabel/kolom — itu identifier, bukan nilai.

### Tipe hasil

Semua nilai skalar dikembalikan sebagai `string`, `NULL` tetap `null` — seragam di semua driver, jadi pindah driver tidak mengubah tipe yang diterima kode. Boolean dari Postgres (`t`/`f`) dinormalkan jadi `'1'`/`'0'`.

Untuk tipe PHP asli, pakai `QueryBuilder::casts()`.

### Transaksi

```php
DB::transaction(function () {
    …
});
```

Rollback terjadi untuk `Throwable` apa pun — termasuk `Error` dan `TypeError`, yang di PHP 7 bukan turunan `Exception`.

### `lastInsertId()` di Postgres

Tanpa argumen `$sequence`, Postgres terpaksa memakai `lastval()` — yang mengembalikan sequence **terakhir yang tersentuh di session ini**, belum tentu milik tabel yang kamu maksud.

```php
DB::lastInsertId('default', DB::sequenceName('produk', 'id'));
```

Cara yang lebih aman: pakai `insertGetId()`, yang memakai `RETURNING` dan tidak bergantung pada session sama sekali.

### Firebird

Satu driver (`'firebird'`) untuk versi 2.5 maupun 3.0 — tidak ada deteksi versi, semua perilaku di bawah sama persis di keduanya (sudah diverifikasi langsung, bukan diasumsikan).

- **`DB::transaction()` selalu `throw DatabaseException`** untuk koneksi firebird. `pdo_firebird` punya bug: `rollBack()` tidak benar-benar membatalkan perubahan. Operasi satuan (`insert`/`update`/`delete`/`insertGetId`) tetap aman.
- **`DB::lastInsertId($con)` tanpa `$sequence` juga `throw`** — Firebird tidak punya padanan `lastval()` yang session-scoped. Pakai `insertGetId()`, atau sebut nama generator-nya lewat `DB::sequenceName($tabel, 'id', $con)`.
- DSN: `firebird:dbname={host}/{port}:{path_ke_fdb};charset={charset}`. `database` di config Firebird adalah **path file `.fdb` di server**, bukan nama database seperti driver lain.

Detail lengkap (compile ekstensi, identifier UPPERCASE, `AVG()` integer, charset) ada di [Deploy → Firebird](deploy.md#firebird).

---

## QueryBuilder

Didapat dari `DB::table()`.

| Kelompok | Method |
| --- | --- |
| Pilih kolom | `select($kolom…)` |
| Saring | `where`, `orWhere`, `whereBetween`, `whereIn`, `whereNotIn`, `whereNull`, `whereNotNull`, `whereRaw` |
| Gabung | `join($tabel, $kiri, $op, $kanan)`, `leftJoin(…)` |
| Kelompok & urut | `groupBy($kolom…)`, `orderBy($kolom, $arah = 'asc')` |
| Potong | `limit($n)`, `offset($n)`, `paginate($perPage = 15, $page = null)` |
| Ambil | `get()`, `first()` |
| Hitung | `count()`, `exists()`, `sum($k)`, `avg($k)`, `min($k)`, `max($k)`, `aggregate($fn, $k)` |
| Tulis | `insert($nilai)`, `insertGetId($nilai)`, `update($nilai)`, `delete()` |
| Lain | `casts($peta)`, `primaryKey($kolom)`, `toSql()` |

### `where`

```php
->where('id', 5)                  // where('kolom', nilai)
->where('harga', '<=', 500000)    // where('kolom', operator, nilai)
->orWhere('promo', true)
```

Operator dibatasi daftar putih: `=`, `!=`, `<>`, `<`, `<=`, `>`, `>=`, `LIKE`, `NOT LIKE`. Selain itu lempar `DatabaseException`.

Syarat pertama tidak pernah kena konektor, jadi `->orWhere(…)` sebagai kondisi pertama tidak menghasilkan `WHERE OR`.

`whereIn` dengan array kosong menghasilkan `1 = 0` (tidak ada yang cocok), `whereNotIn` dengan array kosong menghasilkan `1 = 1`.

### `join`

Kedua sisi kondisi diperlakukan sebagai identifier (di-quote), bukan nilai. `RIGHT JOIN` ditolak di SQLite (baru didukung sejak 3.39) — balik urutan tabelnya dan pakai `leftJoin`.

### Agregat

Mengabaikan `orderBy`, `limit`, dan `offset` — yang dihitung semua baris yang cocok.

`sum()` pada hasil kosong mengembalikan `0.0`. `avg()` tetap `null`. `min()`/`max()` tidak di-cast, karena isinya bisa tanggal atau teks.

### `paginate`

```php
['data' => [...], 'total' => 42, 'per_page' => 15,
 'page' => 1, 'last_page' => 3, 'from' => 1, 'to' => 15]
```

Nomor halaman diambil dari `?page=` kalau tidak diberikan. Total dihitung dari salinan builder tanpa `limit`/`offset`.

### `insertGetId`

Kalau nilai primary key ikut dikirim, nilai itu yang dikembalikan apa adanya — jadi primary key berupa UUID atau kode teks tidak rusak. Kalau tidak, framework mengambilnya dari driver: `RETURNING` di Postgres, `lastInsertId()` di lainnya. MySQL yang mengembalikan `"0"` (tanda tidak ada auto-increment) dibaca sebagai `null`.

Pakai `primaryKey('kode')` kalau primary key-nya bukan `id`.

### `casts`

```php
->casts(['id' => 'int', 'harga' => 'float', 'aktif' => 'bool', 'meta' => 'json'])
```

Tersedia: `int`, `float`, `bool`, `string`, `json`.

### Konsistensi lintas driver

| Hal | Perlakuan |
| --- | --- |
| Quoting | Backtick (MySQL), kutip ganda (Postgres, SQLite, Firebird) |
| Auto increment | `insertGetId()` selalu balikin id (Firebird lewat generator+trigger otomatis dari `Schema::create()`) |
| Boolean | Ditulis pakai tipe asli driver (Firebird: `SMALLINT`, bukan `BOOLEAN` — biar sama di 2.5 & 3.0), dibaca `'1'`/`'0'` |
| LIMIT/OFFSET | Sama secara hasil. Firebird nganggo `ROWS … TO …`, bukan `LIMIT`/`OFFSET` — beda sintaks, hasil tetep konsisten liwat query builder |
| Tipe hasil | Semua skalar jadi string kecuali diminta lewat `casts()` |
| Transaksi | **Tidak tersedia di Firebird** — `DB::transaction()` `throw`, lihat [DB → Firebird](#firebird) |

Jaminan ini berlaku untuk builder dan binding `{nama}`. SQL mentah yang memakai fitur khusus driver jadi tanggung jawabmu — ini penting khususnya di Firebird, karena identifier tanpa kutip dilipat jadi UPPERCASE (lihat [Deploy → Firebird](deploy.md#firebird)).

---

## Schema

| Method | Arti |
| --- | --- |
| `Schema::create($tabel, $kolom, $con)` | `CREATE TABLE IF NOT EXISTS` (Firebird: dicek manual, lihat catatan di bawah) |
| `Schema::drop($tabel, $con)` | `DROP TABLE IF EXISTS` (Firebird: dicek manual) |
| `Schema::hasTable($tabel, $con)` | `bool` |
| `Schema::columnType($tipe, $driver)` | Tipe asli driver |

| Tipe | MySQL | PostgreSQL | SQLite | Firebird |
| --- | --- | --- | --- | --- |
| `id` | `BIGINT UNSIGNED AUTO_INCREMENT PK` | `BIGSERIAL PK` | `INTEGER PK AUTOINCREMENT` | `BIGINT PK` + generator/trigger otomatis |
| `string:n` | `VARCHAR(n)` | `VARCHAR(n)` | `VARCHAR(n)` | `VARCHAR(n)` |
| `text` | `TEXT` | `TEXT` | `TEXT` | `BLOB SUB_TYPE TEXT` |
| `int` | `INTEGER` | `INTEGER` | `INTEGER` | `INTEGER` |
| `bigint` | `BIGINT` | `BIGINT` | `BIGINT` | `BIGINT` |
| `bool` | `TINYINT(1)` | `BOOLEAN` | `INTEGER` | `SMALLINT` |
| `decimal:p,s` | `DECIMAL(p,s)` | `NUMERIC(p,s)` | `DECIMAL(p,s)` | `DECIMAL(p,s)` |
| `datetime` | `DATETIME` | `TIMESTAMP` | `TEXT` | `TIMESTAMP` |
| `date` | `DATE` | `DATE` | `TEXT` | `DATE` |

Sengaja minimalis — untuk seeding dan test, bukan pengganti sistem migrasi. Tidak ada `ALTER TABLE`, indeks, atau foreign key; tulis SQL sendiri lewat `DB::sql()` untuk itu.

**Firebird tidak mendukung `IF NOT EXISTS`/`IF EXISTS` sama sekali** (dikonfirmasi gagal di 2.5 maupun 3.0) — `Schema::create()`/`drop()` menanganinya dengan cek `hasTable()` di PHP dulu, jadi API-nya tetap sama dari sisi pemanggil. Untuk kolom bertipe `id`, `Schema::create()` otomatis membuat `GENERATOR` + `TRIGGER BEFORE INSERT` berkonvensi nama `{tabel}_seq`/`{tabel}_bi` — pola ini yang tetap dipakai walau di 3.0 sekalipun (bukan `IDENTITY`), supaya satu jalur kode berlaku untuk kedua versi. `Schema::drop()` ikut membuang generator/trigger itu (best-effort, diabaikan kalau memang tidak ada).

---

## Upload

| Method | Kembalian |
| --- | --- |
| `Upload::store($file, $options = [])` | Info berkas; auto-`422` kalau gagal |
| `Upload::delete($path, $temp = false)` | `bool` |
| `Upload::url($path)` | URL publik |
| `Upload::path($path, $temp = false)` | Path absolut |
| `Upload::randomName($ext)` | Nama acak |
| `Upload::formatSize($bytes)` | `'1.5 MB'` |

```php
$berkas = Upload::store(Request::file('foto'), [
    'folder' => 'produk',
    'extensions' => ['jpg', 'jpeg', 'png', 'webp'],
    'max' => 2 * 1024 * 1024,
]);
```

| Opsi | Default |
| --- | --- |
| `folder` | `''` |
| `extensions` | `['jpg','jpeg','png','webp','pdf']` |
| `max` | `2097152` (2 MB) |
| `name` | `null` (acak) |
| `temp` | `false` |

Kembaliannya: `nama`, `nama_asli`, `path`, `url`, `ukuran`, `mime`, `ekstensi`.

Ekstensi yang dikenal framework: `jpg`, `jpeg`, `png`, `gif`, `webp`, `bmp`, `svg`, `pdf`, `csv`, `txt`, `zip`, `doc`, `docx`, `xls`, `xlsx`. Menulis ekstensi lain di `extensions` tetap ditolak — itu daftar putih tingkat framework.

Yang dijaga:

- Ekstensi pakai daftar putih, bukan daftar hitam.
- Nama asli dari klien tidak pernah jadi nama berkas di disk; nama baru dari `random_bytes()`.
- Isi diperiksa `finfo`, bukan `$_FILES['type']` yang dikirim klien.
- `is_uploaded_file()` + `move_uploaded_file()`, jadi path sembarangan tidak bisa disusupkan.
- Folder tujuan dan target `delete()` dipastikan masih di dalam `STORAGE_PATH`.

Upload banyak berkas sekaligus belum didukung — ditolak dengan pesan jelas, bukan diam-diam salah.

---

## Cors

```php
const CORS = [
    'origins' => ['*'],
    'credentials' => false,
    'methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With'],
    'max_age' => 1000,
];
```

| Method | Arti |
| --- | --- |
| `Cors::boot()` | Kirim header; preflight dijawab `204` lalu berhenti |
| `Cors::config()` | Setelan yang sudah digabung dengan default |
| `Cors::resolveOrigin($origin, $config)` | Nilai `Allow-Origin`, atau `null` |

Pencocokan origin persis dan tidak membedakan besar-kecil huruf. Kalau origin didaftar spesifik, framework mengirim balik origin yang cocok plus `Vary: Origin`.

> `origins => ['*']` bersama `credentials => true` adalah kombinasi yang **tidak sah** menurut spesifikasi — browser menolak response-nya. Framework menolak mengirim `Access-Control-Allow-Credentials` selama origin masih `*`, dan mencatat peringatannya ke log.

---

## ErrorHandler

Dipasang `ErrorHandler::boot()` di `index.php`, sebelum apa pun yang bisa gagal.

| | Debug | Produksi |
| --- | --- | --- |
| Pesan | asli | generik |
| File & baris | ya | tidak |
| Stack trace | ya | tidak |
| SQL yang gagal | ya | tidak |
| ID error | ya | ya |
| **Log lengkap** | **ya** | **ya** |

Mode hanya menentukan apa yang **dilihat klien**, bukan apa yang **dicatat**.

Pesan dari `abort()` tetap ditampilkan di produksi, karena memang ditulis untuk klien.

Tiap response error membawa `id`, juga di header `X-Error-Id`.

### Yang ditangkap

| Jenis | Perlakuan |
| --- | --- |
| Exception & `Error` | 500 (atau status `HttpException`) |
| `E_USER_ERROR`, `E_RECOVERABLE_ERROR` | Diubah jadi `ErrorException` → 500 |
| Fatal (`E_ERROR`, `E_PARSE`, …) | Ditangkap `register_shutdown_function` → 500 |
| Warning, notice, deprecated | **Dicatat, request lanjut** |

Warning tidak mematikan request supaya kode lama yang agak sembrono tetap jalan.

Output setengah jadi dari route yang mati di tengah jalan dibuang sebelum halaman error ditulis.

---

## Log

| Method | Arti |
| --- | --- |
| `Log::write($channel, $teks)` | `storage/logs/{channel}-YYYY-MM-DD.log` |
| `Log::exception($e, $id, $status)` | Catat exception lengkap |
| `Log::message($level, $pesan, $file, $line)` | Satu baris |
| `Log::path()` | Folder log |

Kegagalan menulis log tidak pernah merusak response — jatuh ke `error_log()` bawaan PHP.

---

## Exception

| Class | Kapan |
| --- | --- |
| `HttpException` | `abort()`. Punya properti `$status` |
| `DatabaseException` | Query gagal, config salah. Punya `$sql` dan `$bind` |

`$sql` dan `$bind` hanya masuk log dan mode debug — tidak pernah ke response produksi.

---

## Helper

Fungsi biasa, bukan class.

| Fungsi | Arti |
| --- | --- |
| `abort($status, $pesan = null)` | Lempar `HttpException` |
| `escapeHtml($nilai)` | `htmlspecialchars` dengan setelan aman |
| `errorInput($errors)` | Array response 422 |
| `bcrypt($teks)` / `bcrypt_verify($teks, $hash)` | Hash password |
| `generateToken($panjang = 64)` | String acak — untuk nama berkas, **bukan** token keamanan |
| `dd($nilai)` | Dump & exit |

`generateToken()` memakai `rand()`, yang **tidak** aman secara kriptografis. Untuk token keamanan pakai `bin2hex(random_bytes(32))`.

---

## Autoload dan bootstrap

`core/autoload.php` mendaftarkan satu `spl_autoload_register` yang memetakan nama class ke `core/classes/<NamaClass>.php`. Tanpa namespace, tanpa PSR-4, tanpa peta berkas.

> **`spl_autoload_register` hanya bekerja untuk class.** PHP tidak punya mekanisme autoload untuk fungsi — karena itu `core/helpers.php` satu-satunya berkas yang masih di-`require` manual.

Nama class yang tidak cocok pola `[A-Za-z_][A-Za-z0-9_]*` langsung ditolak, jadi tidak ada nama class yang bisa menunjuk berkas di luar `core/classes/`.

Menambah pustaka baru cukup bikin berkas di `core/classes/` — tidak ada daftar yang perlu diperbarui.

`core/bootstrap.php` hanya **mendefinisikan**; yang **menjalankan** ada di `index.php`. Karena itu bootstrap aman di-`require` dari skrip CLI:

```php
require __DIR__ . '/config.php';
require __DIR__ . '/core/bootstrap.php';

$produk = DB::table('produk')->get();
```
