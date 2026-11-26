<?php

// ============================================================================
// DB — layer database multi-driver (SQLite / MySQL / PostgreSQL / Firebird)
//
// Kabeh koneksi liwat PDO. Driver dipilih seko config.php (`DATABASE`), dadi
// ganti driver ora perlu ngutak-atik kode route.
//
//   $baris = DB::fetchAll("SELECT * FROM produk WHERE id = {id}", ["id" => 7]);
//   $produk = DB::table("produk")->where("aktif", true)->get();
//
// Parameter $con pungkasan nemtokake koneksi ngendi sing dienggo; bawaane
// 'default'.
// ============================================================================

class DB
{
    // sambungan disimpen, dadi sepisan nyambung wae saben request
    private static $connections = [];

    // -- koneksi -------------------------------------------------------------

    public static function config($con = "default")
    {
        return Config::database($con);
    }

    public static function driver($con = "default")
    {
        $config = Config::database($con);

        return $config["driver"];
    }

    public static function dsn($config)
    {
        $driver = $config["driver"];

        if ("sqlite" == $driver) {
            $path = isset($config["database"]) ? $config["database"] : ":memory:";

            // path relatif diitung seko folder project, ora seko cwd Apache
            if (":memory:" != $path and 0 !== strpos($path, "/")) {
                $path = Config::basePath() . "/" . $path;
            }

            return "sqlite:{$path}";
        }

        $host = isset($config["host"]) ? $config["host"] : "127.0.0.1";
        $database = isset($config["database"]) ? $config["database"] : "";

        if ("pgsql" == $driver) {
            $port = isset($config["port"]) ? $config["port"] : 5432;

            return "pgsql:host={$host};port={$port};dbname={$database}";
        }

        if ("firebird" == $driver) {
            $port = isset($config["port"]) ? $config["port"] : 3050;
            $charset = isset($config["charset"]) ? $config["charset"] : "UTF8";

            // "database" kene path .fdb ing server, DUDU jeneng database kaya
            // driver liyane — Firebird nganggo path file langsung
            return "firebird:dbname={$host}/{$port}:{$database};charset={$charset}";
        }

        $port = isset($config["port"]) ? $config["port"] : 3306;
        $charset = isset($config["charset"]) ? $config["charset"] : "utf8mb4";

        return "mysql:host={$host};port={$port};dbname={$database};charset={$charset}";
    }

    public static function connection($con = "default")
    {
        if (isset(self::$connections[$con])) return self::$connections[$con];

        $config = Config::database($con);

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // prepare asli, dudu emulasi — ben LIMIT/OFFSET sing di-bind integer
            // kelakuane podho ing telu driver
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        $username = isset($config["username"]) ? $config["username"] : null;
        $password = isset($config["password"]) ? $config["password"] : null;

        try {
            $pdo = new PDO(self::dsn($config), $username, $password, $options);
        } catch (PDOException $e) {
            throw new DatabaseException(
                "Gagal konek ke database '{$con}' ({$config["driver"]}): " . $e->getMessage(),
                null,
                [],
                $e
            );
        }

        if ("sqlite" == $config["driver"]) {
            // sqlite ora ngurusi foreign key nek ora dijaluk
            $pdo->exec("PRAGMA foreign_keys = ON");
        }

        // sql_mode ORA diowahi kanthi meneng-menengan — ngganti bawaan server
        // bisa ngowahi kelakuan query tanpa sing nduwe ngerti. Sing pengin
        // ngatur, tulisen cetha ing config: 'sql_mode' => '...'
        if ("mysql" == $config["driver"] and isset($config["sql_mode"])) {
            $statement = $pdo->prepare("SET SESSION sql_mode = ?");
            $statement->execute([$config["sql_mode"]]);
        }

        self::$connections[$con] = $pdo;

        return $pdo;
    }

    // dienggo test lan skrip sing kudu mbukak koneksi resik
    public static function forget($con = null)
    {
        if (null === $con) {
            self::$connections = [];

            return;
        }

        unset(self::$connections[$con]);
    }

    public static function opened()
    {
        return array_keys(self::$connections);
    }

