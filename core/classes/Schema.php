<?php

// Helper skema sing sithik banget — kanggo seeding lan test, supaya DDL ora
// perlu ditulis kaping telu. Iki DUDU sistem migrasi.
//
//   Schema::create("produk", [
//       "id" => "id",
//       "nama" => "string:100",
//       "aktif" => "bool",
//   ], $con);

class Schema
{
    // Tipe abstrak diterjemahake dadi tipe asli saben driver.
    public static function columnType($type, $driver)
    {
        $parts = explode(":", $type, 2);

        $name = strtolower($parts[0]);
        $param = isset($parts[1]) ? $parts[1] : null;

        switch ($name) {
            case "id":
                if ("mysql" == $driver) return "BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY";
                if ("pgsql" == $driver) return "BIGSERIAL PRIMARY KEY";
                // firebird ora nduwe IDENTITY ing 2.5 — auto increment-e
                // digarap manual liwat GENERATOR+TRIGGER ing create(), kolom
                // iki mung BIGINT PRIMARY KEY biasa
                if ("firebird" == $driver) return "BIGINT NOT NULL PRIMARY KEY";

                return "INTEGER PRIMARY KEY AUTOINCREMENT";

            case "string":
                $length = null === $param ? 255 : (int) $param;

                return "VARCHAR({$length})";

            case "text":
                // Firebird ora nduwe tipe TEXT — BLOB SUB_TYPE TEXT kuwi
                // padanane
                return "firebird" == $driver ? "BLOB SUB_TYPE TEXT" : "TEXT";

            case "int":
                return "INTEGER";

            case "bigint":
                return "BIGINT";

            case "bool":
                // mung postgres sing nduwe BOOLEAN asli. Firebird 3.0
                // sejatine wis nduwe BOOLEAN, nanging 2.5 durung — dienggo
                // SMALLINT wae ing loro-lorone ben ora perlu deteksi versi
                if ("pgsql" == $driver) return "BOOLEAN";
                if ("mysql" == $driver) return "TINYINT(1)";
                if ("firebird" == $driver) return "SMALLINT";

                return "INTEGER";

            case "decimal":
                $precision = null === $param ? "10,2" : $param;

                return "pgsql" == $driver ? "NUMERIC({$precision})" : "DECIMAL({$precision})";

            case "datetime":
                if ("pgsql" == $driver) return "TIMESTAMP";
                if ("mysql" == $driver) return "DATETIME";
                if ("firebird" == $driver) return "TIMESTAMP";

                return "TEXT";

            case "date":
                return "sqlite" == $driver ? "TEXT" : "DATE";

            default:
                throw new DatabaseException("Tipe kolom '{$type}' belum didukung");
        }
    }

    // Jeneng GENERATOR lan TRIGGER kanggo auto increment firebird —
    // konvensi tetep, dipakai bareng karo DB::sequenceName()
    private static function firebirdGeneratorName($table)
    {
        return "{$table}_seq";
    }

    private static function firebirdTriggerName($table)
    {
        return "{$table}_bi";
    }

    public static function create($table, array $columns, $con = "default")
    {
        $driver = DB::driver($con);

        // Firebird ora ngerti "IF NOT EXISTS" babar pisan (dites gagal ing
        // 2.5 lan 3.0) — kudu dicek dhewe sadurunge nyoba nggawe
        if ("firebird" == $driver and self::hasTable($table, $con)) return;

        $definitions = [];
        $idColumn = null;

        foreach ($columns as $column => $type) {
            $definitions[] = DB::quote($column, $con) . " " . self::columnType($type, $driver);

            if ("firebird" == $driver and "id" == strtolower(explode(":", $type, 2)[0])) {
                $idColumn = $column;
            }
        }

        $sql = ("firebird" == $driver ? "CREATE TABLE " : "CREATE TABLE IF NOT EXISTS ")
            . DB::quote($table, $con)
            . " (" . implode(", ", $definitions) . ")";

        DB::connection($con)->exec($sql);

        if (null === $idColumn) return;

        // firebird ora nduwe AUTO_INCREMENT/IDENTITY sing jalan ing 2.5 lan
        // 3.0 pisan — auto increment digarap manual liwat GENERATOR + trigger
        // BEFORE INSERT, pola sing wis suwe dienggo ing Firebird sadurunge
        // IDENTITY ditambahake (3.0), lan tetep jalan ing 3.0 uga
        $generator = DB::quote(self::firebirdGeneratorName($table), $con);
        $trigger = DB::quote(self::firebirdTriggerName($table), $con);
        $quotedTable = DB::quote($table, $con);
        $quotedColumn = DB::quote($idColumn, $con);

        $pdo = DB::connection($con);

        $pdo->exec("CREATE GENERATOR {$generator}");
        $pdo->exec("SET GENERATOR {$generator} TO 0");
        $pdo->exec(
            "CREATE TRIGGER {$trigger} FOR {$quotedTable} ACTIVE BEFORE INSERT AS "
                . "BEGIN IF (NEW.{$quotedColumn} IS NULL) THEN "
                . "NEW.{$quotedColumn} = GEN_ID({$generator}, 1); END"
        );
    }

    public static function drop($table, $con = "default")
    {
        $driver = DB::driver($con);

        if ("firebird" == $driver) {
            // GENERATOR/TRIGGER-e ora mesthi ana (mung tabel karo kolom
            // 'id' sing nduwe) — dijaluk mbuwang, error-e diabaikan wae
            // nek pancen ora ana. Kudu diurutake sadurunge tabel diguwak,
            // merga trigger nyekel tabel-e.
            try {
                $pdo = DB::connection($con);
                $pdo->exec("DROP TRIGGER " . DB::quote(self::firebirdTriggerName($table), $con));
            } catch (PDOException $e) {
            }

            try {
                DB::connection($con)->exec("DROP GENERATOR " . DB::quote(self::firebirdGeneratorName($table), $con));
            } catch (PDOException $e) {
            }

            if (!self::hasTable($table, $con)) return;

            DB::connection($con)->exec("DROP TABLE " . DB::quote($table, $con));

            return;
        }

        DB::connection($con)->exec("DROP TABLE IF EXISTS " . DB::quote($table, $con));
    }

    public static function hasTable($table, $con = "default")
    {
        $driver = DB::driver($con);

        if ("sqlite" == $driver) {
            $row = DB::fetchOne(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name = '{table}'",
                ["table" => $table],
                $con
            );

            return null !== $row;
        }

        if ("pgsql" == $driver) {
            $row = DB::fetchOne(
                "SELECT tablename FROM pg_catalog.pg_tables
                 WHERE schemaname NOT IN ('pg_catalog', 'information_schema')
                 AND tablename = '{table}'",
                ["table" => $table],
                $con
            );

            return null !== $row;
        }

        if ("firebird" == $driver) {
            $row = DB::fetchOne(
                "SELECT RDB\$RELATION_NAME AS nama FROM RDB\$RELATIONS
                 WHERE RDB\$SYSTEM_FLAG = 0 AND RDB\$VIEW_BLR IS NULL
                 AND RDB\$RELATION_NAME = '{table}'",
                ["table" => $table],
                $con
            );

            return null !== $row;
        }

        $row = DB::fetchOne(
            "SELECT table_name FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = '{table}'",
            ["table" => $table],
            $con
        );

        return null !== $row;
    }
}
