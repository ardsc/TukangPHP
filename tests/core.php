<?php

// ============================================================================
// Bootstrap lan autoload.
//
// Saiki kabeh perpustakaan wujude kelas, dadi autoloader pancen nyangga
// meh kabeh framework — dudu mung telu kelas kaya sadurunge. Sing dijajal ing
// kene: kelas tenanan ditemokake liwat spl_autoload_register, dudu merga
// kebeneran wis di-require ing ngendi-endi.
// ============================================================================

require __DIR__ . "/lib.php";

$kelas = [
    "Config",
    "Cors",
    "Upload",
    "DB",
    "DatabaseException",
    "ErrorHandler",
    "HttpException",
    "Log",
    "QueryBuilder",
    "Request",
    "Response",
    "Router",
    "Schema",
    "Validator",
];

subject("core/autoload.php");

it("durung ono kelas framework sing kemuat sadurunge dienggo", function () use ($kelas) {
    // bootstrap durung di-require ing titik iki — mung lib.php
    foreach ($kelas as $jeneng) {
        assertFalse(class_exists($jeneng, false), "{$jeneng} durung kemuat");
    }
});

require __DIR__ . "/../config.php";
require __DIR__ . "/../core/bootstrap.php";

it("bootstrap ora ndadak muat kelas siji-sijia", function () use ($kelas) {
    // bootstrap mung ngemot autoload.php lan helpers.php; kabeh kelas kudu
    // isih adhem nganti pisanan disebut
    foreach ($kelas as $jeneng) {
        assertFalse(class_exists($jeneng, false), "{$jeneng} isih durung kemuat");
    }
});

it("autoloader kedaftar", function () {
    $terdaftar = spl_autoload_functions();

    assertTrue(is_array($terdaftar) and count($terdaftar) > 0, "ono autoloader kedaftar");
});

it("saben kelas ketemu otomatis nalika sepisanan dienggo", function () use ($kelas) {
    foreach ($kelas as $jeneng) {
        // parameter kapindho true = oleh nglakoni autoload
        assertTrue(class_exists($jeneng), "{$jeneng} ketemu autoloader");
    }
});

it("saben kelas nduwe berkas dhewe ing core/classes", function () use ($kelas) {
    foreach ($kelas as $jeneng) {
        $berkas = dirname(__DIR__) . "/core/classes/{$jeneng}.php";

        assertTrue(is_file($berkas), "core/classes/{$jeneng}.php ono");

        if (!is_file($berkas)) continue;

        $reflector = new ReflectionClass($jeneng);

        assertSame(realpath($berkas), realpath($reflector->getFileName()), "{$jeneng} dimuat seko berkase dhewe");
    }
});

it("kelas sing pancen ora ono ora nyebabake error", function () {
    assertFalse(class_exists("KelasSingOraTauAno"), "kelas ora ono balik false");
});

it("jeneng kelas aneh ora bisa nuding menyang berkas njaba core/classes", function () {
    foreach (["../config", "..\\config", "Foo/Bar", "Foo.Bar", "App\\DB"] as $jahat) {
        assertFalse(class_exists($jahat), "'{$jahat}' ditolak");
    }
});

it("kelas hasil autoload pancen bisa dienggo", function () {
    $e = new HttpException(404, "ora ketemu");

    assertSame(404, $e->status, "status HttpException");

    assertTrue(DB::table("apa_wae", "sqlite") instanceof QueryBuilder, "DB::table() mbalekake QueryBuilder");

    assertSame("Not Found", Response::statusText(404), "Response::statusText");
});


subject("core/helpers.php");

it("mung fungsi cilik sing isih dadi fungsi", function () {
    $fungsi = ["abort", "escapeHtml", "errorInput", "bcrypt", "bcrypt_verify", "generateToken", "dd"];

    foreach ($fungsi as $jeneng) {
        assertTrue(function_exists($jeneng), "fungsi {$jeneng}() ono");
    }
});

