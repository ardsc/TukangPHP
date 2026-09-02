# TukangPHP

> **Just Enough PHP API Framework**

Micro-framework untuk bikin REST API dengan PHP. Tanpa Composer, tanpa dependency, tanpa `vendor/`. Satu front controller, routing dari struktur folder, dan cukup fitur untuk menyelesaikan pekerjaan — berhenti di situ.

Dibuat untuk kondisi yang nyata di lapangan: server yang PHP-nya sudah lama, tidak ada akses shell, deploy masih lewat FTP, dan aplikasi lama yang harus tetap jalan sambil pelan-pelan dimodernisasi.

```php
<?php

/**
* @method GET
*/
return function () {

    return DB::table('produk')->where('aktif', true)->get();
};
```

Simpan sebagai `routes/produk.php`. Selesai — `GET /produk` sudah jadi endpoint JSON. Tidak ada file route yang perlu didaftar, tidak ada controller yang perlu diikat ke container.

## Capek?

Kamu hafal hampir semua framework PHP di dunia, tapi tak satu pun terasa pas ketika yang kamu mau cuma **menulis API**.

Setup-nya panjang. Lapisannya tebal. Dan ujungnya kamu tetap terkurung di PHP, di server yang bukan kamu yang memilihnya.

Kalau itu kamu — **kita sama.** TukangPHP ditulis buat kita.

## Kenapa begini

Framework besar itu bagus, tapi mensyaratkan banyak hal: Composer, PHP versi baru, akses shell, proses build. Di banyak proyek warisan, satu pun tidak tersedia.

TukangPHP mengambil sikap sebaliknya:

- **Nol dependency.** Yang dibutuhkan cuma PHP dan ekstensi PDO. Salin foldernya, jalan.
- **Struktur folder = daftar route.** Tidak ada berkas konfigurasi routing yang bisa ketinggalan diperbarui.
- **Kembalikan array, jadi JSON.** Tidak ada objek response yang harus dirangkai untuk kasus paling umum.
- **Ganti database cukup dari config.** SQLite waktu ngoprek, MySQL/PostgreSQL/Firebird di server (termasuk database Firebird legacy yang sudah ada), kode aplikasi sama persis.
- **Aman secara bawaan, bukan setelah dikonfigurasi.** Binding query pakai prepared statement, mode produksi tidak membocorkan detail internal, upload pakai daftar putih.

Yang **tidak** ada di sini, dan memang sengaja: ORM, sistem migrasi, template engine, dependency injection container, event system, queue. Kalau butuh itu semua, pakai Laravel — jangan pakai ini.

## Fitur

| | |
| --- | --- |
| **Routing** | Dipetakan dari struktur folder. Ruas dinamis `[id].php`. Beberapa method per route. `HEAD` otomatis mengikuti `GET`. |
| **Response** | `array` → JSON, string → `text/plain`. Kendali penuh lewat `Response::json()` kalau perlu. |
| **Database** | PDO. SQLite, MySQL, PostgreSQL, Firebird 2.5 & 3.0. Ganti driver dari config, kode tidak berubah. |
| **Query builder** | `where`/`orWhere`/`whereBetween`/`whereIn`, `join`, `groupBy`, agregat, paginasi. Identifier di-quote sesuai driver. |
| **Konsistensi driver** | Auto-increment, boolean, `LIMIT`/`OFFSET`, dan quoting berperilaku sama di semua database — kecuali `DB::transaction()` di Firebird, lihat catatan di bawah. |
| **Validasi** | 14 rule bawaan, auto-`422`, cast tipe otomatis, rule custom lewat `Validator::extend()`. |
| **Middleware** | Satu berkas `middleware.php` per folder, bisa jalan sebelum dan sesudah handler. |
| **Error handling** | Mode debug/produksi, negosiasi JSON/HTML lewat `Accept`, log selalu lengkap, ID error untuk pelacakan. |
| **Upload** | Daftar putih ekstensi, pemeriksaan isi lewat `finfo`, nama berkas acak, `422` otomatis. |
| **CORS** | Config-driven, menolak kombinasi yang tidak sah alih-alih diam-diam gagal. |
| **Test** | Harness sendiri tanpa dependency. 312 test, dijalankan di kelima driver. |