    // -- placeholder {nama} --------------------------------------------------
    //
    // `{nama}` diowahi dadi parameter prepared statement tenanan — DUDU
    // ditembelake nganggo str_replace. Loro bentuk didhukung:
    //
    //     WHERE kategori = '{kategori}'   -->  WHERE kategori = :b_kategori_0
    //     LIMIT {limit}                   -->  LIMIT :b_limit_1
    //
    // Kutip sing ngubengi placeholder dibuwang, merga nilaine wis dibind aman.

    // $prefix perlu supaya rong potongan SQL sing digabung (umpamane rong
    // panggilan whereRaw kanthi jeneng binding padha) ora rebutan parameter
    public static function compileBindings($sql, $bind, $prefix = "b")
    {
        if (empty($bind)) return [$sql, []];

        $params = [];
        $counter = 0;

        // kutip tunggal/ganda sing ngubengi placeholder melu dimangsa
        $pattern = '/([\'"])?\{([A-Za-z_][A-Za-z0-9_]*)\}(?(1)\1)/';

        $sql = preg_replace_callback($pattern, function ($matches) use ($bind, $prefix, &$params, &$counter) {
            $key = $matches[2];

            // placeholder sing ora ono ing $bind ditinggal apa anane
            if (!array_key_exists($key, $bind)) return $matches[0];

            $name = "{$prefix}_{$key}_" . $counter++;

            $params[$name] = $bind[$key];

            return ":{$name}";
        }, $sql);

        return [$sql, $params];
    }

    public static function bindParam($statement, $name, $value, $driver)
    {
        // Bug pdo_firebird: PARAM_INT dikirim mentah tanpa ngetung skala kolom,
        // dadi 15000 ing NUMERIC(15,2) kewoco 150.00 — ora ono error. Nek
        // dikirim dadi string, server dhewe sing ngonversi manut tipe kolom.
        $tipeInt = "firebird" == $driver ? PDO::PARAM_STR : PDO::PARAM_INT;

        if (null === $value) {
            $statement->bindValue(":{$name}", null, PDO::PARAM_NULL);

            return;
        }

        if (is_bool($value)) {
            // mung postgres sing nduwe tipe boolean tenanan; liyane disimpen 1/0
            if ("pgsql" == $driver) {
                $statement->bindValue(":{$name}", $value, PDO::PARAM_BOOL);
            } else {
                $statement->bindValue(":{$name}", $value ? 1 : 0, $tipeInt);
            }

            return;
        }

        if (is_int($value)) {
            $statement->bindValue(":{$name}", $value, $tipeInt);

            return;
        }

        if (is_float($value)) {
            // float dikirim dadi string ben ora keno pembulatan locale
            $statement->bindValue(":{$name}", var_export($value, true), PDO::PARAM_STR);

            return;
        }

        if (is_array($value) or is_object($value)) {
            throw new DatabaseException(
                "Nilai binding '{$name}' kudu skalar, oleh " . gettype($value)
            );
        }

        $statement->bindValue(":{$name}", (string) $value, PDO::PARAM_STR);
    }

    // -- normalisasi hasil ---------------------------------------------------
    //
    // Saben driver nduwe kelakuan dhewe: sqlite mbalekake int asli, pgsql
    // mbalekake 't'/'f' kanggo boolean, mysql mbalekake string. Kabeh
    // diseragamake dadi string supaya ganti driver ora ngowahi tipe sing
    // ditampa kode. Sing pengin tipe asli njaluk liwat QueryBuilder::casts().

    public static function booleanColumns($statement, $driver)
    {
        if ("pgsql" != $driver) return [];

        $columns = [];

        for ($i = 0; $i < $statement->columnCount(); $i++) {
            $meta = @$statement->getColumnMeta($i);

            if (!$meta or !isset($meta["native_type"])) continue;

            if ("bool" == strtolower($meta["native_type"])) {
                $columns[$meta["name"]] = true;
            }
        }

        return $columns;
    }