it("namespace global ora dikotori jeneng umum", function () {
    // Kabeh pustaka wujude kelas, dadi jeneng-jeneng umum iki kudu tetep
    // kosong — supaya kode aplikasi bebas nganggo jeneng kuwi tanpa tabrakan
    // karo framework.
    $umum = [
        "connection", "sql", "fetchAll", "fetchOne", "lastInsertId", "table",
        "schemaCreate", "schemaDrop", "schemaHasTable", "quoteIdentifier",
        "validate", "validateRequest", "requestQuery", "requestData", "requestFile",
        "bearerToken", "routeParam", "dispatch", "bootRequest", "bootCors",
        "bootErrorHandler", "appDebug", "logPath", "wantsJson",
        "intCheck", "emailCheck", "requiredCheck",
    ];

    foreach ($umum as $jeneng) {
        assertFalse(function_exists($jeneng), "jeneng global {$jeneng}() ora dienggo framework");
    }
});

it("abort() nggawe HttpException kanthi status sing bener", function () {
    $kena = null;

    try {
        abort(403, "ora oleh mlebu");
    } catch (HttpException $e) {
        $kena = $e;
    }

    assertNotNull($kena, "exception kacekel");

    if (null === $kena) return;

    assertSame(403, $kena->status, "status");
    assertSame("ora oleh mlebu", $kena->getMessage(), "pesen");
});


subject("core/bootstrap.php");

it("bootstrap ora nglakoni apa-apa dhewe", function () {
    // ora ono output, ora ono handler sing dipasang, ora ono koneksi sing
    // dibukak — mula aman di-require seko skrip CLI kaya test iki
    assertSame([], DB::opened(), "durung ono koneksi sing kebukak");
    assertSame("", (string) ob_get_contents(), "bootstrap ora ngetokake output");
});


subject("core/classes/Validator.php");

it("aturan bawaan mlaku", function () {
    $hasil = Validator::make(
        ["nama" => "Aan", "umur" => "30", "email" => "salah"],
        ["nama" => "required|string|max:100", "umur" => "required|int|min:17", "email" => "email"]
    );

    assertTrue(isset($hasil["errors"]["email"]), "email salah kecekel");
    assertFalse(isset($hasil["errors"]["nama"]), "nama lolos");
    assertFalse(isset($hasil["errors"]["umur"]), "umur lolos");
});

it("aturan in: mung mbandhingake karo dhaptar pilihan", function () {
    // sing dibandhingake kudu MUNG dhaptar pilihane. Nek argumen internal
    // (jeneng field, array $rules, array $data) melu keseret, nilai sing
    // kebeneran padha karo jeneng field-e bakal mesthi lolos
    $hasil = Validator::make(["status" => "status"], ["status" => "in:aktif,nonaktif"]);

    assertTrue(isset($hasil["errors"]["status"]), "nilai sing padha karo jeneng field tetep ditolak");

    $lolos = Validator::make(["status" => "aktif"], ["status" => "in:aktif,nonaktif"]);

    assertFalse(isset($lolos["errors"]["status"]), "nilai sing bener lolos");
});

it("Validator::extend nambah aturan anyar", function () {
    Validator::extend("genap", function ($rules, $data, $field) {
        if (0 == $data[$field] % 2) return [];

        return [$field => "Kudu angka genap"];
    });

    $gagal = Validator::make(["n" => "7"], ["n" => "genap"]);
    $lolos = Validator::make(["n" => "8"], ["n" => "genap"]);

    assertTrue(isset($gagal["errors"]["n"]), "7 ditolak");
    assertFalse(isset($lolos["errors"]["n"]), "8 lolos");

    Validator::forget("genap");
});

it("aturan uga bisa didaftar liwat fungsi {aturan}Check", function () {
    // cara adhedhasar konvensi — ora perlu diselarasake liwat extend()
    if (!function_exists("ganjilCheck")) {
        eval('function ganjilCheck($rules, $data, $field) {
            return 1 == $data[$field] % 2 ? [] : [$field => "Kudu angka ganjil"];
        }');
    }

    $gagal = Validator::make(["n" => "8"], ["n" => "ganjil"]);
    $lolos = Validator::make(["n" => "7"], ["n" => "ganjil"]);

    assertTrue(isset($gagal["errors"]["n"]), "8 ditolak");
    assertFalse(isset($lolos["errors"]["n"]), "7 lolos");
});

