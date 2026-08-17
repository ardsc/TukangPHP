<?php

// ============================================================================
// ErrorHandler
//
// Rong mode, dipilih liwat konstanta APP_DEBUG ing config.php:
//
//   APP_DEBUG = true   -> response ngemot pesen asli, file:line, lan stack trace
//   APP_DEBUG = false  -> response mung pesen umum + id error
//
// Sing kudu diinget: LOG MESTHI DITULIS LENGKAP ing rong mode kuwi. Mode mung
// nemtokake sepiro sing katon marang klien, dudu sepiro sing dicathet.
//
// Format response ditemtokake seko header Accept (delengen Response::wantsJson).
// ============================================================================

class ErrorHandler
{
    public static function boot()
    {
        error_reporting(E_ALL);

        // tampilan error bawaan php dipateni — kabeh liwat renderer dhewe, ben
        // mode production ora tau kebocoran path utawa query
        ini_set("display_errors", "0");
        ini_set("display_startup_errors", "0");
        ini_set("log_errors", "1");

        set_error_handler([__CLASS__, "handleError"]);
        set_exception_handler([__CLASS__, "handleException"]);
        register_shutdown_function([__CLASS__, "handleShutdown"]);
    }

    // -- handler -------------------------------------------------------------

    public static function handleException($e)
    {
        try {
            self::render($e);
        } catch (Throwable $inner) {
            // pungkasan banget: aja nganti handler dhewe sing mbledhos tanpa jejak
            error_log("[tukangphp] error handler gagal: " . $inner->getMessage());

            if (!headers_sent()) {
                http_response_code(500);
                header("Content-Type: text/plain; charset=UTF-8");
            }

            echo "Internal Server Error";
        }

        exit(1);
    }

    public static function handleError($level, $message, $file = null, $line = null)
    {
        // manut @suppression lan setelan error_reporting
        if (0 === (error_reporting() & $level)) return false;

        if (in_array($level, [E_USER_ERROR, E_RECOVERABLE_ERROR])) {
            throw new ErrorException($message, 0, $level, $file, $line);
        }

        // warning/notice ora mateni request — mung dicathet. Notice siji ing
        // sudhut sing arang dilewati ora sepadan karo mateni kabeh response.
        $names = [
            E_WARNING => "Warning",
            E_NOTICE => "Notice",
            E_DEPRECATED => "Deprecated",
            E_STRICT => "Strict",
            E_USER_WARNING => "User Warning",
            E_USER_NOTICE => "User Notice",
            E_USER_DEPRECATED => "User Deprecated",
        ];

        Log::message(
            isset($names[$level]) ? $names[$level] : "Error({$level})",
            $message,
            $file,
            $line
        );

        return true;
    }

    public static function handleShutdown()
    {
        $error = error_get_last();

        if (null === $error) return;

        $fatal = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];

        if (!in_array($error["type"], $fatal)) return;