    public static function normalizeRow($row, $booleans)
    {
        $normalized = [];

        foreach ($row as $key => $value) {
            if (null === $value) {
                $normalized[$key] = null;

                continue;
            }

            // postgres mbalekake boolean dadi 't'/'f' — diseragamake dadi '1'/'0'
            if (isset($booleans[$key])) {
                $normalized[$key] = self::castBool($value) ? "1" : "0";

                continue;
            }

            if (is_bool($value)) {
                $normalized[$key] = $value ? "1" : "0";

                continue;
            }

            if (is_resource($value)) {
                $normalized[$key] = stream_get_contents($value);

                continue;
            }

            $normalized[$key] = is_scalar($value) ? (string) $value : $value;
        }

        return $normalized;
    }

    public static function castBool($value)
    {
        if (is_bool($value)) return $value;

        if (is_int($value) or is_float($value)) return 0 != $value;

        $value = strtolower(trim((string) $value));

        return in_array($value, ["1", "t", "true", "y", "yes", "on"], true);
    }

    public static function castValue($value, $type)
    {
        if (null === $value) return null;

        switch ($type) {
            case "int":
            case "integer":
                return (int) $value;

            case "float":
            case "double":
                return (float) $value;

            case "bool":
            case "boolean":
                return self::castBool($value);

            case "string":
                return (string) $value;

            case "json":
                return json_decode((string) $value, true);

            default:
                throw new DatabaseException("Cast '{$type}' belum didukung");
        }
    }

    // -- query mentah --------------------------------------------------------

    public static function sql($sql, $bind = [], $con = "default")
    {
        $pdo = self::connection($con);
        $driver = self::driver($con);

        list($compiled, $params) = self::compileBindings($sql, $bind);

        try {
            $statement = $pdo->prepare($compiled);

            foreach ($params as $name => $value) {
                self::bindParam($statement, $name, $value, $driver);
            }

            $statement->execute();
        } catch (PDOException $e) {
            // ora tau di-echo ing kene — sing nemtokake apa sing katon marang
            // klien kuwi ErrorHandler, manut mode debug/production
            throw new DatabaseException(
                "Query gagal ({$driver}): " . $e->getMessage(),
                $compiled,
                $bind,
                $e
            );
        }

        return $statement;
    }

    public static function fetchAll($sql, $bind = [], $con = "default")
    {
        $statement = self::sql($sql, $bind, $con);

        $booleans = self::booleanColumns($statement, self::driver($con));

        $items = [];

        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $items[] = self::normalizeRow($row, $booleans);
        }

        $statement->closeCursor();