> **Firebird:** `DB::transaction()` **tidak didukung** — `pdo_firebird` punya bug rollback yang dikonfirmasi tidak benar-benar membatalkan perubahan (lihat [Deploy → Firebird](docs/deploy.md#firebird)). Operasi satuan (insert/update/delete tanpa transaksi) aman dipakai seperti biasa.

## Persyaratan

- **PHP 7.2** atau lebih baru (Firebird lewat `pdo_firebird` — cek `php -m` di server tujuan, ekstensi ini tidak selalu ikut bawaan)
- **PDO** + driver yang dipakai: `pdo_sqlite`, `pdo_mysql`, `pdo_pgsql`, atau `pdo_firebird`
- `fileinfo` (untuk upload), `curl` (untuk menjalankan test)
- Apache dengan `mod_rewrite`, atau nginx — lihat [Deploy](docs/deploy.md)

Tidak butuh Composer.

## Mulai dalam 5 menit

```bash
cp config.example.php config.php
php -S 127.0.0.1:8000 index.php
```

Bawaannya SQLite di `storage/tukang.sqlite`, jadi belum perlu menyiapkan database apa pun.

Buat `routes/halo.php`:

```php
<?php

/**
* @method GET
*/
return function () {

    return ['pesan' => 'Halo dunia'];
};
```

```bash
curl http://127.0.0.1:8000/halo
# {"pesan":"Halo dunia"}
```

Sudah ada API yang jalan. Lanjut ke [Panduan](docs/panduan.md) untuk membangun sesuatu yang sungguhan.

## Contoh yang bisa langsung dicoba

Framework ini membawa route contoh untuk tiap fiturnya, dan tiap contoh punya test-nya sendiri — jadi kalau ada yang rusak, ketahuan, bukan diam-diam basi.

```bash
curl http://127.0.0.1:8000/contoh
```

| Route | Yang didemokan |
| --- | --- |
| `GET /contoh` | Return array → JSON |
| `GET /contoh/teks` | Return string → `text/plain` |
| `GET /contoh/produk` | Query database, limit/offset, validasi |
| `GET /contoh/produk/{id}` | Ruas dinamis |
| `GET /contoh/produk/halaman` | Paginasi + agregat |
| `GET /contoh/db/{driver}` | Query yang sama di sqlite / mysql / pgsql / firebird — nama koneksi ikut nama key di `config.php` |
| `GET /contoh/aman/profil` | Middleware (logging + auth) |
| `POST /contoh/unggah` | Upload berkas |
| `POST /contoh/kirim` | Pencocokan method, 405 |
| `GET /contoh/validasi` | Validasi request, 422 |
| `GET /contoh/manual` | Route yang mengatur response-nya sendiri |
| `GET /contoh/error/*` | Exception, fatal error, `abort()`, query gagal |

## Dokumentasi

| | |
| --- | --- |
| **[Panduan](docs/panduan.md)** | Bangun satu API dari nol sampai selesai, memakai seluruh fitur secara berurutan |
| **[Referensi](docs/referensi.md)** | Seluruh class dan method, satu per satu |
| **[Deploy](docs/deploy.md)** | Apache, nginx, checklist produksi, environment test |

## Struktur

```
.
├── .htaccess               # rewrite ke index.php + proteksi berkas
├── config.example.php      # template konfigurasi
├── config.php              # konfigurasi lokal (gitignore)
├── index.php               # front controller — cuma urutan boot
├── core/
│   ├── bootstrap.php       # daftarkan autoloader + require helpers
│   ├── autoload.php        # spl_autoload_register untuk core/classes/
│   ├── helpers.php         # fungsi kecil: abort, bcrypt, dd, …
│   └── classes/            # satu class satu berkas, dimuat autoloader
│       ├── Config.php              ├── QueryBuilder.php
│       ├── Cors.php                ├── Request.php
│       ├── DB.php                  ├── Response.php
│       ├── DatabaseException.php   ├── Router.php
│       ├── ErrorHandler.php        ├── Schema.php
│       ├── HttpException.php       ├── Upload.php
│       ├── Log.php                 └── Validator.php
├── routes/                 # handler, dipetakan dari URL
├── docs/                   # dokumentasi
├── tests/                  # harness + suite test
├── container/              # environment test (Apple Container)
├── storage/                # upload; log di storage/logs
└── tmp/                    # berkas sementara
```

Isi `index.php` seluruhnya:

```php
require __DIR__ . '/config.php';

ob_start();

require __DIR__ . '/core/bootstrap.php';

ErrorHandler::boot();
Cors::boot();
Request::boot();

Router::dispatch();
```

## Test

```bash
sh container/test.sh
```

312 test: autoload dan bootstrap, layer database di kelima driver (sqlite, mysql, pgsql, firebird 2.5, firebird 3.0), dan seluruh route contoh lewat HTTP betulan — termasuk pengecekan bahwa mode produksi tidak membocorkan apa pun dan berkas sensitif tidak bisa diunduh.

Detail environment-nya ada di [Deploy → Environment test](docs/deploy.md#environment-test).
