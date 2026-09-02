<?php

// salin file iki dadi config.php, banjur ganti nilaine manut server sing dienggo
const APP_DIR = __DIR__ . '/routes';

const BASE_URL = 'http://127.0.0.1:8000';

// mode debug
//
// true  -> response error ngemot pesen asli, file:line, lan stack trace
// false -> response error mung pesen umum + id error
//
// Log tetep ditulis lengkap ing rong mode kuwi. Ing server tenanan kudu false.
const APP_DEBUG = true;

// database
//
// Tembung kunci array iki sing dienggo dadi parameter $con ing
// sql()/fetchAll()/fetchOne()/table(). Ganti driver cukup ngganti kunci
// 'driver' — kode route ora perlu diowahi.
//
// driver sing didhukung: 'sqlite', 'mysql', 'pgsql'
const DATABASE = [
    'default' => [
        'driver' => 'sqlite',
        // path relatif diitung seko folder project
        'database' => 'storage/tukang.sqlite',
    ],

    'mysql' => [
        'driver' => 'mysql',
        'host' => '127.0.0.1',
        'port' => 3306,
        'username' => 'root',
        'password' => '',
        'database' => 'nama_database',
        'charset' => 'utf8mb4',
    ],

    'pgsql' => [
        'driver' => 'pgsql',
        'host' => '127.0.0.1',
        'port' => 5432,
        'username' => 'postgres',
        'password' => '',
        'database' => 'nama_database',
    ],

    // 'database' kene path .fdb ing server Firebird, DUDU jeneng database
    // kaya driver liyane. Port bawaan Firebird 3050, dudu 3306/5432.
    //
    // Charset kudu cocog karo charset asline database — akeh database
    // Firebird lawas (aplikasi Delphi/ERP jaman ndhisik) nganggo WIN1252
    // utawa NONE, dudu UTF8. Salah nyetel iki bisa ngrusak teks Indonesia.
    //
    // Ati-ati: DB::transaction() DURUNG DIDHUKUNG ing firebird —
    // pdo_firebird nduwe bug rollBack() sing ora tenanan mbatalake owahan
    // (delengen docs/deploy.md#firebird). Operasi siji-siji tetep aman.
    'firebird' => [
        'driver' => 'firebird',
        'host' => '127.0.0.1',
        'port' => 3050,
        'username' => 'SYSDBA',
        'password' => '',
        'database' => '/path/menyang/database.fdb',
        'charset' => 'UTF8',
    ],
];

// CORS
//
// 'origins' => ['*'] cocok kanggo API publik tanpa cookie.
// Nek klien ngirim cookie utawa Authorization lan butuh 'credentials' => true,
// origin-e KUDU didhaptar siji-siji — kombinasi '*' + credentials ditolak
// browser, dadi katon kepasang nanging ora tau mlaku.
const CORS = [
    'origins' => ['*'],
    'credentials' => false,
    'methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With', 'X-HTTP-Method-Override'],
    'max_age' => 1000,
];

// storage
const TEMP_PATH = __DIR__ . '/tmp';

const STORAGE_PATH = __DIR__ . '/storage';
const STORAGE_URL = BASE_URL . '/storage';

// log error
const LOG_PATH = __DIR__ . '/storage/logs';