it("aturan int/numeric/string pancen ngowahi tipe asile", function () {
    // Fungsi aturan nampa $data kanthi nilai, dadi cast ora bisa dilakoni
    // ing njerone — kudu ing sisi sing nyekel datane.
    $hasil = Validator::make(
        ["umur" => "30", "harga" => "1.500,25", "kode" => 12345],
        ["umur" => "int", "harga" => "numeric", "kode" => "string"]
    );

    assertSame([], $hasil["errors"], "ora ono error");
    assertSame(30, $hasil["data"]["umur"], "umur dadi int");
    assertSame(1500.25, $hasil["data"]["harga"], "harga dadi float, format Indonesia");
    assertSame("12345", $hasil["data"]["kode"], "kode dadi string");
});

it("'int' ora mbuwang titik desimal", function () {
    $hasil = Validator::make(["n" => "30.5"], ["n" => "int"]);

    assertSame(30, $hasil["data"]["n"], "30.5 dadi 30, dudu 305");
});

it("field tanpa aturan tipe ora diowahi", function () {
    $hasil = Validator::make(["nama" => "Aan", "n" => "007"], ["nama" => "required", "n" => "required"]);

    assertSame("Aan", $hasil["data"]["nama"], "nama tetep string");
    assertSame("007", $hasil["data"]["n"], "angka tanpa aturan tipe tetep string apa anane");
});

it("field kosong dadi null, dudu 0 utawa string kosong", function () {
    $hasil = Validator::make([], ["umur" => "int", "kode" => "string"]);

    assertNull($hasil["data"]["umur"], "umur null");
    assertNull($hasil["data"]["kode"], "kode null");
});

it("nilai sing gagal validasi ora dicast", function () {
    // pesen error kudu tetep nuduhake apa sing dikirim klien
    $hasil = Validator::make(["umur" => "sewelas"], ["umur" => "int"]);

    assertTrue(isset($hasil["errors"]["umur"]), "ono error");
    assertSame("sewelas", $hasil["data"]["umur"], "nilai asli ora diowahi dadi 0");
});

it("error sing pisanan sing menang, dudu sing pungkasan", function () {
    // "sewelas" gagal ing aturan int. Aturan max:100 sing mburi mbandhingake
    // string karo angka lan uga gagal — nanging pesen sing bener kanggo klien
    // kuwi sing kapisan, dudu "Tidak boleh lebih dari 100".
    $hasil = Validator::make(["umur" => "sewelas"], ["umur" => "int|min:17|max:100"]);

    assertSame("Harus berformat angka", $hasil["errors"]["umur"], "pesen kapisan sing dienggo");
});

it("cast mlaku uga kanggo field wujud array", function () {
    $hasil = Validator::make(["umur" => ["30", "41"]], ["umur" => "int"]);

    assertSame([], $hasil["errors"], "ora ono error");
    assertSame([30, 41], $hasil["data"]["umur"], "saben unsur dicast");
});

it("aturan sing ora ono nglempar exception", function () {
    $kena = false;

    try {
        Validator::make(["a" => "1"], ["a" => "aturanngawur"]);
    } catch (RuntimeException $e) {
        $kena = true;

        assertContains("aturanngawur", $e->getMessage(), "pesen nyebut jeneng aturan");
    }

    assertTrue($kena, "exception kacekel");
});


subject("core/classes/DB.php [transaksi]");

