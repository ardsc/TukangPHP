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

                return "INTEGER PRIMARY KEY AUTOINCREMENT";

            case "string":
                $length = null === $param ? 255 : (int) $param;

                return "VARCHAR({$length})";

            case "text":
                return "TEXT";

            case "int":
                return "INTEGER";

            case "bigint":
                return "BIGINT";

            case "bool":
                // mung postgres sing nduwe BOOLEAN asli
                if ("pgsql" == $driver) return "BOOLEAN";
                if ("mysql" == $driver) return "TINYINT(1)";

                return "INTEGER";

            case "decimal":
                $precision = null === $param ? "10,2" : $param;

                return "pgsql" == $driver ? "NUMERIC({$precision})" : "DECIMAL({$precision})";

            case "datetime":
                if ("pgsql" == $driver) return "TIMESTAMP";
                if ("mysql" == $driver) return "DATETIME";

                return "TEXT";

            case "date":
                return "sqlite" == $driver ? "TEXT" : "DATE";

            default:
                throw new DatabaseException("Tipe kolom '{$type}' belum didukung");
        }
    }

    public static function create($table, array $columns, $con = "default")
    {
        $driver = DB::driver($con);

        $definitions = [];

        foreach ($columns as $column => $type) {
            $definitions[] = DB::quote($column, $con) . " " . self::columnType($type, $driver);
        }

        $sql = "CREATE TABLE IF NOT EXISTS " . DB::quote($table, $con)
            . " (" . implode(", ", $definitions) . ")";

        DB::connection($con)->exec($sql);
    }

    public static function drop($table, $con = "default")
    {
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

        $row = DB::fetchOne(
            "SELECT table_name FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = '{table}'",
            ["table" => $table],
            $con
        );

        return null !== $row;
    }
}