        return $items;
    }

    public static function fetchOne($sql, $bind = [], $con = "default")
    {
        $fetch = self::fetchAll($sql, $bind, $con);

        if (empty($fetch)) return null;

        return $fetch[0];
    }

    // $sequence mung ngaruh ing postgres.
    //
    // Tanpa $sequence, postgres kepeksa nganggo lastval() — sing mbalekake
    // sequence PUNGKASAN sing kesenggol ing sesi iki, dudu mesthi sequence
    // tabel sing mbok karepke. Nek ing request sing padha ono insert menyang
    // tabel liya, asile bisa salah tabel tanpa tandha apa-apa.
    //
    // Dalan sing kepenak: nganggo DB::table(...)->insertGetId() sing wis
    // nganggo RETURNING, dadi ora gumantung sesi babar pisan.
    // Firebird ora nduwe padanan lastval() postgres sing session-scoped —
    // GEN_ID(jeneng, 0) maca generator GLOBAL, dadi kudu dijaluk jenenge
    // sing cetha. Tanpa $sequence, ora ono cara aman kanggo mesthekake
    // generator sing dijaluk pancen sing mentas kesenggol dening request
    // iki — mula dilarang, dudu ditebak.
    public static function lastInsertId($con = "default", $sequence = null)
    {
        $pdo = self::connection($con);

        if ("firebird" == self::driver($con)) {
            if (null === $sequence) {
                throw new DatabaseException(
                    "DB::lastInsertId() ing firebird kudu dijaluk karo jeneng generator "
                        . "($sequence) — Firebird ora nduwe global 'id pungkasan ing sesi iki' "
                        . "kaya postgres. Nganggoa insertGetId(), utawa DB::sequenceName() "
                        . "kanggo njukuk jeneng generator-e."
                );
            }

            $statement = $pdo->prepare("SELECT GEN_ID(" . self::quote($sequence, $con) . ", 0) AS id FROM RDB\$DATABASE");
            $statement->execute();

            $row = $statement->fetch(PDO::FETCH_ASSOC);

            // reset(), dudu $row["id"] — alias "id" sing ora dikutip nglipet
            // dadi "ID" (uppercase) ing firebird
            if (false === $row) return null;

            $nilai = reset($row);

            return null === $nilai ? null : (string) $nilai;
        }

        if ("pgsql" == self::driver($con)) {
            $sql = null === $sequence
                ? "SELECT lastval() AS id"
                : "SELECT currval(:urutan) AS id";

            try {
                if (null === $sequence) {
                    $statement = $pdo->query($sql);
                } else {
                    $statement = $pdo->prepare($sql);
                    $statement->execute([":urutan" => $sequence]);
                }

                $row = $statement->fetch(PDO::FETCH_ASSOC);

                return isset($row["id"]) ? (string) $row["id"] : null;
            } catch (PDOException $e) {
                return null;
            }
        }

        $id = $pdo->lastInsertId();

        return ("" === $id or false === $id) ? null : (string) $id;
    }

    // Jeneng sequence sing nyangga kolom auto increment — kanggo dilebokake
    // menyang lastInsertId() ing postgres lan firebird.
    public static function sequenceName($table, $column = "id", $con = "default")
    {
        $driver = self::driver($con);

        // Firebird ora nduwe katalog kanggo nglacak generator mana sing
        // nyangga trigger tartamtu — jenenge mung konvensi sing dipesthekake
        // dhewe dening Schema::create(), dudu asil query.
        if ("firebird" == $driver) return "{$table}_seq";

        if ("pgsql" != $driver) return null;

        $row = self::fetchOne(
            "SELECT pg_get_serial_sequence('{tabel}', '{kolom}') AS urutan",
            ["tabel" => $table, "kolom" => $column],
            $con
        );

        return isset($row["urutan"]) ? $row["urutan"] : null;
    }

    // DB::transaction() ora didhukung ing firebird: pdo_firebird nduwe bug
    // sing dikonfirmasi tenanan (dites kaping pindho, ing Firebird 2.5.9 lan
    // 3.0.10, klien padha — dadi dudu soal mismatch versi) — rollBack() ora
    // tenanan mbatalake owahan, malah bisa ninggal lock nyangkut. Operasi
    // siji-siji (insert/update/delete tanpa transaksi) tetep aman.
    public static function transaction($callback, $con = "default")
    {
        if ("firebird" == self::driver($con)) {
            throw new DatabaseException(
                "DB::transaction() durung didhukung ing firebird — pdo_firebird nduwe bug "
                    . "rollBack() sing ora tenanan mbatalake owahan. Nganggoa operasi siji-siji "
                    . "utawa insertGetId(), aja gumantung transaksi kanggo firebird."
            );
        }

        $pdo = self::connection($con);

        $pdo->beginTransaction();

        try {
            $result = $callback($pdo);

            $pdo->commit();

            return $result;
        } catch (Throwable $e) {
            // KUDU Throwable, dudu Exception. Ing PHP 7, TypeError lan
            // Error liyane ora keturunan Exception — nek mung nyekel
            // Exception, kesalahan kaya kuwi bakal ninggal transaksi
            // kebukak lan barisé kadhung mlebu.
            if ($pdo->inTransaction()) $pdo->rollBack();

            throw $e;
        }
    }

    // -- quoting identifier --------------------------------------------------

    public static function quote($name, $con = "default")
    {
        $driver = self::driver($con);

        // ekspresi kaya * ditinggal apa anane
        if ("*" === $name) return "*";

        $quoted = [];

        foreach (explode(".", $name) as $part) {
            if ("*" === $part) {
                $quoted[] = "*";

                continue;
            }

            if ("mysql" == $driver) {
                $quoted[] = "`" . str_replace("`", "``", $part) . "`";
            } else {
                // postgres lan sqlite nganggo kutip ganda standar SQL
                $quoted[] = '"' . str_replace('"', '""', $part) . '"';
            }
        }

        return implode(".", $quoted);
    }

    // -- query builder -------------------------------------------------------

    public static function table($table, $con = "default")
    {
        return new QueryBuilder($table, $con);
    }
}
