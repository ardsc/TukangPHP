<?php

// ============================================================================
// TASK 2 + TASK 4 — test route /contoh liwat HTTP tenanan.
//
// Butuh rong server sing mlaku (container/serve.sh):
//   :8080  APP_DEBUG=1
//   :8081  APP_DEBUG=0
//
// Sing dicek saben route: status code, Content-Type, lan isi response.
// ============================================================================

require __DIR__ . "/lib.php";

$debug_url = getenv("TEST_DEBUG_URL");
$prod_url = getenv("TEST_PROD_URL");

if (false === $debug_url) $debug_url = "http://127.0.0.1:8080";
if (false === $prod_url) $prod_url = "http://127.0.0.1:8081";

define("URL_DEBUG", rtrim($debug_url, "/"));
define("URL_PROD", rtrim($prod_url, "/"));

function request($url, $options = [])
{
    $method = isset($options["method"]) ? $options["method"] : "GET";
    $headers = isset($options["headers"]) ? $options["headers"] : [];
    $body = isset($options["body"]) ? $options["body"] : null;

    $handle = curl_init();

    curl_setopt($handle, CURLOPT_URL, $url);
    curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($handle, CURLOPT_HEADER, true);
    curl_setopt($handle, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($handle, CURLOPT_TIMEOUT, 15);
    curl_setopt($handle, CURLOPT_PATH_AS_IS, true);

    // curl nambahi 'Accept: */*' dhewe nek ora dijaluk liya — kanggo test
    // negosiasi isi, kudu bisa ngirim request tanpa Accept babar pisan
    $kirim = $headers;

    $duwe_accept = false;

    foreach ($kirim as $header) {
        if (0 === stripos($header, "accept:")) $duwe_accept = true;
    }

    if (!$duwe_accept) $kirim[] = "Accept:";

    curl_setopt($handle, CURLOPT_HTTPHEADER, $kirim);

    if (null !== $body) curl_setopt($handle, CURLOPT_POSTFIELDS, $body);

    $raw = curl_exec($handle);

    if (false === $raw) {
        $error = curl_error($handle);

        curl_close($handle);

        throw new RuntimeException("Request menyang {$url} gagal: {$error}");
    }

    $size = curl_getinfo($handle, CURLINFO_HEADER_SIZE);
    $status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $type = curl_getinfo($handle, CURLINFO_CONTENT_TYPE);

    curl_close($handle);

    $head = substr($raw, 0, $size);

    $parsed = [];

    foreach (explode("\r\n", $head) as $line) {
        if (false === strpos($line, ":")) continue;

        list($name, $value) = explode(":", $line, 2);

        $parsed[strtolower(trim($name))] = trim($value);
    }

    return [
        "status" => (int) $status,
        "type" => (string) $type,
        "headers" => $parsed,
        "body" => substr($raw, $size),
    ];
}

function json($response)
{
    $decoded = json_decode($response["body"], true);

    if (null === $decoded) {
        fail("body dudu JSON sing sah: " . shorten($response["body"]));

        return [];
    }

    return $decoded;
}

// Detail internal sing ora oleh tau metu ing mode production
function assertOraBocor($response, $label)
{
    $rahasia = [
        "/var/www",
        ".php",
        "SQLSTATE",
        "SELECT",
        "tabel_rahasia",
        "Stack trace",
        "PDOException",
        "DatabaseException",
        "RuntimeException",
    ];

    foreach ($rahasia as $jarwa) {
        assertNotContains($jarwa, $response["body"], "{$label} mbocorake '{$jarwa}'");
    }
}


// ============================================================================
// routes/contoh/index.php — return array
// ============================================================================

subject("routes/contoh/index.php");

it("GET /contoh balik 200 JSON", function () {
    $r = request(URL_DEBUG . "/contoh");

    assertSame(200, $r["status"], "status");
    assertSame("application/json; charset=UTF-8", $r["type"], "Content-Type");

    $data = json($r);

    assertSame("TukangPHP", $data["framework"], "isi kunci framework");
    assertTrue(is_array($data["contoh"]), "dhaptar contoh ono");
});


// ============================================================================
// routes/contoh/teks.php — return string
// ============================================================================

subject("routes/contoh/teks.php");

it("GET /contoh/teks balik 200 text/plain", function () {
    $r = request(URL_DEBUG . "/contoh/teks");

    assertSame(200, $r["status"], "status");
    assertSame("text/plain; charset=UTF-8", $r["type"], "Content-Type");
    assertContains("Halo seko TukangPHP", $r["body"], "isi");
});

it("string ora dibungkus JSON lan ora dadi text/html", function () {
    $r = request(URL_DEBUG . "/contoh/teks");

    assertNotContains("text/html", $r["type"], "dudu html");
    assertNotContains('{"', $r["body"], "ora dibungkus JSON");
});


// ============================================================================
// routes/contoh/produk/index.php — query database
// ============================================================================

subject("routes/contoh/produk/index.php");

it("GET /contoh/produk balik dhaptar produk", function () {
    $r = request(URL_DEBUG . "/contoh/produk");

    assertSame(200, $r["status"], "status");
    assertSame("application/json; charset=UTF-8", $r["type"], "Content-Type");

    $data = json($r);

    assertSame(5, $data["total"], "total produk");
    assertCount(5, $data["data"], "cacah baris");
    assertSame("Keyboard Mekanik", $data["data"][0]["nama"], "baris kapisan");
});

it("casts() ngasilake tipe JSON sing bener, dudu kabeh string", function () {
    $data = json(request(URL_DEBUG . "/contoh/produk?limit=1"));

    $baris = $data["data"][0];

    assertSame("integer", gettype($baris["id"]), "id dadi angka ing JSON");
    assertSame("boolean", gettype($baris["aktif"]), "aktif dadi boolean ing JSON");
});

it("limit lan offset ngowahi asile", function () {
    $data = json(request(URL_DEBUG . "/contoh/produk?limit=2&offset=3"));

    assertCount(2, $data["data"], "rong baris");
    assertSame(4, $data["data"][0]["id"], "mulai seko id 4");
    assertSame(5, $data["total"], "total ora keno limit");
});

it("filter kategori nyaring lan ngowahi total", function () {
    $data = json(request(URL_DEBUG . "/contoh/produk?kategori=display"));

    assertSame(1, $data["total"], "total display");
    assertCount(1, $data["data"], "sak baris");
});

it("limit ing njaba watesan balik 422", function () {
    $r = request(URL_DEBUG . "/contoh/produk?limit=999");

    assertSame(422, $r["status"], "status");
});


// ============================================================================
// routes/contoh/produk/[id].php — ruas dinamis
// ============================================================================

subject("routes/contoh/produk/[id].php");

it("GET /contoh/produk/3 njukuk nilai ruas dinamis", function () {
    $r = request(URL_DEBUG . "/contoh/produk/3");

    assertSame(200, $r["status"], "status");

    $data = json($r);

    assertSame("3", $data["params"]["id"], "Router::param('id')");
    assertSame("Monitor 24 Inci", $data["data"]["nama"], "produk sing bener");
});

it("ruas harfiah menang tinimbang ruas dinamis", function () {
    // /contoh/produk kudu tekan index.php, dudu [id].php
    $data = json(request(URL_DEBUG . "/contoh/produk"));

    assertTrue(isset($data["total"]), "sing kebukak index.php, dudu [id].php");
});

it("id sing dudu angka balik 404", function () {
    $r = request(URL_DEBUG . "/contoh/produk/abc", ["headers" => ["Accept: application/json"]]);

    assertSame(404, $r["status"], "status");

    $data = json($r);

    assertContains("kudu angka", $data["message"], "pesen");
});

it("id sing ora ono balik 404", function () {
    $r = request(URL_DEBUG . "/contoh/produk/9999", ["headers" => ["Accept: application/json"]]);

    assertSame(404, $r["status"], "status");
});


// ============================================================================
// routes/contoh/db/[driver].php — telu driver liwat HTTP
// ============================================================================

subject("routes/contoh/db/[driver].php");

foreach (["sqlite", "mysql", "pgsql"] as $driver) {

    it("GET /contoh/db/{$driver} nglakoni query ing driver {$driver}", function () use ($driver) {
        $r = request(URL_DEBUG . "/contoh/db/{$driver}");

        assertSame(200, $r["status"], "status");
        assertSame("application/json; charset=UTF-8", $r["type"], "Content-Type");

        $data = json($r);

        if (empty($data)) return;

        assertSame($driver, $data["driver"], "driver sing kepakai");
        assertSame(5, $data["cacah_kabeh"], "cacah kabeh baris");
        assertSame(4, $data["cacah_aktif"], "cacah baris aktif");
        assertCount(3, $data["telu_paling_larang"], "telu paling larang");
        assertSame("Monitor 24 Inci", $data["telu_paling_larang"][0]["nama"], "paling larang");
        assertCount(4, $data["offset_tanpa_limit"], "OFFSET tanpa LIMIT");
    });
}

it("hasil telu driver persis padha", function () {
    $asil = [];

    foreach (["sqlite", "mysql", "pgsql"] as $driver) {
        $data = json(request(URL_DEBUG . "/contoh/db/{$driver}"));

        if (empty($data)) return;

        // sql_sing_digawe pancen beda (quoting), mula ora melu dibandhingake
        unset($data["sql_sing_digawe"], $data["koneksi"], $data["driver"]);

        $asil[$driver] = $data;
    }

    assertSame($asil["sqlite"], $asil["mysql"], "sqlite vs mysql");
    assertSame($asil["sqlite"], $asil["pgsql"], "sqlite vs pgsql");
});

it("quoting identifier beda-beda manut driver", function () {
    $mysql = json(request(URL_DEBUG . "/contoh/db/mysql"));
    $pgsql = json(request(URL_DEBUG . "/contoh/db/pgsql"));

    if (empty($mysql) or empty($pgsql)) return;

    assertContains("`produk_contoh`", $mysql["sql_sing_digawe"], "mysql nganggo backtick");
    assertContains('"produk_contoh"', $pgsql["sql_sing_digawe"], "pgsql nganggo kutip ganda");
});

it("koneksi sing ora ono ing config balik 404", function () {
    $r = request(URL_DEBUG . "/contoh/db/oracle", ["headers" => ["Accept: application/json"]]);

    assertSame(404, $r["status"], "status");

    $data = json($r);

    assertContains("oracle", $data["message"], "pesen nyebut jeneng koneksi");
});


// ============================================================================
// routes/contoh/aman/ — middleware
// ============================================================================

subject("routes/contoh/aman/middleware.php");

it("tanpa header Authorization balik 401", function () {
    $r = request(URL_DEBUG . "/contoh/aman/profil", ["headers" => ["Accept: application/json"]]);

    assertSame(401, $r["status"], "status");
});

it("token salah balik 403", function () {
    $r = request(URL_DEBUG . "/contoh/aman/profil", [
        "headers" => ["Accept: application/json", "Authorization: Bearer salah"],
    ]);

    assertSame(403, $r["status"], "status");
});

it("token bener nerusake menyang handler", function () {
    $r = request(URL_DEBUG . "/contoh/aman/profil", [
        "headers" => ["Accept: application/json", "Authorization: Bearer rahasia-banget"],
    ]);

    assertSame(200, $r["status"], "status");

    $data = json($r);

    assertSame("Aan", $data["pengguna"]["nama"], "hasil middleware mlebu dadi argumen handler");
    assertSame("admin", $data["pengguna"]["peran"], "peran");
});

it("middleware nulis log akses", function () {
    $berkas = dirname(__DIR__) . "/storage/logs/akses-" . date("Y-m-d") . ".log";

    request(URL_DEBUG . "/contoh/aman/profil", [
        "headers" => ["Authorization: Bearer rahasia-banget"],
    ]);

    clearstatcache();

    assertTrue(is_file($berkas), "berkas log akses digawe");

    if (is_file($berkas)) {
        assertContains("/contoh/aman/profil", file_get_contents($berkas), "isi log");
    }
});


// ============================================================================
// routes/contoh/kirim.php — pencocokan method
// ============================================================================

subject("routes/contoh/kirim.php");

it("GET menyang route POST balik 405 + header Allow", function () {
    $r = request(URL_DEBUG . "/contoh/kirim", ["headers" => ["Accept: application/json"]]);

    assertSame(405, $r["status"], "status");
    assertSame("POST", isset($r["headers"]["allow"]) ? $r["headers"]["allow"] : null, "header Allow");
});

it("POST JSON ditampa lan dibalekake", function () {
    $r = request(URL_DEBUG . "/contoh/kirim", [
        "method" => "POST",
        "headers" => ["Content-Type: application/json"],
        "body" => '{"nama":"Aan","umur":30}',
    ]);

    assertSame(200, $r["status"], "status");

    $data = json($r);

    assertSame("Aan", $data["data"]["nama"], "body kebaca");
});


// ============================================================================
// routes/contoh/validasi.php
// ============================================================================

subject("routes/contoh/validasi.php");

it("field wajib sing kosong balik 422", function () {
    $r = request(URL_DEBUG . "/contoh/validasi?nama=Aan");

    assertSame(422, $r["status"], "status");

    $data = json($r);

    assertTrue(isset($data["errors"]["umur"]), "error kanggo field umur");
});

it("nilai sing lolos balik 200", function () {
    $r = request(URL_DEBUG . "/contoh/validasi?nama=Aan&umur=30&status=aktif");

    assertSame(200, $r["status"], "status");

    $data = json($r);

    assertSame("Aan", $data["data"]["nama"], "data bali");
});

it("aturan 'int' ngasilake angka ing JSON, dudu string", function () {
    $data = json(request(URL_DEBUG . "/contoh/validasi?nama=Aan&umur=30"));

    assertSame("integer", gettype($data["data"]["umur"]), "umur dadi angka");
    assertSame(30, $data["data"]["umur"], "nilaine bener");
    assertSame("string", gettype($data["data"]["nama"]), "nama tetep string");
});

it("field opsional sing ora dikirim tetep null", function () {
    $data = json(request(URL_DEBUG . "/contoh/validasi?nama=Aan&umur=30"));

    assertNull($data["data"]["email"], "email null");
    assertNull($data["data"]["status"], "status null");
});

it("pesen error sing metu pesen sing paling jelas", function () {
    $r = request(URL_DEBUG . "/contoh/validasi?nama=Aan&umur=sewelas");

    assertSame(422, $r["status"], "status");

    $data = json($r);

    assertSame("Harus berformat angka", $data["errors"]["umur"], "dudu pesen min/max");
});


// ============================================================================
// Error handler — mode debug
// ============================================================================

subject("core/errors.php [mode debug]");

it("exception ing callback balik 500 + stack trace", function () {
    $r = request(URL_DEBUG . "/contoh/error/exception", ["headers" => ["Accept: application/json"]]);

    assertSame(500, $r["status"], "status");
    assertSame("application/json; charset=UTF-8", $r["type"], "Content-Type");

    $data = json($r);

    assertSame("RuntimeException", $data["debug"]["type"], "jinis exception");
    assertContains("exception.php", $data["debug"]["file"], "berkas asal");
    assertTrue(is_array($data["debug"]["trace"]), "stack trace ono");
    assertTrue(strlen($data["id"]) > 0, "id error ono");
});

it("fatal error dicekel shutdown handler", function () {
    $r = request(URL_DEBUG . "/contoh/error/fatal", ["headers" => ["Accept: application/json"]]);

    assertSame(500, $r["status"], "status");

    $data = json($r);

    assertContains("undefined function", $data["debug"]["message"], "pesen fatal");
    assertContains("fatal.php", $data["debug"]["file"], "berkas asal");
});

it("gagal query nuduhake SQL ing mode debug", function () {
    $r = request(URL_DEBUG . "/contoh/error/database", ["headers" => ["Accept: application/json"]]);

    assertSame(500, $r["status"], "status");

    $data = json($r);

    assertContains("tabel_rahasia", $data["debug"]["sql"], "SQL katon");
    assertTrue(isset($data["debug"]["previous"]), "exception asli melu dilampirake");
});

it("abort(404) nggawa pesen dhewe", function () {
    $r = request(URL_DEBUG . "/contoh/error/abort", ["headers" => ["Accept: application/json"]]);

    assertSame(404, $r["status"], "status");

    $data = json($r);

    assertContains("katalog", $data["message"], "pesen");
});

it("route sing ora ono balik 404", function () {
    $r = request(URL_DEBUG . "/contoh/apa-wae", ["headers" => ["Accept: application/json"]]);

    assertSame(404, $r["status"], "status");
});

it("middleware.php ora bisa dijaluk langsung", function () {
    $r = request(URL_DEBUG . "/contoh/aman/middleware", ["headers" => ["Accept: application/json"]]);

    assertSame(404, $r["status"], "status");
});

it("berkas sing ora mbalekake Closure ora dadi route", function () {
    $r = request(URL_DEBUG . "/contoh/_seed", ["headers" => ["Accept: application/json"]]);

    assertSame(404, $r["status"], "status");
});

it("ruas ../ ora bisa mabur metu seko folder routes", function () {
    foreach (["/contoh/../config", "/%2e%2e/config", "/contoh/%2e%2e/%2e%2e/config"] as $jalur) {
        $r = request(URL_DEBUG . $jalur, ["headers" => ["Accept: application/json"]]);

        assertSame(404, $r["status"], "status kanggo {$jalur}");
        assertNotContains("DATABASE", $r["body"], "isi config ora bocor lumantar {$jalur}");
    }
});


// ============================================================================
// Error handler — mode production
// ============================================================================

subject("core/errors.php [mode production]");

it("exception mung nuduhake pesen umum", function () {
    $r = request(URL_PROD . "/contoh/error/exception", ["headers" => ["Accept: application/json"]]);

    assertSame(500, $r["status"], "status");

    $data = json($r);

    assertSame("Internal Server Error", $data["message"], "pesen umum");
    assertFalse(isset($data["debug"]), "ora ono blok debug");

    assertOraBocor($r, "response exception");
});

it("gagal query ora mbocorake SQL utawa jeneng tabel", function () {
    $r = request(URL_PROD . "/contoh/error/database", ["headers" => ["Accept: application/json"]]);

    assertSame(500, $r["status"], "status");

    assertOraBocor($r, "response query gagal");
});

it("fatal error ora mbocorake path berkas", function () {
    $r = request(URL_PROD . "/contoh/error/fatal", ["headers" => ["Accept: application/json"]]);

    assertSame(500, $r["status"], "status");

    assertOraBocor($r, "response fatal");
});

it("halaman error HTML uga ora mbocorake apa-apa", function () {
    $r = request(URL_PROD . "/contoh/error/database", ["headers" => ["Accept: text/html"]]);

    assertSame(500, $r["status"], "status");
    assertContains("text/html", $r["type"], "Content-Type");

    assertOraBocor($r, "halaman HTML");
});

it("pesen abort() tetep katon merga pancen ditulis kanggo klien", function () {
    $r = request(URL_PROD . "/contoh/error/abort", ["headers" => ["Accept: application/json"]]);

    assertSame(404, $r["status"], "status");

    $data = json($r);

    assertContains("katalog", $data["message"], "pesen abort tetep ono");
    assertFalse(isset($data["debug"]), "nanging tanpa blok debug");
});

it("id error tetep diwenehake supaya bisa dilacak ing log", function () {
    $r = request(URL_PROD . "/contoh/error/exception", ["headers" => ["Accept: application/json"]]);

    $data = json($r);

    assertTrue(isset($data["id"]) and strlen($data["id"]) > 0, "id ono ing body");
    assertTrue(isset($r["headers"]["x-error-id"]), "id ono ing header X-Error-Id");
});

it("log tetep ditulis lengkap senajan mode production", function () {
    $berkas = dirname(__DIR__) . "/storage/logs/error-" . date("Y-m-d") . ".log";

    $r = request(URL_PROD . "/contoh/error/database", ["headers" => ["Accept: application/json"]]);

    $data = json($r);

    $id = isset($data["id"]) ? $data["id"] : "-";

    clearstatcache();

    if (!is_file($berkas)) {
        fail("berkas log {$berkas} ora ono");

        return;
    }

    $isi = file_get_contents($berkas);

    assertContains($id, $isi, "id error kacathet");

    // sing ora katon ing response kudu tetep katon ing log
    $potongan = substr($isi, strpos($isi, $id));

    assertContains("tabel_rahasia", $potongan, "SQL kacathet lengkap");
    assertContains("DatabaseException", $potongan, "jinis exception kacathet");
    assertContains("/var/www", $potongan, "path berkas kacathet");
});


// ============================================================================
// Negosiasi isi
// ============================================================================

subject("core/errors.php [negosiasi Accept]");

it("Accept: application/json ngasilake JSON", function () {
    $r = request(URL_DEBUG . "/contoh/error/exception", ["headers" => ["Accept: application/json"]]);

    assertContains("application/json", $r["type"], "Content-Type");
    assertNotContains("<!doctype html>", $r["body"], "dudu HTML");
});

it("Accept: text/html ngasilake HTML", function () {
    $r = request(URL_DEBUG . "/contoh/error/exception", ["headers" => ["Accept: text/html"]]);

    assertContains("text/html", $r["type"], "Content-Type");
    assertContains("<!doctype html>", $r["body"], "halaman HTML");
    assertContains("Stack trace", $r["body"], "stack trace katon ing mode debug");
});

it("Accept gaya browser ngasilake HTML", function () {
    $r = request(URL_DEBUG . "/contoh/error/exception", [
        "headers" => ["Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8"],
    ]);

    assertContains("text/html", $r["type"], "Content-Type");
});

it("Accept: */* ngasilake HTML (bawaan)", function () {
    $r = request(URL_DEBUG . "/contoh/error/exception", ["headers" => ["Accept: */*"]]);

    assertContains("text/html", $r["type"], "Content-Type");
});

it("tanpa header Accept ngasilake HTML", function () {
    $r = request(URL_DEBUG . "/contoh/error/exception");

    assertContains("text/html", $r["type"], "Content-Type");
});

it("q-value nemtokake sing menang", function () {
    $r = request(URL_DEBUG . "/contoh/error/exception", [
        "headers" => ["Accept: text/html;q=0.3, application/json;q=0.9"],
    ]);

    assertContains("application/json", $r["type"], "json menang merga q luwih dhuwur");

    $r = request(URL_DEBUG . "/contoh/error/exception", [
        "headers" => ["Accept: text/html;q=0.9, application/json;q=0.3"],
    ]);

    assertContains("text/html", $r["type"], "html menang merga q luwih dhuwur");
});

it("tipe kaya application/vnd.api+json diitung dadi JSON", function () {
    $r = request(URL_DEBUG . "/contoh/error/exception", [
        "headers" => ["Accept: application/vnd.api+json"],
    ]);

    assertContains("application/json", $r["type"], "Content-Type");
});


// ============================================================================
// Kelemahan sing tau ketemu — dijaga supaya ora bali maneh
// ============================================================================

subject("keamanan berkas [.htaccess]");

// Test iki mung ono gunane liwat Apache. Server bawaan PHP nglayani kabeh
// request liwat index.php, dadi ora tau nyuguhake berkas nyata.
$apache = getenv("TEST_APACHE_URL");

if (false === $apache or "" === trim($apache)) {

    it("dilewati — TEST_APACHE_URL ora disetel", function () {
        // Server bawaan PHP ora maca .htaccess, dadi test iki ora ono tegese
        // ing kono. Setel TEST_APACHE_URL kanggo nyoba liwat Apache tenanan.
    });

} else {

    define("URL_APACHE", rtrim($apache, "/"));

    it("berkas log ora bisa diunduh liwat web", function () {
        // 208 KB stack trace, path berkas, lan SQL — kabeh sing didhelikake
        // mode production bakal muspra nek berkas log-e dhewe bisa diundhuh
        $folder = dirname(__DIR__) . "/storage/logs";

        $daftar = is_dir($folder) ? array_diff(scandir($folder), [".", ".."]) : [];

        if (empty($daftar)) {
            fail("ora ono berkas log kanggo dijajal — jalanke test error dhisik");

            return;
        }

        foreach ($daftar as $berkas) {
            $r = request(URL_APACHE . "/storage/logs/" . rawurlencode($berkas));

            assertSame(403, $r["status"], "storage/logs/{$berkas} ditolak");
            assertNotContains("Stack trace", $r["body"], "isi log ora bocor");
            assertNotContains("/var/www", $r["body"], "path berkas ora bocor");
        }
    });

    it("berkas database sqlite ora bisa diunduh liwat web", function () {
        $r = request(URL_APACHE . "/storage/tukang.sqlite");

        assertSame(403, $r["status"], "status");
        assertNotContains("SQLite format", $r["body"], "isi database ora bocor");
    });

    it("folder kode ora bisa diwaca liwat web", function () {
        foreach (["/core/classes/DB.php", "/routes/contoh/teks.php", "/container/setup.sh", "/tests/lib.php"] as $jalur) {
            $r = request(URL_APACHE . $jalur);

            assertSame(403, $r["status"], "{$jalur} ditolak");
        }
    });

    it("berkas unggahan ing storage/ tetep bisa diakses", function () {
        // storage/ pancen kanggo nyuguhake unggahan — sing ditutup mung isine
        // sing sensitif, dudu kabeh folder
        $berkas = dirname(__DIR__) . "/storage/uji-publik.txt";

        file_put_contents($berkas, "iki berkas unggahan");

        $r = request(URL_APACHE . "/storage/uji-publik.txt");

        @unlink($berkas);

        assertSame(200, $r["status"], "status");
        assertContains("iki berkas unggahan", $r["body"], "isine kebaca");
    });
}


subject("routes/contoh/manual.php");

it("route bisa ngatur response-e dhewe", function () {
    $r = request(URL_DEBUG . "/contoh/manual");

    assertSame(201, $r["status"], "status khusus kejaga");
    assertSame("application/json; charset=UTF-8", $r["type"], "Content-Type ora ditimpa text/plain");

    $data = json($r);

    assertSame(201, $data["status_khusus"], "isi response");
});


subject("core/classes/Router.php [HEAD]");

it("HEAD menyang route GET ora ditolak 405", function () {
    $r = request(URL_DEBUG . "/contoh/teks", ["method" => "HEAD"]);

    assertSame(200, $r["status"], "status");
    assertContains("text/plain", $r["type"], "Content-Type tetep bener");
});

it("HEAD menyang route POST tetep 405", function () {
    $r = request(URL_DEBUG . "/contoh/kirim", ["method" => "HEAD"]);

    assertSame(405, $r["status"], "status");
});


subject("core/classes/Request.php [body JSON]");

it("body JSON sing rusak balik 400, ora meneng-meneng dadi array kosong", function () {
    $r = request(URL_DEBUG . "/contoh/kirim", [
        "method" => "POST",
        "headers" => ["Content-Type: application/json", "Accept: application/json"],
        "body" => "{rusak",
    ]);

    assertSame(400, $r["status"], "status");

    $data = json($r);

    assertContains("JSON", $data["message"], "pesen nyebut sebabe");
});

it("body JSON sing bener tetep ditampa", function () {
    $r = request(URL_DEBUG . "/contoh/kirim", [
        "method" => "POST",
        "headers" => ["Content-Type: application/json"],
        "body" => '{"nama":"Aan"}',
    ]);

    assertSame(200, $r["status"], "status");
    assertSame("Aan", json($r)["data"]["nama"], "isi kebaca");
});


subject("core/classes/Cors.php [liwat HTTP]");

it("request kanthi Origin oleh header Allow-Origin", function () {
    $r = request(URL_DEBUG . "/contoh", ["headers" => ["Origin: https://apa.wae"]]);

    assertSame(200, $r["status"], "status");
    assertSame("*", isset($r["headers"]["access-control-allow-origin"]) ? $r["headers"]["access-control-allow-origin"] : null, "Allow-Origin");
});

it("Allow-Credentials ora dikirim bareng origin '*'", function () {
    // kombinasi kuwi ditolak browser — luwih becik ora dikirim babar pisan
    // tinimbang katon kepasang nanging ora tau mlaku
    $r = request(URL_DEBUG . "/contoh", ["headers" => ["Origin: https://apa.wae"]]);

    assertFalse(isset($r["headers"]["access-control-allow-credentials"]), "ora ono Allow-Credentials");
});

it("request tanpa Origin ora oleh header CORS", function () {
    $r = request(URL_DEBUG . "/contoh");

    assertFalse(isset($r["headers"]["access-control-allow-origin"]), "ora ono Allow-Origin");
});

it("preflight OPTIONS balik 204 kanthi header sing lengkap", function () {
    $r = request(URL_DEBUG . "/contoh", [
        "method" => "OPTIONS",
        "headers" => [
            "Origin: https://apa.wae",
            "Access-Control-Request-Method: POST",
            "Access-Control-Request-Headers: Authorization",
        ],
    ]);

    assertSame(204, $r["status"], "status");
    assertTrue(isset($r["headers"]["access-control-allow-methods"]), "Allow-Methods");
    assertTrue(isset($r["headers"]["access-control-allow-headers"]), "Allow-Headers");
    assertTrue(isset($r["headers"]["access-control-max-age"]), "Max-Age");
    assertContains("Authorization", $r["headers"]["access-control-allow-headers"], "Authorization diijini");
});

it("Max-Age mung ing preflight, ora ing request biasa", function () {
    $r = request(URL_DEBUG . "/contoh", ["headers" => ["Origin: https://apa.wae"]]);

    assertFalse(isset($r["headers"]["access-control-max-age"]), "ora ono Max-Age");
});


subject("routes/contoh/unggah.php");

function berkasUji($nama, $isi)
{
    $path = sys_get_temp_dir() . "/" . $nama;

    file_put_contents($path, $isi);

    return $path;
}

it("berkas sah ditampa lan disimpen kanthi jeneng acak", function () {
    $path = berkasUji("uji-unggah.txt", "isi berkas contoh");

    $r = request(URL_DEBUG . "/contoh/unggah", [
        "method" => "POST",
        "body" => ["berkas" => new CURLFile($path, "text/plain", "uji-unggah.txt")],
    ]);

    @unlink($path);

    assertSame(200, $r["status"], "status");

    $data = json($r);

    if (empty($data)) return;

    assertSame("uji-unggah.txt", $data["berkas"]["nama_asli"], "jeneng asli dicathet");
    assertNotContains("uji-unggah", $data["berkas"]["nama"], "jeneng ing disk ora njukuk seko klien");
    assertSame("txt", $data["berkas"]["ekstensi"], "ekstensi");

    // suite iki klien murni — ora ngemot framework, dadi resik-resike manual
    @unlink(dirname(__DIR__) . "/storage/" . $data["berkas"]["path"]);
});

it("berkas .php ditolak", function () {
    $path = berkasUji("jahat.php", '<?php echo "rce"; ?>');

    $r = request(URL_DEBUG . "/contoh/unggah", [
        "method" => "POST",
        "headers" => ["Accept: application/json"],
        "body" => ["berkas" => new CURLFile($path, "text/plain", "jahat.php")],
    ]);

    @unlink($path);

    assertSame(422, $r["status"], "status");
    assertContains("Ekstensi", json($r)["message"], "pesen nyebut ekstensi");
});

it("berkas .php sing disamar dadi .txt ketahuan seko isine", function () {
    // $_FILES['type'] dikirim klien lan gampang diapusi — sing dipercoyo finfo
    $path = berkasUji("samaran.txt", '<?php echo "rce"; ?>');

    $r = request(URL_DEBUG . "/contoh/unggah", [
        "method" => "POST",
        "headers" => ["Accept: application/json"],
        "body" => ["berkas" => new CURLFile($path, "text/plain", "samaran.txt")],
    ]);

    @unlink($path);

    assertSame(422, $r["status"], "status");
    assertContains("tidak cocok", json($r)["message"], "pesen nyebut isi ora cocog");
});

it("berkas kegedhen ditolak", function () {
    $path = berkasUji("gedhe.txt", str_repeat("a", 1024 * 1024 + 10));

    $r = request(URL_DEBUG . "/contoh/unggah", [
        "method" => "POST",
        "headers" => ["Accept: application/json"],
        "body" => ["berkas" => new CURLFile($path, "text/plain", "gedhe.txt")],
    ]);

    @unlink($path);

    assertSame(422, $r["status"], "status");
    assertContains("melebihi batas", json($r)["message"], "pesen nyebut ukuran");
});

it("tanpa berkas balik 422", function () {
    $r = request(URL_DEBUG . "/contoh/unggah", [
        "method" => "POST",
        "headers" => ["Accept: application/json"],
    ]);

    assertSame(422, $r["status"], "status");
});


subject("routes/contoh/produk/halaman.php");

it("paginate mbalekake data lan metadata", function () {
    $data = json(request(URL_DEBUG . "/contoh/produk/halaman?per_page=2&page=1"));

    if (empty($data)) return;

    assertCount(2, $data["data"], "rong baris");
    assertSame(4, $data["total"], "total produk aktif");
    assertSame(2, $data["last_page"], "cacah kaca");
    assertSame(1, $data["from"], "seko");
});

it("kaca kapindho nerusake seko ngendi kaca kapisan mandheg", function () {
    $siji = json(request(URL_DEBUG . "/contoh/produk/halaman?per_page=2&page=1"));
    $loro = json(request(URL_DEBUG . "/contoh/produk/halaman?per_page=2&page=2"));

    if (empty($siji) or empty($loro)) return;

    assertSame(3, $loro["from"], "seko");
    assertTrue($siji["data"][0]["id"] !== $loro["data"][0]["id"], "isine beda");
});

it("ruas harfiah 'halaman' menang tinimbang [id].php", function () {
    $data = json(request(URL_DEBUG . "/contoh/produk/halaman"));

    assertTrue(isset($data["last_page"]), "tekan halaman.php, dudu [id].php");
});

it("agregat melu ing ringkesan", function () {
    $data = json(request(URL_DEBUG . "/contoh/produk/halaman"));

    if (empty($data)) return;

    assertSame(53, (int) $data["ringkesan"]["total_stok"], "12 + 0 + 4 + 30 + 7");
    assertSame(4, $data["ringkesan"]["cacah_aktif"], "produk aktif");
});

exit(testSummary());
