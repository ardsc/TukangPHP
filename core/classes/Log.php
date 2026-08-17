<?php

// Nulis log menyang storage/logs/{saluran}-YYYY-MM-DD.log.
//
// Sing kudu diinget: Log::exception() MESTHI nulis lengkap, ora peduli mode
// debug utawa production. Mode mung nemtokake sepiro sing katon marang klien.

class Log
{
    public static function path()
    {
        return Config::logPath();
    }

    // Gagal nulis log ora oleh ngrusak response — mula kabeh operasi berkas
    // ing kene disenyapake lan bali menyang error_log bawaan PHP.
    public static function write($channel, $text)
    {
        $dir = self::path();

        if (!is_dir($dir)) @mkdir($dir, 0775, true);

        if (!is_dir($dir) or !is_writable($dir)) {
            error_log("[tukangphp] gagal nulis log menyang {$dir}: {$text}");

            return false;
        }

        $file = $dir . "/" . $channel . "-" . date("Y-m-d") . ".log";

        return false !== @file_put_contents($file, $text, FILE_APPEND | LOCK_EX);
    }

    public static function exception($e, $id, $status)
    {
        $lines = [];

        $lines[] = sprintf(
            "[%s] id=%s status=%d %s %s from=%s",
            date("Y-m-d H:i:s"),
            $id,
            $status,
            isset($_SERVER["REQUEST_METHOD"]) ? $_SERVER["REQUEST_METHOD"] : "CLI",
            isset($_SERVER["REQUEST_URI"]) ? $_SERVER["REQUEST_URI"] : "-",
            isset($_SERVER["REMOTE_ADDR"]) ? $_SERVER["REMOTE_ADDR"] : "-"
        );

        $current = $e;
        $depth = 0;

        while (null !== $current) {
            $lines[] = sprintf(
                "%s%s: %s",
                0 === $depth ? "  " : "  caused by ",
                get_class($current),
                $current->getMessage()
            );

            $lines[] = sprintf("    at %s:%d", $current->getFile(), $current->getLine());

            // detail query mung mlebu log — ora tau mlebu response production
            if ($current instanceof DatabaseException and null !== $current->sql) {
                $lines[] = "    sql: " . preg_replace('/\s+/', " ", $current->sql);
                $lines[] = "    bind: " . json_encode($current->bind);
            }

            if (0 === $depth) {
                foreach (explode("\n", $current->getTraceAsString()) as $frame) {
                    $lines[] = "    " . $frame;
                }
            }

            $current = $current->getPrevious();
            $depth++;
        }

        return self::write("error", implode("\n", $lines) . "\n\n");
    }

    public static function message($level, $message, $file = null, $line = null)
    {
        return self::write("error", sprintf(
            "[%s] %s: %s at %s:%d\n\n",
            date("Y-m-d H:i:s"),
            $level,
            $message,
            $file,
            $line
        ));
    }
}