it("transaction() rollback uga nalika sing mbledhos Error, dudu Exception", function () {
    // Ing PHP 7, TypeError lan Error liyane DUDU keturunan Exception. Nyekel
    // Exception thok ateges transaksi ditinggal kebukak lan barise kadhung mlebu.
    Schema::drop("uji_tx", "sqlite");
    Schema::create("uji_tx", ["id" => "id", "nama" => "string:20"], "sqlite");

    $kena = false;

    try {
        DB::transaction(function () {
            DB::table("uji_tx", "sqlite")->insert(["nama" => "A"]);

            $kosong = null;
            $kosong->metodeSingOraAno();
        }, "sqlite");
    } catch (Throwable $e) {
        $kena = true;
    }

    assertTrue($kena, "Error diterusake menyang sing manggil");
    assertSame(0, DB::table("uji_tx", "sqlite")->count(), "baris dibatalake");

    Schema::drop("uji_tx", "sqlite");
});


subject("core/classes/Response.php");

it("json_encode sing gagal nglempar exception, ora meneng-meneng ngirim kosong", function () {
    // nilai dudu UTF-8 sing sah — umume teka seko kolom database sing
    // encoding-e ora diurus
    $kena = false;

    ob_start();

    try {
        Response::json(["nama" => "Aan" . chr(0xB1) . "x"]);
    } catch (RuntimeException $e) {
        $kena = true;

        assertContains("UTF-8", $e->getMessage(), "pesen nyebut sebabe");
    }

    ob_end_clean();

    assertTrue($kena, "exception kacekel");
});

it("send(null) ora nempel header apa-apa", function () {
    // dienggo route sing wis ngatur response-e dhewe
    ob_start();

    Response::send(null);

    $isi = ob_get_clean();

    assertSame("", $isi, "ora ono sing diketokake");
});


subject("core/classes/Cors.php");

it("origins ['*'] ngasilake '*'", function () {
    $config = ["origins" => ["*"], "credentials" => false];

    assertSame("*", Cors::resolveOrigin("https://apa.wae", $config), "kabeh origin oleh");
});

it("dhaptar origin sing cetha mung nampa sing kedaftar", function () {
    $config = ["origins" => ["https://app.contoh.id", "https://admin.contoh.id"]];

    assertSame("https://app.contoh.id", Cors::resolveOrigin("https://app.contoh.id", $config), "sing kedaftar");
    assertNull(Cors::resolveOrigin("https://jahat.example", $config), "sing ora kedaftar ditolak");
});

it("pencocokan origin ora mbedakake gedhe-cilike huruf", function () {
    $config = ["origins" => ["https://App.Contoh.ID"]];

    assertNotNull(Cors::resolveOrigin("https://app.contoh.id", $config), "cocog");
});

it("origin sing mirip ora keliru dianggep cocog", function () {
    $config = ["origins" => ["https://contoh.id"]];

    foreach (["https://contoh.id.jahat.example", "https://xcontoh.id", "http://contoh.id"] as $jahat) {
        assertNull(Cors::resolveOrigin($jahat, $config), "'{$jahat}' ditolak");
    }
});

it("config nggabung karo bawaan", function () {
    $config = Cors::config();

    assertTrue(is_array($config["methods"]), "methods ono");
    assertTrue(isset($config["credentials"]), "credentials ono");
});


subject("core/classes/Upload.php");

it("jeneng berkas digawe acak, ora njukuk jeneng seko klien", function () {
    $siji = Upload::randomName("jpg");
    $loro = Upload::randomName("jpg");

    assertTrue($siji !== $loro, "loro jeneng beda");
    assertTrue((bool) preg_match('/^[0-9]{8}-[a-f0-9]{32}\.jpg$/', $siji), "polane bener: " . $siji);
});

it("delete ora bisa mbusak berkas ing njaba storage", function () {
    $njaba = Config::basePath() . "/config.php";

    assertTrue(is_file($njaba), "berkas target ono kanggo dijajal");

    assertFalse(Upload::delete("../config.php"), "path traversal ditolak");
    assertFalse(Upload::delete("../../etc/passwd"), "path traversal jero ditolak");

    assertTrue(is_file($njaba), "berkas isih utuh");
});

it("formatSize kebaca manungsa", function () {
    assertSame("512 B", Upload::formatSize(512), "byte");
    assertSame("2 KB", Upload::formatSize(2048), "kilobyte");
    assertSame("1.5 MB", Upload::formatSize(1572864), "megabyte");
});

exit(testSummary());
