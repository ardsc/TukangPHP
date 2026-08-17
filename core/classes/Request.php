<?php

// ============================================================================
// Request
//
// Request::boot() maca kahanan request sepisan, banjur disimpen ing properti
// statis. Router lan route njukuk seko kene, dudu langsung seko $_SERVER.
// ============================================================================

class Request
{
    private static $base = "";

    private static $url = "/";

    private static $method = "GET";

    private static $body = null;

    public static function boot()
    {
        self::$base = str_replace(["\\", " "], ["/", "%20"], dirname($_SERVER["SCRIPT_NAME"]));

        $url = str_replace("@", "%40", $_SERVER["REQUEST_URI"]);

        if (strpos($url, "?")) $url = explode("?", $url)[0];

        // project sing dipasang ing subfolder: potongan folder-e dibuwang
        if (self::$base != "/" and strlen(self::$base) > 0 and strpos($url, self::$base) === 0) {
            $url = substr($url, strlen(self::$base));
        } elseif (empty($url)) {
            $url = "/";
        }

        self::$url = $url;

        $method = $_SERVER["REQUEST_METHOD"];

        if (isset($_SERVER["HTTP_X_HTTP_METHOD_OVERRIDE"])) {
            $method = $_SERVER["HTTP_X_HTTP_METHOD_OVERRIDE"];
        } elseif (isset($_REQUEST["_method"])) {
            $method = $_REQUEST["_method"];
        }

        self::$method = strtoupper($method);

        self::$body = null;

        if (in_array(self::$method, ["POST", "PUT", "PATCH"])) {
            self::$body = file_get_contents("php://input");
        }
    }

    public static function url()
    {
        return self::$url;
    }

    public static function base()
    {
        return self::$base;
    }

    public static function method()
    {
        return self::$method;
    }

    public static function body()
    {
        return self::$body;
    }

    // -- maca isi ------------------------------------------------------------

    public static function query($key = null)
    {
        if (null !== $key) {
            return isset($_GET[$key]) ? $_GET[$key] : null;
        }

        return $_GET;
    }

    public static function data($key = null)
    {
        // kudu && — `and` presedhene luwih endhek tinimbang `=`, dadi syarat
        // kapindho bakal kebuwang lan kabeh request dianggep JSON
        $json = isset($_SERVER["CONTENT_TYPE"])
            && 0 === strpos($_SERVER["CONTENT_TYPE"], "application/json");

        if ($json and "" !== (string) self::$body) {
            $data = json_decode(self::$body, true);

            // klien kandha ngirim JSON nanging isine rusak — kuwi salahe klien,
            // dadi kudu diwenehi 400. Nek diterusake, body sing rusak bakal
            // meneng-meneng dadi array kosong lan request katon sukses.
            if (JSON_ERROR_NONE !== json_last_error()) {
                abort(400, "Body JSON ora sah: " . json_last_error_msg());
            }

            if (is_array($data)) {
                if (null !== $key) {
                    return isset($data[$key]) ? $data[$key] : null;
                }

                return $data;
            }
        }

        if (null !== $key) {
            return isset($_POST[$key]) ? $_POST[$key] : null;
        }

        return $_POST;
    }

    public static function file($key = null)
    {
        if (null !== $key) {
            return isset($_FILES[$key]) ? $_FILES[$key] : null;
        }

        return $_FILES;
    }

    // dijukuk seko header Authorization, ojo percoyo input klien liyane
    public static function bearerToken()
    {
        $headers = null;

        if (isset($_SERVER["Authorization"])) {
            $headers = trim($_SERVER["Authorization"]);
        } elseif (isset($_SERVER["HTTP_AUTHORIZATION"])) {
            // nginx utawa fast CGI
            $headers = trim($_SERVER["HTTP_AUTHORIZATION"]);
        } elseif (function_exists("apache_request_headers")) {
            $request_headers = apache_request_headers();

            // tambalan kanggo Android lawas — efek sampinge, gedhe-cilike
            // huruf ing jeneng header ora dadi soal
            $request_headers = array_combine(
                array_map("ucwords", array_keys($request_headers)),
                array_values($request_headers)
            );

            if (isset($request_headers["Authorization"])) {
                $headers = trim($request_headers["Authorization"]);
            }
        }

        if (!empty($headers) and preg_match("/Bearer\s(\S+)/", $headers, $matches)) {
            return $matches[1];
        }

        return null;
    }

    // -- validasi ------------------------------------------------------------

    // Njukuk data seko sumber sing cocog karo method, banjur divalidasi.
    // Nalika gagal, request langsung dipungkasi kanthi 422 — kode route ora
    // perlu ngurusi cabang error.
    public static function validate(array $rules)
    {
        $data = [];

        if ("GET" == self::$method) {
            $data = self::query();
        } elseif ("POST" == self::$method) {
            $file = array_map(function ($item) {
                unset($item["error"]);

                return $item;
            }, self::file());

            $data = array_merge($file, self::data());
        }

        $validated = Validator::make($data, $rules);

        if (empty($validated["errors"])) return $validated["data"];

        Response::json([
            "message" => "Validation error",
            "errors" => $validated["errors"],
        ], 422);

        exit;
    }
}
