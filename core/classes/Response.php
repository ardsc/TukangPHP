<?php

// Ngetokake response lan nemtokake formate.
//
// Aturan inti framework urip ing Response::send(): array metu dadi JSON,
// liyane metu dadi teks polos.

class Response
{
    public static function statusText($status)
    {
        $texts = [
            400 => "Bad Request",
            401 => "Unauthorized",
            403 => "Forbidden",
            404 => "Not Found",
            405 => "Method Not Allowed",
            409 => "Conflict",
            422 => "Unprocessable Entity",
            429 => "Too Many Requests",
            500 => "Internal Server Error",
            503 => "Service Unavailable",
        ];

        return isset($texts[$status]) ? $texts[$status] : "Error";
    }

    // -- negosiasi isi -------------------------------------------------------

    public static function acceptQuality($accept, $mime)
    {
        list($type, $subtype) = explode("/", $mime);

        $best = 0.0;

        foreach (explode(",", $accept) as $entry) {
            $parts = explode(";", $entry);

            $candidate = strtolower(trim(array_shift($parts)));

            if ("" === $candidate) continue;

            $quality = 1.0;

            foreach ($parts as $param) {
                $param = trim($param);

                if (0 === stripos($param, "q=")) {
                    $quality = (float) substr($param, 2);
                }
            }

            // kudu nganggo || — `or` presedhene luwih endhek tinimbang `=`,
            // dadi rong syarat pungkasan bakal kebuwang nek nganggo `or`
            $cocok = $candidate === $mime
                || $candidate === "{$type}/*"
                || $candidate === "*/*";

            // tipe kaya application/vnd.api+json melu diitung dadi json
            if (!$cocok and "application/json" === $mime) {
                $cocok = (bool) preg_match('#^application/[a-z0-9.\-]+\+json$#', $candidate);
            }

            if ($cocok and $quality > $best) $best = $quality;
        }

        return $best;
    }

    public static function wantsJson()
    {
        $accept = isset($_SERVER["HTTP_ACCEPT"]) ? trim($_SERVER["HTTP_ACCEPT"]) : "";

        // tanpa header Accept, bawaane HTML
        if ("" === $accept) return false;

        $json = self::acceptQuality($accept, "application/json");
        $html = self::acceptQuality($accept, "text/html");

        if ($json <= 0) return false;

        // seri (umpamane Accept: */*) dianggep njaluk HTML
        return $json > $html;
    }

    // -- ngetokake -----------------------------------------------------------

    public static function json($data, $status = null)
    {
        $body = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        // json_encode mbalekake false nalika gagal — umume merga ono nilai
        // seko database sing dudu UTF-8 sing sah. Nek ora dicegat, klien
        // bakal nampa 200 kanthi awak kosong tanpa tandha apa-apa.
        if (false === $body) {
            throw new RuntimeException("Gagal nggawe JSON: " . json_last_error_msg());
        }

        if (!headers_sent()) {
            if (null !== $status) http_response_code($status);

            header("Content-Type: application/json; charset=UTF-8");
        }

        echo $body;
    }

    public static function text($body, $status = null)
    {
        if (!headers_sent()) {
            if (null !== $status) http_response_code($status);

            header("Content-Type: text/plain; charset=UTF-8");
        }

        echo $body;
    }

    public static function html($body, $status = null)
    {
        if (!headers_sent()) {
            if (null !== $status) http_response_code($status);

            header("Content-Type: text/html; charset=UTF-8");
        }

        echo $body;
    }

    // Aturan inti: array -> JSON, liyane -> teks polos.
    //
    // Kajaba null. Route sing mbalekake null dianggep wis ngurus response-e
    // dhewe — umpamane wis nyeluk Response::json() kanthi status khusus —
    // dadi framework ora melu-melu nempel header maneh.
    public static function send($result)
    {
        if (null === $result) return;

        if (is_array($result)) {
            self::json($result);

            return;
        }

        self::text($result);
    }
}
