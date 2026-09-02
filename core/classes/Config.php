<?php

// Maca config.php. Konfigurasi ing framework iki wujude konstanta, dadi kelas
// iki mung nglapisi `defined()`/`constant()` supaya sing manggil ora perlu
// mikir apa konstantane ono utawa ora.

class Config
{
    // Setelan koneksi diurai sepisan wae. DB::quote() nyeluk DB::driver() saben
    // kolom, dadi tanpa iki siji query patang kolom ateges patang kali ngurai
    // konstanta sing isine ora bakal owah sasuwene request.
    private static $database = [];

    public static function get($name, $default = null)
    {
        return defined($name) ? constant($name) : $default;
    }

    public static function basePath()
    {
        // core/classes/Config.php -> mundur rong tingkat tekan oyot project
        return dirname(dirname(__DIR__));
    }

    public static function debug()
    {
        // bawaane production — luwih becik kesupen nyalakke debug tinimbang
        // kesupen mateni ing server tenanan
        return (bool) self::get("APP_DEBUG", false);
    }

    public static function appDir()
    {
        return rtrim(self::get("APP_DIR", self::basePath() . "/routes"), "/");
    }

    public static function logPath()
    {
        return self::get("LOG_PATH", self::basePath() . "/storage/logs");
    }

    // kanggo test lan skrip sing ngganti konfigurasi ing satengahing dalan
    public static function forget()
    {
        self::$database = [];
    }

    // Nomalisasi setelan siji koneksi: ngisi bawaan, ngresiki jeneng driver,
    // lan nolak driver sing durung didhukung.
    public static function database($con = "default")
    {
        if (isset(self::$database[$con])) return self::$database[$con];

        $all = self::get("DATABASE");

        if (null === $all) {
            throw new DatabaseException("Konstanta DATABASE durung didefinisikan ing config.php");
        }

        if (!array_key_exists($con, $all)) {
            throw new DatabaseException("Koneksi database '{$con}' tidak ada di config.php");
        }

        $config = $all[$con];

        // 'driver' kena ora ditulis; sing paling kerep dienggo dianggep bawaan
        if (!isset($config["driver"])) $config["driver"] = "mysql";

        $config["driver"] = strtolower($config["driver"]);

        $alias = [
            "postgres" => "pgsql",
            "postgresql" => "pgsql",
            "mysqli" => "mysql",
            "mariadb" => "mysql",
            "sqlite3" => "sqlite",
        ];

        if (isset($alias[$config["driver"]])) {
            $config["driver"] = $alias[$config["driver"]];
        }

        if (!in_array($config["driver"], ["mysql", "pgsql", "sqlite", "firebird"])) {
            throw new DatabaseException("Driver database '{$config["driver"]}' belum didukung");
        }

        // mung sing lolos sing disimpen — sing salah kudu tetep mbengok
        // saben dijaluk
        self::$database[$con] = $config;

        return $config;
    }

    public static function connections()
    {
        $all = self::get("DATABASE", []);

        return array_keys($all);
    }
}
