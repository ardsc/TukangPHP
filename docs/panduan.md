# Panduan TukangPHP

Membangun satu API dari nol sampai siap deploy, memakai seluruh fitur framework secara berurutan. Yang dibangun: **API katalog produk** — daftar, detail, tambah, ubah, hapus, upload gambar, dan endpoint yang butuh login.

Tiap potongan kode di sini bisa langsung disalin dan dijalankan.

- [1. Setup](#1-setup)
- [2. Route pertama](#2-route-pertama)
- [3. Menyiapkan tabel](#3-menyiapkan-tabel)
- [4. Menampilkan daftar](#4-menampilkan-daftar)
- [5. Validasi input](#5-validasi-input)
- [6. Paginasi dan agregat](#6-paginasi-dan-agregat)
- [7. Ruas dinamis](#7-ruas-dinamis)
- [8. Menulis data](#8-menulis-data)
- [9. Transaksi](#9-transaksi)
- [10. Middleware](#10-middleware)
- [11. Upload berkas](#11-upload-berkas)
- [12. Error handling](#12-error-handling)
- [13. CORS](#13-cors)
- [14. Ganti driver database](#14-ganti-driver-database)
- [15. Menulis test](#15-menulis-test)
- [16. Siap deploy](#16-siap-deploy)

---

## 1. Setup

Salin template konfigurasi:

```bash
cp config.example.php config.php
```

`config.php` masuk `.gitignore`, jadi tiap mesin punya sendiri. Isinya konstanta biasa:

```php
const APP_DIR = __DIR__ . '/routes';
const BASE_URL = 'http://127.0.0.1:8000';

const APP_DEBUG = true;          // false di server produksi

const DATABASE = [
    'default' => [
        'driver' => 'sqlite',
        'database' => 'storage/tukang.sqlite',
    ],
];

const TEMP_PATH = __DIR__ . '/tmp';
const STORAGE_PATH = __DIR__ . '/storage';
const STORAGE_URL = BASE_URL . '/storage';
const LOG_PATH = __DIR__ . '/storage/logs';
```

Bawaannya SQLite, jadi belum perlu menyiapkan server database apa pun. Berkasnya dibuat otomatis saat pertama dipakai.

Jalankan:

```bash
php -S 127.0.0.1:8000 index.php
```

Argumen `index.php` di akhir itu penting — itu yang membuat semua request masuk ke front controller.

Pastikan `storage/` dan `tmp/` bisa ditulisi:

```bash
chmod -R 775 storage tmp
```

---

## 2. Route pertama

URL dipetakan langsung ke path berkas di dalam `routes/`. Tidak ada daftar route yang perlu diurus.

| URL | Berkas |
| --- | --- |
| `/` | `routes/index.php` |
| `/produk` | `routes/produk.php`, kalau tidak ada → `routes/produk/index.php` |
| `/produk/tambah` | `routes/produk/tambah.php` |

Sebuah berkas jadi route kalau memenuhi tiga syarat. Kalau salah satu tidak terpenuhi, hasilnya **404**:

1. Berkasnya `return` sebuah Closure
2. Ada docblock `@method` tepat di atas Closure
3. Method di docblock cocok dengan method request

`routes/produk/index.php`:

```php
<?php

/**
* @method GET
*/
return function () {

    return [
        'data' => [],
    ];
};
```

```bash
curl -i http://127.0.0.1:8000/produk
# HTTP/1.1 200 OK
# Content-Type: application/json; charset=UTF-8
#
# {"data":[]}
```

### Aturan inti

| Yang di-`return` | Response |
| --- | --- |
| `array` | `application/json; charset=UTF-8` |
| string / angka | `text/plain; charset=UTF-8` |
| `null` | framework tidak mengirim apa pun — route dianggap sudah mengurus sendiri |

Jadi untuk mengembalikan teks biasa, cukup kembalikan string:

```php
/**
* @method GET
*/
return function () {

    return "OK\n";
};
```

### Beberapa method sekaligus

```php
/**
* @method GET|HEAD
*/
```

Kalau berkasnya ketemu tapi method-nya tidak cocok, hasilnya **405** beserta header `Allow`. `HEAD` otomatis dilayani route ber-`@method GET`, jadi tidak perlu ditulis.

---

## 3. Menyiapkan tabel

Tidak ada sistem migrasi. Untuk membuat tabel, tulis skrip biasa yang memuat framework:

`setup-db.php` (taruh di root project, jangan di `routes/`):

```php
<?php

require __DIR__ . '/config.php';
require __DIR__ . '/core/bootstrap.php';

Schema::drop('produk');

Schema::create('produk', [
    'id' => 'id',
    'nama' => 'string:100',
    'kategori' => 'string:50',
    'harga' => 'decimal:12,2',
    'stok' => 'int',
    'aktif' => 'bool',
    'gambar' => 'string:255',
    'dibuat' => 'datetime',
]);

$benih = [
    ['nama' => 'Keyboard Mekanik', 'kategori' => 'aksesoris', 'harga' => '750000.00', 'stok' => 12, 'aktif' => true],
    ['nama' => 'Mouse Wireless',   'kategori' => 'aksesoris', 'harga' => '185000.00', 'stok' => 0,  'aktif' => false],
    ['nama' => 'Monitor 24 Inci',  'kategori' => 'display',   'harga' => '1850000.00','stok' => 4,  'aktif' => true],
];

foreach ($benih as $baris) {
    $baris['gambar'] = null;
    $baris['dibuat'] = date('Y-m-d H:i:s');

    DB::table('produk')->insert($baris);
}

echo "Selesai: " . DB::table('produk')->count() . " baris\n";
```

```bash
php setup-db.php
# Selesai: 3 baris
```

`core/bootstrap.php` cuma **mendefinisikan** — yang **menjalankan** ada di `index.php`. Karena itu skrip CLI aman memuatnya tanpa ikut memasang error handler HTTP atau membaca request.

### Tipe kolom

`Schema::create()` menerjemahkan tipe abstrak ke tipe asli tiap driver, jadi DDL-nya tidak perlu ditulis tiga kali.

| Tipe | MySQL | PostgreSQL | SQLite |
| --- | --- | --- | --- |
| `id` | `BIGINT UNSIGNED AUTO_INCREMENT PK` | `BIGSERIAL PK` | `INTEGER PK AUTOINCREMENT` |
| `string:100` | `VARCHAR(100)` | `VARCHAR(100)` | `VARCHAR(100)` |
| `text` | `TEXT` | `TEXT` | `TEXT` |
| `int` / `bigint` | `INTEGER` / `BIGINT` | sama | sama |
| `bool` | `TINYINT(1)` | `BOOLEAN` | `INTEGER` |
| `decimal:12,2` | `DECIMAL(12,2)` | `NUMERIC(12,2)` | `DECIMAL(12,2)` |
| `datetime` | `DATETIME` | `TIMESTAMP` | `TEXT` |
| `date` | `DATE` | `DATE` | `TEXT` |

Ini sengaja minimalis — cukup untuk seeding dan test, bukan pengganti sistem migrasi. Untuk skema yang rumit, tulis SQL sendiri lewat `DB::sql()`.

---

## 4. Menampilkan daftar

`routes/produk/index.php`:

```php
<?php

/**
* @method GET
*/
return function () {

    return [
        'data' => DB::table('produk')->orderBy('id')->get(),
    ];
};
```

```bash
curl http://127.0.0.1:8000/produk
```

```json
{"data":[{"id":"1","nama":"Keyboard Mekanik","harga":"750000.00","stok":"12","aktif":"1", …}]}
```

Perhatikan: **semuanya string.** Itu disengaja — seragam di semua driver, jadi pindah driver tidak mengubah tipe yang diterima kode. Untuk tipe PHP asli, minta secara eksplisit:

```php
DB::table('produk')
    ->casts(['id' => 'int', 'stok' => 'int', 'harga' => 'float', 'aktif' => 'bool'])
    ->orderBy('id')
    ->get();
```

```json
{"data":[{"id":1,"nama":"Keyboard Mekanik","harga":750000,"stok":12,"aktif":true, …}]}
```

Cast yang tersedia: `int`, `float`, `bool`, `string`, `json`.

### Menyaring

```php
DB::table('produk')
    ->where('kategori', 'aksesoris')       // where('kolom', nilai)
    ->where('harga', '<=', 500000)         // where('kolom', operator, nilai)
    ->orWhere('promo', true)
    ->whereBetween('stok', 1, 100)
    ->whereIn('kategori', ['aksesoris', 'display'])
    ->whereNotNull('gambar')
    ->orderBy('harga', 'desc')
    ->limit(10)
    ->get();
```

Operator dibatasi daftar putih: `=`, `!=`, `<>`, `<`, `<=`, `>`, `>=`, `LIKE`, `NOT LIKE`. Selain itu lempar `DatabaseException` — jadi operator tidak bisa disusupi dari input.

Nama tabel dan kolom selalu di-quote sesuai driver, jadi kolom bernama `order` atau `select` aman dipakai.

### Gabung tabel

```php
DB::table('produk')
    ->select('produk.nama', 'kategori.label')
    ->join('kategori', 'kategori.kode', '=', 'produk.kategori')
    ->where('produk.aktif', true)
    ->get();
```

Kedua sisi kondisi `join` diperlakukan sebagai **identifier** (di-quote), bukan nilai. Untuk membandingkan dengan nilai, tetap pakai `where()`.

### SQL mentah

Kalau builder-nya tidak cukup:

```php
$baris = DB::fetchAll("
    SELECT kategori, COUNT(*) AS jumlah
    FROM produk
    WHERE aktif = {aktif}
    GROUP BY kategori
    HAVING COUNT(*) > {batas}
", [
    'aktif' => true,
    'batas' => 1,
]);
```

Placeholder `{nama}` adalah **prepared statement betulan**, bukan `str_replace`. Kutip yang mengelilinginya ikut dimakan, jadi dua bentuk ini sama-sama benar dan sama-sama aman:

```php
"WHERE kategori = '{kategori}'"     // kutip dibuang, jadi parameter
"LIMIT {limit}"                     // langsung jadi parameter integer
```

Yang **tidak** bisa: nama tabel dan kolom. Itu identifier, bukan nilai — pakai `DB::quote()` atau tulis langsung.

Method mentah lainnya: `DB::fetchOne()` (baris pertama atau `null`), `DB::sql()` (balikin `PDOStatement`).

---

## 5. Validasi input

`Request::validate()` mengambil data dari query string (GET) atau body + upload (POST), memvalidasinya, dan otomatis membalas **422** kalau gagal. Route tidak perlu mengurus cabang error.

```php
<?php

/**
* @method GET
*/
return function () {

    $filter = Request::validate([
        'kategori' => 'string|max:50',
        'min_harga' => 'int|min:0',
        'aktif' => 'in:0,1',
    ]);

    $query = DB::table('produk')
        ->casts(['id' => 'int', 'stok' => 'int', 'harga' => 'float', 'aktif' => 'bool'])
        ->orderBy('id');

    // field yang tidak dikirim bernilai null — bukan tidak ada
    if (null !== $filter['kategori']) {
        $query->where('kategori', $filter['kategori']);
    }

    if (null !== $filter['min_harga']) {
        $query->where('harga', '>=', $filter['min_harga']);
    }

    return ['data' => $query->get()];
};
```

```bash
curl "http://127.0.0.1:8000/produk?min_harga=abc"
# {"message":"Validation error","errors":{"min_harga":"Harus berformat angka"}}   422
```

### Rule yang tersedia

| Rule | Arti |
| --- | --- |
| `required` | Tidak boleh kosong |
| `int` | Angka bulat |
| `numeric` | Angka, format Indonesia (`1.500,25`) |
| `string` | Penanda tipe teks |
| `email` | Format email |
| `date` | `YYYY-MM-DD` |
| `time` | `HH:MM` atau `HH:MM:SS` |
| `daterange` | `YYYY-MM-DD to YYYY-MM-DD` |
| `money` | Format uang Indonesia |
| `min:n` / `max:n` | Nilai (kalau `int`/`numeric`) atau panjang karakter |
| `length:n` | Panjang persis n karakter |
| `in:a,b,c` | Harus salah satu dari daftar |
| `confirmation:field` | Harus sama dengan field lain |

Rule hanya dijalankan kalau field-nya terisi — kecuali `required`. Field kosong di-set jadi `null`.

Kalau satu field gagal beberapa rule, yang dilaporkan **pesan pertama** — biasanya itu yang paling menjelaskan.

### Tipe hasilnya ikut berubah

Rule yang menyebut tipe juga menentukan tipe nilai yang dikembalikan:

```php
$input = Request::validate(['umur' => 'required|int']);

$input['umur'];   // 30 — int, bukan '30'
```

| Rule | Hasil | Contoh |
| --- | --- | --- |
| `int` | `int` | `'30'` → `30`, `'30.5'` → `30` |
| `numeric` | `float` | `'1.500,25'` → `1500.25` |
| `string` | `string` | `12345` → `'12345'` |
| tanpa rule tipe | tidak diubah | `'007'` → `'007'` |

Cast jalan **setelah** semua rule lolos. Nilai yang gagal validasi dikembalikan apa adanya, supaya pesan error tetap mencerminkan apa yang klien kirim.

### Rule buatan sendiri

```php
Validator::extend('telepon', function ($rules, $data, $field) {

    if (preg_match('/^08[0-9]{8,11}$/', $data[$field])) return [];

    return [$field => 'Harus berformat nomor telepon'];
});
```

Daftarkan sebelum dipakai — misalnya di `config.php` atau di berkas route yang membutuhkannya. Rule mengembalikan array error; array kosong berarti lolos.

Ada juga cara berbasis konvensi: definisikan fungsi bernama `{rule}Check`, dan rule-nya langsung dikenali tanpa perlu didaftarkan.

```php
function teleponCheck($rules, $data, $field) { … }
```

---

## 6. Paginasi dan agregat

```php
<?php

/**
* @method GET
*/
return function () {

    $filter = Request::validate([
        'per_page' => 'int|min:1|max:100',
        'page' => 'int|min:1',
    ]);

    $hasil = DB::table('produk')
        ->casts(['id' => 'int', 'stok' => 'int', 'harga' => 'float', 'aktif' => 'bool'])
        ->where('aktif', true)
        ->orderBy('id')
        ->paginate($filter['per_page'] ?: 15, $filter['page']);

    $hasil['ringkasan'] = [
        'total_stok' => DB::table('produk')->sum('stok'),
        'rata_harga' => DB::table('produk')->avg('harga'),
        'termahal' => DB::table('produk')->max('harga'),
    ];

    return $hasil;
};
```

```json
{
  "data": [ … ],
  "total": 42, "per_page": 15, "page": 1, "last_page": 3,
  "from": 1, "to": 15,
  "ringkasan": {"total_stok": 316, "rata_harga": 928333.33, "termahal": "1850000.00"}
}
```

Nomor halaman diambil dari `?page=` kalau tidak diberikan. Totalnya dihitung dari salinan builder tanpa `limit`/`offset`, jadi filter tetap ikut tapi potongan halamannya tidak.

Agregat (`count`, `sum`, `avg`, `min`, `max`) mengabaikan `orderBy`, `limit`, dan `offset` — yang dihitung semua baris yang cocok, bukan potongan yang sedang ditampilkan.

`sum()` pada hasil kosong mengembalikan `0.0`, bukan `null`. `avg()` tetap `null`, karena rata-rata dari nol baris memang tidak ada.

---

## 7. Ruas dinamis

Berkas atau folder yang dinamai `[nama]` menangkap satu ruas URL.

`routes/produk/[id].php`:

```php
<?php

/**
* @method GET
*/
return function () {

    $id = Router::param('id');

    if (!is_numeric($id)) {
        abort(404, "Id produk harus angka");
    }

    $produk = DB::table('produk')
        ->casts(['id' => 'int', 'stok' => 'int', 'harga' => 'float', 'aktif' => 'bool'])
        ->where('id', (int) $id)
        ->first();

    if (null === $produk) {
        abort(404, "Produk {$id} tidak ditemukan");
    }

    return ['data' => $produk];
};
```

Nilainya diambil lewat `Router::param()`, bukan lewat argumen — argumen pertama handler sudah dipakai hasil middleware. `Router::param()` tanpa argumen mengembalikan semua ruas sebagai array.

Nilai ruas selalu bertipe **string** dan **tidak divalidasi**. Validasinya tetap tanggung jawab handler.

### Urutan pencarian

Per ruas, berhenti di yang pertama cocok:

1. berkas harfiah — `routes/produk/tambah.php`
2. folder harfiah — `routes/produk/tambah/index.php`
3. berkas dinamis — `routes/produk/[id].php`
4. folder dinamis — `routes/produk/[id]/index.php`

Jadi ruas harfiah selalu menang. `/produk/halaman` masuk ke `halaman.php` kalau ada, bukan dianggap id bernama "halaman".

Ruas bisa bertingkat:

```
routes/toko/[kode]/produk/[id].php   ->  /toko/abc/produk/42
```

```php
Router::param();        // ['kode' => 'abc', 'id' => '42']
```

`middleware.php` tidak bisa diminta langsung sebagai route, dan ruas `..` (termasuk bentuk ter-encode `%2e%2e`) ditolak sebelum menyentuh filesystem.

---

## 8. Menulis data

`routes/produk/tambah.php`:

```php
<?php

/**
* @method POST
*/
return function () {

    $input = Request::validate([
        'nama' => 'required|string|max:100',
        'kategori' => 'required|in:aksesoris,display,lain',
        'harga' => 'required|numeric|min:0',
        'stok' => 'required|int|min:0',
    ]);

    $id = DB::table('produk')->insertGetId([
        'nama' => $input['nama'],
        'kategori' => $input['kategori'],
        'harga' => $input['harga'],
        'stok' => $input['stok'],
        'aktif' => true,
        'gambar' => null,
        'dibuat' => date('Y-m-d H:i:s'),
    ]);

    Response::json(['id' => $id, 'message' => 'Produk dibuat'], 201);

    return null;
};
```

```bash
curl -X POST http://127.0.0.1:8000/produk/tambah \
     -H 'Content-Type: application/json' \
     -d '{"nama":"Docking USB-C","kategori":"aksesoris","harga":"620000","stok":7}'
# {"id":4,"message":"Produk dibuat"}      201
```

`insertGetId()` selalu mengembalikan id yang baru dibuat, termasuk di PostgreSQL — di sana framework memakai `RETURNING` di balik layar. Kalau primary key-nya kamu isi sendiri (UUID, kode teks), nilai itu yang dikembalikan apa adanya.

`return null` berarti "route sudah mengurus response-nya sendiri", jadi framework tidak menempelkan header apa pun di atasnya. Itu cara mengirim status selain 200.

### Ubah dan hapus

`routes/produk/[id]/ubah.php`:

```php
<?php

/**
* @method PUT|PATCH
*/
return function () {

    $id = (int) Router::param('id');

    if (!DB::table('produk')->where('id', $id)->exists()) {
        abort(404, 'Produk tidak ditemukan');
    }

    $input = Request::validate([
        'nama' => 'string|max:100',
        'stok' => 'int|min:0',
    ]);

    // hanya field yang benar-benar dikirim yang diubah
    $ubahan = [];

    foreach (['nama', 'stok'] as $field) {
        if (null !== $input[$field]) $ubahan[$field] = $input[$field];
    }

    if (empty($ubahan)) {
        abort(422, 'Tidak ada field yang diubah');
    }

    $jumlah = DB::table('produk')->where('id', $id)->update($ubahan);

    return ['message' => 'Produk diubah', 'baris_terpengaruh' => $jumlah];
};
```

> **Catatan:** `Request::validate()` hanya membaca body untuk method `POST`. Untuk `PUT`/`PATCH` dengan body JSON, ambil datanya lewat `Request::data()` lalu validasi dengan `Validator::make()`:
>
> ```php
> $hasil = Validator::make(Request::data(), ['nama' => 'string|max:100']);
>
> if (!empty($hasil['errors'])) return errorInput($hasil['errors']);
>
> $input = $hasil['data'];
> ```

`update()` dan `delete()` mengembalikan jumlah baris yang terpengaruh.

Method bisa di-override lewat field `_method` atau header `X-HTTP-Method-Override` — berguna untuk klien yang cuma bisa kirim `POST`.

---

## 9. Transaksi

```php
DB::transaction(function () {

    $id = DB::table('pesanan')->insertGetId([
        'pelanggan' => 'Aan',
        'total' => 750000,
    ]);

    DB::table('pesanan_item')->insert([
        'pesanan_id' => $id,
        'produk_id' => 1,
        'jumlah' => 1,
    ]);

    DB::table('produk')->where('id', 1)->update(['stok' => 11]);
});
```

Kalau callback melempar apa pun — `Exception` maupun `Error` seperti `TypeError` — transaksinya di-rollback dan exception-nya diteruskan ke pemanggil.

Nilai yang dikembalikan callback jadi nilai kembalian `DB::transaction()`:

```php
$id = DB::transaction(function () {
    return DB::table('pesanan')->insertGetId([...]);
});
```

---

## 10. Middleware

Taruh `middleware.php` di sebuah folder, maka semua route di dalamnya melewatinya dulu.

`routes/admin/middleware.php`:

```php
<?php

return function ($next) {

    // sebelum handler
    $mulai = microtime(true);

    Log::write('akses', sprintf("[%s] %s %s\n",
        date('Y-m-d H:i:s'), Request::method(), $_SERVER['REQUEST_URI']));

    $token = Request::bearerToken();

    if (null === $token) {
        abort(401, 'Header Authorization: Bearer <token> tidak ada');
    }

    $pengguna = DB::table('pengguna')->where('token', $token)->first();

    if (null === $pengguna) {
        abort(403, 'Token tidak dikenal');
    }

    // apa pun yang dikembalikan di sini masuk jadi argumen handler
    $hasil = $next($pengguna);

    // sesudah handler
    Log::write('akses', sprintf("    selesai dalam %.1f ms\n",
        (microtime(true) - $mulai) * 1000));

    return $hasil;
};
```

`routes/admin/profil.php`:

```php
<?php

/**
* @method GET
*/
return function ($pengguna) {

    return ['data' => $pengguna];
};
```

```bash
curl http://127.0.0.1:8000/admin/profil
# {"message":"Header Authorization: Bearer <token> tidak ada", …}     401

curl -H 'Authorization: Bearer rahasia' http://127.0.0.1:8000/admin/profil
# {"data":{"id":"1","nama":"Aan", …}}                                 200
```

Karena middleware yang memanggil `$next(...)`, dia juga bisa bekerja **setelah** handler selesai — tampung dulu hasilnya sebelum di-`return`.

> **Batasan yang perlu diketahui:** pencarian middleware berjalan dari folder terluar ke dalam dan **berhenti di yang pertama ketemu**. Jadi middleware terluar yang menang, bukan yang paling spesifik, dan middleware **tidak bisa dirantai**. Kalau butuh dua perilaku (logging + auth), gabungkan di satu berkas seperti contoh di atas.

---

## 11. Upload berkas

`routes/produk/[id]/gambar.php`:

```php
<?php

/**
* @method POST
*/
return function () {

    $id = (int) Router::param('id');

    $produk = DB::table('produk')->where('id', $id)->first();

    if (null === $produk) abort(404, 'Produk tidak ditemukan');

    $berkas = Upload::store(Request::file('gambar'), [
        'folder' => 'produk',
        'extensions' => ['jpg', 'jpeg', 'png', 'webp'],
        'max' => 2 * 1024 * 1024,
    ]);

    // ganti gambar lama kalau ada
    if (null !== $produk['gambar']) {
        Upload::delete($produk['gambar']);
    }

    DB::table('produk')->where('id', $id)->update(['gambar' => $berkas['path']]);

    return ['message' => 'Gambar diunggah', 'berkas' => $berkas];
};
```

```bash
curl -X POST -F "gambar=@foto.jpg" http://127.0.0.1:8000/produk/1/gambar
```

```json
{"message":"Gambar diunggah","berkas":{
  "nama":"20260817-9f2a….jpg",
  "nama_asli":"foto.jpg",
  "path":"produk/20260817-9f2a….jpg",
  "url":"http://127.0.0.1:8000/storage/produk/20260817-9f2a….jpg",
  "ukuran":184320,"mime":"image/jpeg","ekstensi":"jpg"}}
```

Gagal validasi melempar **422** sendiri — sama seperti `Request::validate()`.

| Opsi | Default | Arti |
| --- | --- | --- |
| `folder` | `''` | Subfolder di dalam `STORAGE_PATH` |
| `extensions` | `['jpg','jpeg','png','webp','pdf']` | Daftar putih ekstensi |
| `max` | `2097152` (2 MB) | Ukuran maksimum, dalam byte |
| `name` | `null` | Nama berkas; `null` = acak |
| `temp` | `false` | `true` = simpan ke `TEMP_PATH` |

Yang dijaga framework, supaya tidak perlu kamu pikirkan lagi:

- **Ekstensi pakai daftar putih, bukan daftar hitam.** Daftar hitam selalu bocor: `.phtml`, `.php5`, `.phar`, huruf besar.
- **Nama asli dari klien tidak pernah jadi nama berkas di disk.** Nama baru dibuat dari `random_bytes()`, supaya alamat berkas orang lain tidak bisa ditebak.
- **Isi berkas diperiksa `finfo`,** bukan `$_FILES['type']` yang dikirim klien dan sepele dipalsukan. Berkas `.php` yang dinamai `.txt` tertangkap di sini.
- **Folder tujuan dipastikan masih di dalam `STORAGE_PATH`,** begitu juga target `Upload::delete()`.
- **`.htaccess` menolak mengeksekusi `.php` di dalam `storage/` dan `tmp/`,** sebagai lapis kedua.

---

## 12. Error handling

Semua error, exception, dan fatal error ditangkap satu jalur dan dirender sesuai mode.

### Menghentikan request

```php
abort(404, 'Produk tidak ditemukan');
abort(403);                              // pesan default sesuai status
```

Pesan dari `abort()` **tetap ditampilkan di mode produksi**, karena memang ditulis untuk klien. Yang disembunyikan hanya exception yang tidak disengaja.

### Mode debug vs produksi

```php
const APP_DEBUG = true;    // false di server produksi
```

| | Debug | Produksi |
| --- | --- | --- |
| Pesan | pesan asli exception | generik (`Internal Server Error`) |
| File & baris | ya | tidak |
| Stack trace | ya | tidak |
| SQL yang gagal | ya | tidak |
| ID error | ya | ya |
| **Log lengkap** | **ya** | **ya** |

Mode hanya menentukan apa yang **dilihat klien**, bukan apa yang **dicatat**. Log selalu lengkap di `storage/logs/error-YYYY-MM-DD.log`: pesan, `file:line`, SQL + binding, stack trace, dan rantai `previous`.

Tiap response error membawa `id` (juga di header `X-Error-Id`) yang bisa dicari di log:

```json
{"message":"Internal Server Error","status":500,"id":"53175a8f22054421"}
```

```bash
grep 53175a8f22054421 storage/logs/error-*.log
```

### JSON atau HTML

Ditentukan dari header `Accept`, memakai perbandingan q-value:

| `Accept` | Hasil |
| --- | --- |
| `application/json` (atau `application/vnd.*+json`) | JSON |
| `text/html` | HTML |
| `text/html;q=0.3, application/json;q=0.9` | JSON — q lebih tinggi menang |
| `*/*`, seri, atau tidak ada | HTML |

### Warning dan notice

Tidak mematikan request — dicatat ke log lalu request lanjut, supaya kode lama yang agak sembrono tetap jalan. Yang jadi 500 hanya exception, `E_USER_ERROR`, `E_RECOVERABLE_ERROR`, dan fatal error.

### Menulis log sendiri

```php
Log::write('audit', "Produk {$id} dihapus oleh {$pengguna['nama']}\n");
// -> storage/logs/audit-2026-08-17.log
```

---

## 13. CORS

Kalau API-nya dipanggil dari browser di domain lain, atur di `config.php`:

```php
const CORS = [
    'origins' => ['*'],
    'credentials' => false,
    'methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With'],
    'max_age' => 1000,
];
```

Kalau klien mengirim cookie atau perlu `credentials`, origin-nya **harus** didaftar satu per satu:

```php
const CORS = [
    'origins' => ['https://app.contoh.id', 'https://admin.contoh.id'],
    'credentials' => true,
    …
];
```

> `origins => ['*']` bersama `credentials => true` adalah kombinasi yang **tidak sah** menurut spesifikasi CORS — browser menolak response-nya. Framework menolak mengirim `Access-Control-Allow-Credentials` selama origin-nya masih `*`, dan mencatat peringatannya ke log. Gagal ke arah aman, bukan memantulkan origin apa pun.

Preflight `OPTIONS` dijawab `204` dan tidak diteruskan ke router.

---

## 14. Ganti driver database

Cukup ubah `config.php`. Kode aplikasi tidak disentuh sama sekali.

```php
const DATABASE = [
    'default' => [
        'driver' => 'mysql',
        'host' => '127.0.0.1',
        'port' => 3306,
        'username' => 'tukang',
        'password' => 'rahasia',
        'database' => 'katalog',
        'charset' => 'utf8mb4',
    ],
];
```

PostgreSQL:

```php
'default' => [
    'driver' => 'pgsql',
    'host' => '127.0.0.1',
    'port' => 5432,
    'username' => 'postgres',
    'password' => 'rahasia',
    'database' => 'katalog',
],
```

Firebird (2.5 atau 3.0 — driver-nya sama, tidak perlu dibedakan):

```php
'default' => [
    'driver' => 'firebird',
    'host' => '127.0.0.1',
    'port' => 3050,
    'username' => 'SYSDBA',
    'password' => 'rahasia',
    'database' => '/path/menyang/database.fdb', // path .fdb di server, bukan nama database
    'charset' => 'UTF8', // cocokkan karo charset asline database
],
```

Bisa mendefinisikan beberapa koneksi sekaligus; kuncinya jadi argumen terakhir:

```php
DB::table('produk', 'gudang')->get();
DB::fetchAll('SELECT …', [], 'gudang');
Schema::create('produk', [...], 'gudang');
```

### Yang dijamin sama di keempat driver

| Hal | Perlakuan |
| --- | --- |
| **Quoting identifier** | Backtick untuk MySQL, kutip ganda untuk Postgres, SQLite & Firebird |
| **Auto increment** | `insertGetId()` selalu balikin id — di Postgres/Firebird otomatis pakai `RETURNING` |
| **Boolean** | Ditulis pakai tipe asli tiap driver, dibaca selalu `'1'`/`'0'` — `t`/`f` dari Postgres dinormalkan |
| **LIMIT / OFFSET** | Sama secara hasil. Firebird pakai `ROWS … TO …`, driver lain `LIMIT`/`OFFSET` — beda sintaks, ditambal query builder |
| **Tipe hasil** | Semua skalar jadi `string`, `NULL` tetap `null`. Pakai `casts()` untuk tipe asli |

Jaminan ini berlaku untuk query builder dan binding `{nama}`. **Begitu menulis SQL mentah** yang memakai fitur khusus driver — `RETURNING`, `ON DUPLICATE KEY`, `ILIKE`, fungsi tanggal — portabilitasnya jadi tanggung jawabmu.

**Firebird beda lebih jauh dari tiga driver lain**, cukup untuk dibaca sendiri sebelum dipakai: `DB::transaction()` tidak tersedia (bug rollback di `pdo_firebird`), identifier tanpa kutip dilipat jadi UPPERCASE, dan butuh compile ekstensi terpisah. Detail lengkapnya di [Referensi → DB → Firebird](referensi.md#firebird) dan [Deploy → Firebird](deploy.md#firebird).

---

## 15. Menulis test

Ada harness kecil tanpa dependency di `tests/lib.php`.

`tests/katalog.php`:

```php
<?php

require __DIR__ . '/lib.php';

define('URL', 'http://127.0.0.1:8000');

subject('routes/produk/index.php');

it('GET /produk balik 200 JSON', function () {
    $r = request(URL . '/produk');

    assertSame(200, $r['status'], 'status');
    assertSame('application/json; charset=UTF-8', $r['type'], 'Content-Type');
    assertCount(3, json($r)['data'], 'jumlah baris');
});

it('filter tidak valid balik 422', function () {
    $r = request(URL . '/produk?min_harga=abc');

    assertSame(422, $r['status'], 'status');
});

exit(testSummary());
```

Assertion yang tersedia: `assertSame`, `assertEquals`, `assertTrue`, `assertFalse`, `assertNull`, `assertNotNull`, `assertContains`, `assertNotContains`, `assertCount`, dan `fail()` untuk kasus khusus.

Helper `request()` dan `json()` ada di `tests/http.php` — salin kalau butuh, atau `require` berkas itu.

```bash
php tests/katalog.php
```

Kegagalan dilaporkan per berkas/route, bukan sebagai satu angka total.

> **Satu kebiasaan yang layak dipegang:** setelah menulis test, rusak dulu kodenya dengan sengaja dan pastikan test-nya merah. Test yang belum pernah terlihat gagal belum terbukti menjaga apa pun.

---

## 16. Siap deploy

Sebelum naik ke server, tiga hal yang wajib:

```php
const APP_DEBUG = false;
```

```bash
chmod -R 775 storage tmp
```

Dan pastikan `.htaccess` ikut ter-upload — di situ letak proteksi yang mencegah log dan berkas database bisa diunduh siapa saja.

Langkah lengkapnya, termasuk konfigurasi nginx dan checklist produksi: **[Deploy](deploy.md)**.
