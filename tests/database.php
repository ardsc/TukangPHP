<?php

// ============================================================================
// TASK 1 — layer database multi-driver.
//
// Skenario sing padha dijalanke ing sqlite, mysql, pgsql, lan firebird
// (2.5 + 3.0). Sing dites dudu "bisa konek", nanging apa kelakuane pancen
// padha ing kabeh driver.
//
// Jeneng koneksi lan jeneng driver ora mesthi padha — firebird25 lan
// firebird30 loro-lorone driver-e 'firebird', mula dipisah dadi peta,
// dudu dhaptar prasaja kaya sadurunge.
// ============================================================================

require __DIR__ . "/../config.php";
require __DIR__ . "/../core/bootstrap.php";
require __DIR__ . "/lib.php";

$koneksi = [
    "sqlite" => "sqlite",
    "mysql" => "mysql",
    "pgsql" => "pgsql",
    "firebird25" => "firebird",
    "firebird30" => "firebird",
];

// Kanggo SQL mentah ing ngisor iki sing nyebut jeneng tabel/kolom langsung
// (dudu liwat DB::quote()/QueryBuilder, sing mesthi ngutip dhewe) — tabel
// asil Schema::create() kekutip huruf cilik, mangka nek disebut tanpa kutip
// ing firebird bakal dilipet dadi UPPERCASE lan ora ketemu. Driver liyane
// ora butuh iki merga wis konsisten karo apa sing ditulis.
function rawId($nama, $driver)
{
    return "firebird" === $driver ? '"' . $nama . '"' : $nama;
}

