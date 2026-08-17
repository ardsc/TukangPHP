<?php

// ============================================================================
// Cors
//
// Diatur seko konstanta CORS ing config.php:
//
//   const CORS = [
//       'origins' => ['*'],            // utawa ['https://app.contoh.id']
//       'credentials' => false,        // true nek klien ngirim cookie/Authorization
//       'methods' => ['GET', 'POST', ...],
//       'headers' => ['Accept', 'Content-Type', ...],
//       'max_age' => 1000,
//   ];
//
// Sing kudu dingerteni: 'origins' => ['*'] LAN 'credentials' => true kuwi
// kombinasi sing ORA SAH manut spesifikasi. Browser bakal nolak response-e —
// dadi setelan kaya ngono katon "kepasang" nanging sejatine ora tau mlaku.
// Nek pengin credentials, origin-e kudu didhaptar siji-siji.
// ============================================================================

class Cors
{
    private static $bawaan = [
        "origins" => ["*"],
        "credentials" => false,
        "methods" => ["GET", "POST", "PUT", "PATCH", "DELETE", "OPTIONS"],
        "headers" => [
            "Accept",
            "Authorization",
            "Content-Type",
            "Content-Length",
            "Accept-Encoding",
            "X-CSRF-Token",
            "X-Requested-With",
            "X-HTTP-Method-Override",
        ],
        "max_age" => 1000,
    ];

    public static function config()
    {
        $config = Config::get("CORS", []);

        if (!is_array($config)) $config = [];

        return array_merge(self::$bawaan, $config);
    }

    // Mbalekake nilai sing pantes kanggo header Access-Control-Allow-Origin,
    // utawa null nek origin-e ora oleh.
    public static function resolveOrigin($origin, $config)
    {
        $daftar = $config["origins"];

        if (!is_array($daftar)) $daftar = [$daftar];

        if (in_array("*", $daftar, true)) return "*";

        $origin = strtolower(trim($origin));

        foreach ($daftar as $siji) {
            if (strtolower(trim($siji)) === $origin) return $siji;
        }

        return null;
    }

    public static function boot()
    {
        $config = self::config();

        $origin = isset($_SERVER["HTTP_ORIGIN"]) ? $_SERVER["HTTP_ORIGIN"] : null;

        if (null !== $origin) {
            $oleh = self::resolveOrigin($origin, $config);

            if (null !== $oleh) {
                header("Access-Control-Allow-Origin: {$oleh}");

                // response beda-beda manut Origin, dadi cache lan CDN kudu
                // ngerti supaya ora nyuguhake response sing salah
                if ("*" !== $oleh) header("Vary: Origin");

                if ($config["credentials"]) {
                    if ("*" === $oleh) {
                        // fail closed: luwih becik credentials ora aktif
                        // tinimbang ngeculake origin apa wae maca response
                        // sing wis diotentikasi
                        Log::message(
                            "Config",
                            "CORS: 'credentials' => true ora bisa dibarengi 'origins' => ['*']. "
                                . "Header Allow-Credentials ora dikirim. Daftarke origin siji-siji.",
                            "config.php",
                            0
                        );
                    } else {
                        header("Access-Control-Allow-Credentials: true");
                    }
                }
            }
        }

        if ("OPTIONS" != $_SERVER["REQUEST_METHOD"]) return;

        // preflight rampung ing kene, ora diterusake menyang router
        header("Access-Control-Allow-Methods: " . implode(", ", $config["methods"]));
        header("Access-Control-Allow-Headers: " . implode(", ", $config["headers"]));
        header("Access-Control-Max-Age: " . (int) $config["max_age"]);

        http_response_code(204);

        exit;
    }
}
