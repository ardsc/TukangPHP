<?php

// ============================================================================
// Router
//
// URL dipetakake langsung menyang path berkas ing njero APP_DIR. Ora ono
// dhaptar route sing kudu didaftar — struktur folder kuwi dhaptare.
//
//   /                  routes/index.php
//   /produk            routes/produk.php  ->  routes/produk/index.php
//   /produk/42         routes/produk/[id].php
//
// Berkas route kudu mbalekake Closure lan nduwe docblock @method.
// ============================================================================

class Router
{
    // nilai ruas dinamis kanggo request iki, diisi resolve()
    private static $params = [];

    public static function param($key = null)
    {
        if (null === $key) return self::$params;

        return isset(self::$params[$key]) ? self::$params[$key] : null;
    }

    // URL dipecah dadi ruas sing wis dipesthekake aman — ora oleh ono sing
    // bisa mabur metu seko folder routes
    public static function segments($url)
    {
        $segments = [];

        foreach (explode("/", trim($url, "/")) as $segment) {
            if ("" === $segment) continue;

            // didecode dhisik, ben %2e%2e ora lolos seko pemeriksaan ing ngisor
            $segment = rawurldecode($segment);

            if ("." === $segment or ".." === $segment) return null;

            if (false !== strpos($segment, "/")) return null;
            if (false !== strpos($segment, "\\")) return null;
            if (false !== strpos($segment, "\0")) return null;

            $segments[] = $segment;
        }

        return $segments;
    }

    // Urutan pencarian saben ruas:
    //   1. berkas harfiah   routes/produk.php
    //   2. folder harfiah   routes/produk/index.php
    //   3. berkas dinamis   routes/[id].php
    //   4. folder dinamis   routes/[id]/index.php
    //
    // Ruas harfiah mesthi menang tinimbang ruas dinamis.
    public static function resolve($dir, $segments, $params = [])
    {
        if (empty($segments)) {
            $file = $dir . "/index.php";

            return is_file($file) ? ["file" => $file, "params" => $params] : null;
        }

        $segment = array_shift($segments);

        $last = empty($segments);

        if ($last) {
            // middleware.php dudu route — aja nganti bisa dijaluk langsung
            if ("middleware" !== $segment and is_file("{$dir}/{$segment}.php")) {
                return ["file" => "{$dir}/{$segment}.php", "params" => $params];
            }

            if (is_file("{$dir}/{$segment}/index.php")) {
                return ["file" => "{$dir}/{$segment}/index.php", "params" => $params];
            }
        } elseif (is_dir("{$dir}/{$segment}")) {
            $found = self::resolve("{$dir}/{$segment}", $segments, $params);

            if (null !== $found) return $found;
        }

        $entries = @scandir($dir);

        if (false === $entries) return null;

        foreach ($entries as $entry) {
            if (!preg_match('/^\[([A-Za-z_][A-Za-z0-9_]*)\](\.php)?$/', $entry, $matches)) continue;

            $next = $params;
            $next[$matches[1]] = $segment;

            // [id].php — mung cocok nek iki ruas pungkasan
            if (isset($matches[2])) {
                if ($last and is_file("{$dir}/{$entry}")) {
                    return ["file" => "{$dir}/{$entry}", "params" => $next];
                }

                continue;
            }

            // [id]/ — folder
            if (!is_dir("{$dir}/{$entry}")) continue;

            if ($last) {
                if (is_file("{$dir}/{$entry}/index.php")) {
                    return ["file" => "{$dir}/{$entry}/index.php", "params" => $next];
                }

                continue;
            }

            $found = self::resolve("{$dir}/{$entry}", $segments, $next);

            if (null !== $found) return $found;
        }

        return null;
    }

    // Pencarian mlaku seko folder njaba mlebu lan MANDHEG ing sing pisanan
    // ketemu, dadi middleware terluar sing menang — dudu sing paling spesifik.
    // Sengaja mung siji: ngrantai middleware nggawa urutan lan penanganan
    // kesalahan sing luwih rumit tinimbang regane kanggo framework sacilik iki.
    public static function middleware($handler_file)
    {
        $app = Config::appDir();

        $path = "";

        foreach (explode("/", str_replace($app, "", dirname($handler_file))) as $dir) {
            $path .= "{$dir}/";

            $file = $app . "{$path}middleware.php";

            if (is_file($file)) return require $file;
        }

        return null;
    }

    // Method dijukuk seko docblock @method. Tanpa docblock, berkas kuwi ora
    // diitung dadi route babar pisan.
    public static function methods($handler)
    {
        $reflector = new ReflectionFunction($handler);

        $comment = $reflector->getDocComment();

        if (!$comment) return null;

        if (!preg_match('/@method\s+(\S+)/', $comment, $matches)) return null;

        $methods = [];

        // @method GET|POST melu didhukung
        foreach (explode("|", $matches[1]) as $method) {
            $methods[] = strtoupper(trim($method));
        }

        return $methods;
    }

    public static function dispatch()
    {
        $segments = self::segments(Request::url());

        if (null === $segments) abort(404);

        $route = self::resolve(Config::appDir(), $segments);

        if (null === $route) abort(404);

        self::$params = $route["params"];

        $handler = require $route["file"];

        // berkas sing ora mbalekake Closure ora diitung dadi route
        if (!$handler instanceof Closure) abort(404);

        $methods = self::methods($handler);

        if (null === $methods) abort(404);

        $method = Request::method();

        // HEAD kuwi GET tanpa awak response. Klien lan proxy kerep nganggo iki
        // kanggo mriksa anane sumber daya; nolak kanthi 405 kuwi salah.
        // Sing mbuwang awak response Apache/PHP dhewe.
        if ("HEAD" === $method and !in_array("HEAD", $methods) and in_array("GET", $methods)) {
            $method = "GET";
        }

        if (!in_array($method, $methods)) {
            if (!headers_sent()) header("Allow: " . implode(", ", $methods));

            abort(405);
        }

        $middleware = self::middleware($route["file"]);

        Response::send(null !== $middleware ? $middleware($handler) : $handler());

        exit;
    }
}