foreach ($koneksi as $con => $driver) {

    subject("core/database.php [{$con}]");

    // ---- konek --------------------------------------------------------------

    $connected = true;

    it("bisa konek lan driver-e bener", function () use ($con, $driver, &$connected) {
        try {
            $pdo = DB::connection($con);

            assertSame($driver, DB::driver($con), "jeneng driver");
            assertTrue($pdo instanceof PDO, "asile PDO");
        } catch (DatabaseException $e) {
            $connected = false;

            fail($e->getMessage());
        }
    });

    if (!$connected) {
        echo "       (test liyane kanggo '{$con}' dilewati merga koneksi gagal)\n";

        continue;
    }

    // ---- skema --------------------------------------------------------------

    Schema::drop("produk", $con);

    Schema::create("produk", [
        "id" => "id",
        "nama" => "string:100",
        "kategori" => "string:50",
        "harga" => "decimal:12,2",
        "stok" => "int",
        "aktif" => "bool",
        "catatan" => "text",
    ], $con);

    it("schemaCreate nggawe tabel ing kabeh driver", function () use ($con) {
        assertTrue(Schema::hasTable("produk", $con), "tabel produk ono");
    });

    // ---- auto increment -----------------------------------------------------

    $ids = [];

    it("insertGetId mbalekake id auto increment", function () use ($con, &$ids) {
        $rows = [
            ["nama" => "Keyboard", "kategori" => "aksesoris", "harga" => "150000.00", "stok" => 10, "aktif" => true, "catatan" => null],
            ["nama" => "Mouse", "kategori" => "aksesoris", "harga" => "75000.00", "stok" => 0, "aktif" => false, "catatan" => "stok kosong"],
            ["nama" => "Monitor", "kategori" => "display", "harga" => "1250000.00", "stok" => 3, "aktif" => true, "catatan" => null],
            ["nama" => "Kabel HDMI", "kategori" => "aksesoris", "harga" => "45000.00", "stok" => 25, "aktif" => true, "catatan" => null],
        ];

        foreach ($rows as $row) {
            $id = DB::table("produk", $con)->insertGetId($row);

            assertTrue(is_int($id), "insertGetId mbalekake int kanggo {$row["nama"]}");

            $ids[] = $id;
        }

        assertSame([1, 2, 3, 4], $ids, "id urut seko 1");
    });

    it("DB::lastInsertId() sinkron karo insertGetId", function () use ($con, $driver) {
        $id = DB::table("produk", $con)->insertGetId([
            "nama" => "Webcam", "kategori" => "display", "harga" => "320000.00",
            "stok" => 5, "aktif" => true, "catatan" => null,
        ]);

        if ("firebird" === $driver) {
            // firebird ora nduwe global 'id pungkasan ing sesi iki' kaya
            // lastval() postgres — jeneng generator-e kudu disebutake cetha
            $urutan = DB::sequenceName("produk", "id", $con);

            assertSame((string) $id, DB::lastInsertId($con, $urutan), "lastInsertId cocog (jeneng generator dicebut)");
        } else {
            assertSame((string) $id, DB::lastInsertId($con), "lastInsertId cocog");
        }

        DB::table("produk", $con)->where("id", $id)->delete();
    });

    // ---- normalisasi hasil --------------------------------------------------

    it("nilai skalar dibalekake dadi string ing kabeh driver", function () use ($con) {
        $row = DB::table("produk", $con)->where("nama", "Keyboard")->first();

        assertNotNull($row, "baris Keyboard ketemu");

        if (null === $row) return;

        assertSame("string", gettype($row["id"]), "tipe id");
        assertSame("string", gettype($row["stok"]), "tipe stok");
        assertSame("1", $row["id"], "nilai id");
        assertSame("10", $row["stok"], "nilai stok");
    });

    it("boolean diwaca padha ing kabeh driver (1/0, dudu t/f)", function () use ($con) {
        $aktif = DB::table("produk", $con)->where("nama", "Keyboard")->first();
        $mati = DB::table("produk", $con)->where("nama", "Mouse")->first();

        assertSame("1", $aktif["aktif"], "aktif=true dadi '1'");
        assertSame("0", $mati["aktif"], "aktif=false dadi '0'");
    });

    it("casts() ngasilake tipe PHP asli", function () use ($con) {
        $row = DB::table("produk", $con)
            ->casts(["id" => "int", "stok" => "int", "harga" => "float", "aktif" => "bool"])
            ->where("nama", "Mouse")
            ->first();

        assertSame(2, $row["id"], "id dadi int");
        assertSame(0, $row["stok"], "stok dadi int");
        assertSame(75000.0, $row["harga"], "harga dadi float");
        assertSame(false, $row["aktif"], "aktif dadi bool false");
    });

    it("NULL tetep NULL, ora dadi string kosong", function () use ($con) {
        $row = DB::table("produk", $con)->where("nama", "Keyboard")->first();

        assertNull($row["catatan"], "catatan null");
    });

    // ---- where --------------------------------------------------------------

    it("where boolean nyaring kanthi bener", function () use ($con) {
        $aktif = DB::table("produk", $con)->where("aktif", true)->get();
        $mati = DB::table("produk", $con)->where("aktif", false)->get();

        assertCount(3, $aktif, "produk aktif");
        assertCount(1, $mati, "produk ora aktif");
    });

    it("whereIn lan whereNull mlaku", function () use ($con) {
        $rows = DB::table("produk", $con)->whereIn("kategori", ["display", "aksesoris"])->get();

        assertCount(4, $rows, "whereIn kabeh kategori");

        $kosong = DB::table("produk", $con)->whereIn("kategori", [])->get();

        assertCount(0, $kosong, "whereIn dhaptar kosong ora cocog apa-apa");

        $null = DB::table("produk", $con)->whereNull("catatan")->get();

        assertCount(3, $null, "whereNull catatan");
    });

    // ---- LIMIT / OFFSET -----------------------------------------------------

    it("LIMIT mbatesi jumlah baris", function () use ($con) {
        $rows = DB::table("produk", $con)->orderBy("id")->limit(2)->get();

        assertCount(2, $rows, "limit 2");
        assertSame("1", $rows[0]["id"], "baris kapisan");
    });

    it("LIMIT + OFFSET nggeser posisi", function () use ($con) {
        $rows = DB::table("produk", $con)->orderBy("id")->limit(2)->offset(2)->get();

        assertCount(2, $rows, "limit 2 offset 2");
        assertSame("3", $rows[0]["id"], "baris kapisan sawise offset");
    });

    it("OFFSET tanpa LIMIT mlaku ing kabeh driver", function () use ($con) {
        // iki sing biasane pecah: mysql lan sqlite ora nampa OFFSET dhewekan
        $rows = DB::table("produk", $con)->orderBy("id")->offset(3)->get();

        assertCount(1, $rows, "offset 3 tanpa limit");
        assertSame("4", $rows[0]["id"], "baris pungkasan");
    });

    // ---- quoting identifier -------------------------------------------------

    it("identifier dikutip manut driver", function () use ($con, $driver) {
        $sql = DB::table("produk", $con)->select("id", "nama")->where("kategori", "display")->toSql();

        if ("mysql" === $driver) {
            assertContains("`produk`", $sql, "mysql nganggo backtick");
            assertNotContains('"produk"', $sql, "mysql ora nganggo kutip ganda");
        } else {
            assertContains('"produk"', $sql, "{$con} nganggo kutip ganda");
            assertNotContains("`produk`", $sql, "{$con} ora nganggo backtick");
        }
    });

    it("kolom nganggo tembung cadangan tetep bisa dikuery", function () use ($con) {
        Schema::drop("cadangan", $con);

        Schema::create("cadangan", ["id" => "id", "order" => "int", "select" => "string:20"], $con);

        DB::table("cadangan", $con)->insert(["order" => 1, "select" => "siji"]);

        $row = DB::table("cadangan", $con)->where("order", 1)->first();

        assertSame("siji", $row["select"], "kolom 'select' kebaca");

        Schema::drop("cadangan", $con);
    });

    // ---- update / delete / count -------------------------------------------

    it("update mbalekake cacah baris sing owah", function () use ($con) {
        $jumlah = DB::table("produk", $con)->where("nama", "Mouse")->update(["stok" => 12, "aktif" => true]);

        assertSame(1, $jumlah, "siji baris diowahi");

        $row = DB::table("produk", $con)->casts(["stok" => "int", "aktif" => "bool"])->where("nama", "Mouse")->first();

        assertSame(12, $row["stok"], "stok anyar");
        assertSame(true, $row["aktif"], "aktif dadi true");
    });

    it("count() lan exists() mlaku", function () use ($con) {
        assertSame(4, DB::table("produk", $con)->count(), "cacah kabeh");
        assertSame(3, DB::table("produk", $con)->where("kategori", "aksesoris")->count(), "cacah aksesoris");
        assertTrue(DB::table("produk", $con)->where("nama", "Monitor")->exists(), "Monitor ono");
        assertFalse(DB::table("produk", $con)->where("nama", "Gundam")->exists(), "Gundam ora ono");
    });

    it("delete mbalekake cacah baris sing dibuwang", function () use ($con) {
        $id = DB::table("produk", $con)->insertGetId([
            "nama" => "Sementara", "kategori" => "lain", "harga" => "1.00",
            "stok" => 1, "aktif" => false, "catatan" => null,
        ]);

        assertSame(1, DB::table("produk", $con)->where("id", $id)->delete(), "siji baris dibuwang");
        assertSame(0, DB::table("produk", $con)->where("id", $id)->delete(), "mbaleni delete ora ngenani apa-apa");
    });

    // ---- orWhere / whereBetween ---------------------------------------------

    it("orWhere ora ngasilake 'WHERE OR'", function () use ($con) {
        $sql = DB::table("produk", $con)->orWhere("stok", 1)->toSql();

        assertNotContains("WHERE OR", $sql, "syarat kapisan tanpa konektor");
    });

    it("orWhere nggabung syarat kanthi OR", function () use ($con) {
        $rows = DB::table("produk", $con)
            ->where("nama", "Keyboard")
            ->orWhere("nama", "Monitor")
            ->orderBy("id")
            ->get();

        assertCount(2, $rows, "loro baris");
        assertSame("Keyboard", $rows[0]["nama"], "baris kapisan");
        assertSame("Monitor", $rows[1]["nama"], "baris kapindho");
    });

    it("whereBetween nyaring rentang, kalebu watesane", function () use ($con) {
        // stok saiki: Keyboard 10, Mouse 12, Monitor 3, Kabel HDMI 25
        $rows = DB::table("produk", $con)->whereBetween("stok", 10, 12)->orderBy("id")->get();

        assertCount(2, $rows, "loro baris ing rentang 10..12");
        assertSame("Keyboard", $rows[0]["nama"], "watesan ngisor melu");
    });

    it("whereNotIn nyingkirake nilai sing kasebut", function () use ($con) {
        $rows = DB::table("produk", $con)->whereNotIn("kategori", ["aksesoris"])->get();

        assertCount(1, $rows, "sing dudu aksesoris");
    });

    it("where('kolom', '=', null) ngebind null, dudu operator-e", function () use ($con) {
        // Nek argumen katelu sing pancen null keliru dianggep "ora diisi",
        // '=' bakal mlorot dadi NILAI — dadi baris sing catatane pancen "="
        // bakal kecekel, mangka mesthine ora. Sing dijajal kelakuane, dudu
        // wujud SQL-e: rong versi kuwi ngasilake SQL sing PADHA PERSIS, mung
        // nilai sing dibind sing beda.
        $id = DB::table("produk", $con)->insertGetId([
            "nama" => "Tandha", "kategori" => "lain", "harga" => "1.00",
            "stok" => 1, "aktif" => true, "catatan" => "=",
        ]);

        $rows = DB::table("produk", $con)->where("catatan", "=", null)->get();

        assertCount(0, $rows, "NULL ora tau padha karo apa wae, kalebu '='");

        DB::table("produk", $con)->where("id", $id)->delete();
    });

    // ---- agregat -------------------------------------------------------------

    it("sum, avg, min, max mlaku", function () use ($con) {
        $builder = DB::table("produk", $con);

        // stok: 10 + 12 + 3 + 25 = 50
        assertSame(50.0, DB::table("produk", $con)->sum("stok"), "sum stok");
        assertSame(12.5, DB::table("produk", $con)->avg("stok"), "avg stok");
        assertSame("3", (string) DB::table("produk", $con)->min("stok"), "min stok");
        assertSame("25", (string) DB::table("produk", $con)->max("stok"), "max stok");
    });

    it("sum ngetutake where", function () use ($con) {
        $hasil = DB::table("produk", $con)->where("kategori", "aksesoris")->sum("stok");

        assertSame(47.0, $hasil, "10 + 12 + 25");
    });

    it("sum ing asil kosong dadi 0, dudu null", function () use ($con) {
        assertSame(0.0, DB::table("produk", $con)->where("kategori", "ora-ono")->sum("stok"), "sum kosong");
        assertNull(DB::table("produk", $con)->where("kategori", "ora-ono")->avg("stok"), "avg kosong tetep null");
    });

    it("agregat ngabaikan limit lan offset", function () use ($con) {
        $hasil = DB::table("produk", $con)->limit(1)->offset(2)->sum("stok");

        assertSame(50.0, $hasil, "sing diitung kabeh baris sing cocog");
    });

    // ---- groupBy -------------------------------------------------------------

    it("groupBy nglumpukake baris", function () use ($con) {
        $rows = DB::table("produk", $con)
            ->select("kategori")
            ->groupBy("kategori")
            ->orderBy("kategori")
            ->get();

        assertCount(2, $rows, "loro kategori");
        assertSame("aksesoris", $rows[0]["kategori"], "kategori kapisan");
    });

    // ---- join ----------------------------------------------------------------

    it("join nggandheng tabel liya", function () use ($con) {
        Schema::drop("kategori_produk", $con);

        Schema::create("kategori_produk", [
            "id" => "id",
            "kode" => "string:50",
            "label" => "string:100",
        ], $con);

        DB::table("kategori_produk", $con)->insert(["kode" => "aksesoris", "label" => "Aksesoris"]);
        DB::table("kategori_produk", $con)->insert(["kode" => "display", "label" => "Layar"]);

        $rows = DB::table("produk", $con)
            ->select("produk.nama", "kategori_produk.label")
            ->join("kategori_produk", "kategori_produk.kode", "=", "produk.kategori")
            ->where("produk.nama", "Monitor")
            ->get();

        assertCount(1, $rows, "sak baris");
        assertSame("Layar", $rows[0]["label"], "kolom seko tabel gandhengan");

        Schema::drop("kategori_produk", $con);
    });

    it("count ngetutake join", function () use ($con) {
        Schema::drop("kategori_produk", $con);

        Schema::create("kategori_produk", ["id" => "id", "kode" => "string:50"], $con);

        DB::table("kategori_produk", $con)->insert(["kode" => "display"]);

        $jumlah = DB::table("produk", $con)
            ->join("kategori_produk", "kategori_produk.kode", "=", "produk.kategori")
            ->count();

        assertSame(1, $jumlah, "mung produk kategori display");

        Schema::drop("kategori_produk", $con);
    });

    // ---- paginate ------------------------------------------------------------

    it("paginate mbalekake data lan metadata", function () use ($con) {
        $hasil = DB::table("produk", $con)->orderBy("id")->paginate(3, 1);

        assertCount(3, $hasil["data"], "telu baris ing kaca 1");
        assertSame(4, $hasil["total"], "total kabeh baris");
        assertSame(2, $hasil["last_page"], "cacah kaca");
        assertSame(1, $hasil["from"], "seko");
        assertSame(3, $hasil["to"], "tekan");
    });

    it("paginate kaca pungkasan mung ngisi sisane", function () use ($con) {
        $hasil = DB::table("produk", $con)->orderBy("id")->paginate(3, 2);

        assertCount(1, $hasil["data"], "sak baris ing kaca 2");
        assertSame(4, $hasil["from"], "seko");
        assertSame(4, $hasil["to"], "tekan");
    });

    it("paginate ngetutake where nalika ngitung total", function () use ($con) {
        $hasil = DB::table("produk", $con)->where("kategori", "aksesoris")->paginate(2, 1);

        assertSame(3, $hasil["total"], "total sing kesaring wae");
        assertCount(2, $hasil["data"], "rong baris");
    });

    it("paginate kaca ing njaba jangkauan ngasilake data kosong, dudu error", function () use ($con) {
        $hasil = DB::table("produk", $con)->paginate(3, 99);

        assertCount(0, $hasil["data"], "kosong");
        assertNull($hasil["from"], "from null");
    });

    // ---- integer ing kolom desimal ------------------------------------------

    it("integer ing kolom desimal ora nggeser koma", function () use ($con) {
        Schema::drop("nominal", $con);

        Schema::create("nominal", ["kode" => "int", "harga" => "decimal:15,2"], $con);

        DB::table("nominal", $con)->insert(["kode" => 1, "harga" => 150]);
        DB::table("nominal", $con)->insert(["kode" => 2, "harga" => 1]);
        DB::table("nominal", $con)->where("kode", 2)->update(["harga" => 15000]);

        $harga = function ($kode) use ($con) {
            $row = DB::table("nominal", $con)->casts(["harga" => "float"])->where("kode", $kode)->first();

            return $row["harga"];
        };

        assertSame(150.0, $harga(1), "insert int");
        assertSame(15000.0, $harga(2), "update int");

        // where uga kudu bener — nek komane kegeser, sing kepilih baris liyo
        $kode = function ($query) {
            return array_column($query->orderBy("kode")->get(), "kode");
        };

        $tabel = function () use ($con) {
            return DB::table("nominal", $con);
        };

        assertSame(["2"], $kode($tabel()->where("harga", 15000)), "where = int");
        assertSame(["2"], $kode($tabel()->where("harga", ">", 1000)), "where > int");
        assertSame(["1", "2"], $kode($tabel()->whereIn("harga", [150, 15000])), "whereIn int");
        assertSame(["1"], $kode($tabel()->whereBetween("harga", 100, 200)), "whereBetween int");

        Schema::drop("nominal", $con);
    });

    // ---- primary key ---------------------------------------------------------

    it("insertGetId mbalekake primary key wujud teks apa anane", function () use ($con) {
        Schema::drop("berkode", $con);

        Schema::create("berkode", ["kode" => "string:20", "nama" => "string:50"], $con);

        $id = DB::table("berkode", $con)
            ->primaryKey("kode")
            ->insertGetId(["kode" => "a3f9-xyz", "nama" => "Uji"]);

        // Nilai primary key-e pancen dikirim, dadi kudu dibalekake apa anane
        // ing telu driver. Tanpa iki: sqlite mbalekake rowid (1) lan mysql
        // mbalekake 0 — loro-lorone angka sing katon sah nanging salah.
        assertSame("a3f9-xyz", $id, "kode teks dibalekake apa anane");

        Schema::drop("berkode", $con);
    });

    // ---- raw sql ------------------------------------------------------------

    it("fetchAll nganggo binding {nama} — kutip dibuwang otomatis", function () use ($con, $driver) {
        // firebird ora ngerti LIMIT — ROWS kuwi padanane (delengen
        // compileLimit() ing QueryBuilder). Iki mung soal SQL mentah sing
        // pancen kudu ditulis khusus driver, dudu soal binding-e.
        $potongan = "firebird" === $driver ? "ROWS {limit}" : "LIMIT {limit}";

        $rows = DB::fetchAll(
            "SELECT " . rawId("nama", $driver) . " FROM " . rawId("produk", $driver)
                . " WHERE " . rawId("kategori", $driver) . " = '{kategori}' ORDER BY " . rawId("id", $driver) . " {$potongan}",
            ["kategori" => "aksesoris", "limit" => 2],
            $con
        );

        assertCount(2, $rows, "rong baris");
        assertSame("Keyboard", $rows[0]["nama"], "baris kapisan");
    });

    it("binding nutup celah injeksi SQL", function () use ($con, $driver) {
        $jahat = "aksesoris' OR '1'='1";

        $rows = DB::fetchAll(
            "SELECT " . rawId("nama", $driver) . " FROM " . rawId("produk", $driver)
                . " WHERE " . rawId("kategori", $driver) . " = '{kategori}'",
            ["kategori" => $jahat],
            $con
        );

        assertCount(0, $rows, "input jahat ora mbukak kabeh baris");
    });

    it("whereRaw kaping pindho ora rebutan jeneng binding", function () use ($con, $driver) {
        $rows = DB::table("produk", $con)
            ->whereRaw(rawId("stok", $driver) . " >= {nilai}", ["nilai" => 4])
            ->whereRaw(rawId("stok", $driver) . " <= {nilai}", ["nilai" => 20])
            ->orderBy("id")
            ->get();

        // Stok saiki: Keyboard 10, Mouse 12 (wis diowahi test update ing
        // ndhuwur), Monitor 3, Kabel HDMI 25 — dadi mung loro sing kena.
        // Nek binding tabrakan, rong syarat nganggo nilai sing padha lan
        // asile dadi kosong.
        assertCount(2, $rows, "rong baris ing rentang 4..20");
        assertSame("Keyboard", $rows[0]["nama"], "baris kapisan");
    });

    it("fetchOne mbalekake null nalika ora ono asile", function () use ($con, $driver) {
        assertNull(
            DB::fetchOne(
                "SELECT " . rawId("nama", $driver) . " FROM " . rawId("produk", $driver) . " WHERE " . rawId("nama", $driver) . " = '{nama}'",
                ["nama" => "Gundam"],
                $con
            ),
            "asile null"
        );
    });

    it("query salah nyebabake DatabaseException, dudu response 500 langsung", function () use ($con) {
        $kena = false;

        try {
            DB::fetchAll("SELECT * FROM tabel_sing_ora_ono", [], $con);
        } catch (DatabaseException $e) {
            $kena = true;

            assertNotNull($e->sql, "SQL kesimpen ing exception kanggo log");
        }

        assertTrue($kena, "DatabaseException kacekel");
    });

    // ---- transaksi ----------------------------------------------------------

    if ("firebird" === $driver) {
        // pdo_firebird nduwe bug rollBack() sing ora tenanan mbatalake
        // owahan (dikonfirmasi tenanan ing Firebird 2.5.9 lan 3.0.10, klien
        // padha — dadi dudu soal mismatch versi). DB::transaction() mula
        // dilarang babar pisan kanggo firebird, dudu dites kelakuan
        // rollback-e kaya driver liyane.
        it("DB::transaction() nolak firebird kanthi cetha", function () use ($con) {
            $kena = false;

            try {
                DB::transaction(function () {
                }, $con);
            } catch (DatabaseException $e) {
                $kena = true;

                assertContains("durung didhukung", $e->getMessage(), "pesen nyebut alesane");
            }

            assertTrue($kena, "DB::transaction() nolak koneksi firebird");
        });
    } else {
        it("DB::transaction() rollback nalika ono exception", function () use ($con) {
            $sadurunge = DB::table("produk", $con)->count();

            try {
                DB::transaction(function () use ($con) {
                    DB::table("produk", $con)->insert([
                        "nama" => "Rollback", "kategori" => "lain", "harga" => "1.00",
                        "stok" => 1, "aktif" => true, "catatan" => null,
                    ]);

                    throw new RuntimeException("sengaja gagal");
                }, $con);
            } catch (RuntimeException $e) {
                // pancen dikarepke
            }

            assertSame($sadurunge, DB::table("produk", $con)->count(), "cacah baris ora owah");
        });
    }

    Schema::drop("produk", $con);
}

// ---- konfigurasi salah ------------------------------------------------------

subject("core/database.php [konfigurasi]");

it("koneksi sing ora ono ing config nyebabake DatabaseException", function () {
    $kena = false;

    try {
        DB::connection("ora_ono");
    } catch (DatabaseException $e) {
        $kena = true;

        assertContains("ora_ono", $e->getMessage(), "pesen nyebut jeneng koneksi");
    }

    assertTrue($kena, "exception kacekel");
});

exit(testSummary());