        // fatal ora bisa dicekel set_error_handler, dadi kudu diranggeh ing kene
        self::render(new ErrorException(
            $error["message"],
            0,
            $error["type"],
            $error["file"],
            $error["line"]
        ));
    }

    // -- render --------------------------------------------------------------

    public static function status($e)
    {
        return $e instanceof HttpException ? $e->status : 500;
    }

    public static function id()
    {
        if (function_exists("random_bytes")) return bin2hex(random_bytes(8));

        return substr(md5(uniqid("", true)), 0, 16);
    }

    public static function render($e)
    {
        $status = self::status($e);
        $id = self::id();

        // log dhisik — sadurunge apa wae sing bisa gagal ing proses render
        Log::exception($e, $id, $status);

        // buwang output setengah mateng seko route sing mati ing tengah dalan
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        $json = Response::wantsJson();

        if (!headers_sent()) header("X-Error-Id: {$id}");

        if ($json) {
            Response::json(self::payload($status, $e, $id), $status);

            return;
        }

        Response::html(self::html($status, $e, $id), $status);
    }

    public static function messageForClient($status, $e)
    {
        if (Config::debug()) return $e->getMessage();

        // mode production: pesen umum wae. HttpException dianggep pesen sing
        // pancen ditulis kanggo klien (umpamane 404 utawa 403), dadi kena metu.
        if ($e instanceof HttpException) return $e->getMessage();

        return Response::statusText($status);
    }

    public static function payload($status, $e, $id)
    {
        $payload = [
            "message" => self::messageForClient($status, $e),
            "status" => $status,
            "id" => $id,
        ];

        if (Config::debug()) $payload["debug"] = self::detail($e);

        return $payload;
    }

    public static function trace($e)
    {
        $frames = [];

        foreach ($e->getTrace() as $frame) {
            $function = isset($frame["function"]) ? $frame["function"] : "{closure}";

            if (isset($frame["class"])) {
                $function = $frame["class"] . $frame["type"] . $function;
            }

            $frames[] = [
                "file" => isset($frame["file"]) ? $frame["file"] : "[internal]",
                "line" => isset($frame["line"]) ? $frame["line"] : 0,
                "function" => $function,
            ];
        }

        return $frames;
    }

    public static function detail($e)
    {
        $detail = [
            "type" => get_class($e),
            "message" => $e->getMessage(),
            "file" => $e->getFile(),
            "line" => $e->getLine(),
            "trace" => self::trace($e),
        ];

        if ($e instanceof DatabaseException and null !== $e->sql) {
            $detail["sql"] = preg_replace('/\s+/', " ", $e->sql);
            $detail["bind"] = $e->bind;
        }

        if (null !== $e->getPrevious()) {
            $detail["previous"] = self::detail($e->getPrevious());
        }

        return $detail;
    }

    // -- halaman HTML --------------------------------------------------------

    private static function style()
    {
        return "
            :root { color-scheme: light dark; }
            body { margin:0; padding:2.5rem 1.5rem; font:15px/1.6 -apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;
                   background:#f6f7f9; color:#1c1e21; }
            .box { max-width:52rem; margin:0 auto; background:#fff; border:1px solid #e3e5e8;
                   border-radius:10px; overflow:hidden; }
            .head { padding:1.25rem 1.5rem; border-bottom:1px solid #e3e5e8; }
            .status { font-size:2.25rem; font-weight:700; margin:0; letter-spacing:-.02em; }
            .title { margin:.15rem 0 0; color:#6b7280; font-weight:500; }
            .body { padding:1.25rem 1.5rem; }
            .msg { margin:0 0 1rem; font-size:1.05rem; }
            .meta { font:13px/1.5 ui-monospace,SFMono-Regular,Menlo,monospace; color:#6b7280; }
            h2 { font-size:.8rem; text-transform:uppercase; letter-spacing:.06em; color:#6b7280;
                 margin:1.5rem 0 .5rem; }
            pre { background:#f6f7f9; border:1px solid #e3e5e8; border-radius:6px; padding:.75rem 1rem;
                  overflow-x:auto; font:12.5px/1.6 ui-monospace,SFMono-Regular,Menlo,monospace; margin:0; }
            ol { margin:0; padding-left:1.5rem; font:12.5px/1.8 ui-monospace,SFMono-Regular,Menlo,monospace; }
            li { color:#4b5563; }
            .fn { color:#1c1e21; }
            @media (prefers-color-scheme: dark) {
                body { background:#141517; color:#e5e7eb; }
                .box { background:#1c1e21; border-color:#2f3237; }
                .head { border-color:#2f3237; }
                pre { background:#141517; border-color:#2f3237; }
                .fn { color:#e5e7eb; }
            }
        ";
    }

    public static function html($status, $e, $id)
    {
        $title = Response::statusText($status);
        $message = self::messageForClient($status, $e);

        $html = '<!doctype html><html lang="id"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . "<title>{$status} " . escapeHtml($title) . "</title>"
            . "<style>" . self::style() . "</style></head><body><div class=\"box\">"
            . "<div class=\"head\"><p class=\"status\">{$status}</p>"
            . "<p class=\"title\">" . escapeHtml($title) . "</p></div>"
            . "<div class=\"body\"><p class=\"msg\">" . escapeHtml($message) . "</p>"
            . "<p class=\"meta\">id: " . escapeHtml($id) . "</p>";

        if (Config::debug()) $html .= self::debugHtml($e);

        return $html . "</div></div></body></html>";
    }

    private static function debugHtml($e)
    {
        $html = "";

        $current = $e;
        $depth = 0;

        while (null !== $current) {
            $html .= "<h2>" . escapeHtml(0 === $depth ? "Exception" : "Disebabkan oleh") . "</h2>"
                . "<pre>" . escapeHtml(get_class($current)) . ": " . escapeHtml($current->getMessage()) . "\n"
                . escapeHtml($current->getFile()) . ":" . (int) $current->getLine() . "</pre>";

            if ($current instanceof DatabaseException and null !== $current->sql) {
                $html .= "<h2>SQL</h2><pre>" . escapeHtml(preg_replace('/\s+/', " ", $current->sql)) . "\n"
                    . escapeHtml(json_encode($current->bind)) . "</pre>";
            }

            $current = $current->getPrevious();
            $depth++;
        }

        $html .= "<h2>Stack trace</h2><ol>";

        foreach (self::trace($e) as $frame) {
            $html .= "<li><span class=\"fn\">" . escapeHtml($frame["function"]) . "</span><br>"
                . escapeHtml($frame["file"]) . ":" . (int) $frame["line"] . "</li>";
        }

        return $html . "</ol>";
    }
}
