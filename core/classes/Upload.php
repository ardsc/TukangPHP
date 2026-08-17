<?php

// ============================================================================
// Upload
//
//   $berkas = Upload::store(Request::file('foto'), [
//       'folder' => 'produk',
//       'extensions' => ['jpg', 'jpeg', 'png', 'webp'],
//       'max' => 2 * 1024 * 1024,
//   ]);
//
//   $berkas['path'];   // 'produk/9f2a....jpg'  -> disimpen ing STORAGE_PATH
//   $berkas['url'];    // STORAGE_URL . '/produk/9f2a....jpg'
//
// Gagal validasi nglempar HttpException 422, dadi route ora perlu ngurusi
// cabang error — persis kaya Request::validate().
//
// PENTING — sing dijaga ing kene:
//   - ekstensi nganggo DAFTAR PUTIH, dudu daftar ireng. Daftar ireng mesthi
//     bocor: .phtml, .php5, .phar, huruf gedhe, lsp.
//   - jeneng asli seko klien ORA TAU dienggo dadi jeneng berkas ing disk
//   - tipe isi dipriksa nganggo finfo, dudu manut $_FILES['type'] sing
//     pancen dikirim klien lan gampang diapusi
//   - folder tujuan dipesthekake isih ing njero STORAGE_PATH
// ============================================================================

class Upload
{
    // Peta ekstensi -> tipe isi sing kaanggep bener. Sing ora kedaftar ing
    // kene ora bisa diunggah, senajan ditulis ing 'extensions'.
    private static $tipe = [
        "jpg" => ["image/jpeg"],
        "jpeg" => ["image/jpeg"],
        "png" => ["image/png"],
        "gif" => ["image/gif"],
        "webp" => ["image/webp"],
        "bmp" => ["image/bmp", "image/x-ms-bmp"],
        "svg" => ["image/svg+xml", "text/plain", "text/xml", "application/xml"],
        "pdf" => ["application/pdf"],
        "csv" => ["text/csv", "text/plain", "application/csv"],
        "txt" => ["text/plain"],
        "zip" => ["application/zip", "application/x-zip-compressed"],
        "doc" => ["application/msword"],
        "docx" => ["application/vnd.openxmlformats-officedocument.wordprocessingml.document", "application/zip"],
        "xls" => ["application/vnd.ms-excel", "application/x-ole-storage"],
        "xlsx" => ["application/vnd.openxmlformats-officedocument.spreadsheetml.sheet", "application/zip"],
    ];

    private static $bawaan = [
        "folder" => "",
        "extensions" => ["jpg", "jpeg", "png", "webp", "pdf"],
        "max" => 2097152,
        "name" => null,
        "temp" => false,
    ];

    public static function basePath($temp = false)
    {
        if ($temp) return rtrim(Config::get("TEMP_PATH", Config::basePath() . "/tmp"), "/");

        return rtrim(Config::get("STORAGE_PATH", Config::basePath() . "/storage"), "/");
    }

    public static function url($path)
    {
        return rtrim(Config::get("STORAGE_URL", ""), "/") . "/" . ltrim($path, "/");
    }

    public static function path($path, $temp = false)
    {
        return self::basePath($temp) . "/" . ltrim($path, "/");
    }

    // Pesen kesalahan bawaan PHP kanggo $_FILES['error']
    private static function errorMessage($code)
    {
        $pesen = [
            UPLOAD_ERR_INI_SIZE => "Berkas melebihi batas upload_max_filesize server",
            UPLOAD_ERR_FORM_SIZE => "Berkas melebihi batas yang ditentukan formulir",
            UPLOAD_ERR_PARTIAL => "Berkas hanya terkirim sebagian",
            UPLOAD_ERR_NO_FILE => "Tidak ada berkas yang dikirim",
            UPLOAD_ERR_NO_TMP_DIR => "Folder sementara server tidak tersedia",
            UPLOAD_ERR_CANT_WRITE => "Server gagal menulis berkas",
            UPLOAD_ERR_EXTENSION => "Upload dihentikan oleh ekstensi PHP",
        ];

        return isset($pesen[$code]) ? $pesen[$code] : "Upload gagal";
    }

    // Njukuk ekstensi seko jeneng asli, nanging mung dienggo kanggo dicocokake
    // karo daftar putih — dudu dienggo langsung dadi jeneng berkas
    private static function extension($nama)
    {
        $ext = strtolower((string) pathinfo((string) $nama, PATHINFO_EXTENSION));

        return preg_match('/^[a-z0-9]{1,8}$/', $ext) ? $ext : "";
    }

    private static function detectMime($path)
    {
        if (!function_exists("finfo_open")) return null;

        $finfo = @finfo_open(FILEINFO_MIME_TYPE);

        if (false === $finfo) return null;

        $mime = @finfo_file($finfo, $path);

        finfo_close($finfo);

        return false === $mime ? null : strtolower($mime);
    }

    // Folder tujuan ora oleh mabur metu seko STORAGE_PATH
    private static function safeFolder($folder)
    {
        $folder = trim(str_replace("\\", "/", (string) $folder), "/");

        if ("" === $folder) return "";

        foreach (explode("/", $folder) as $bagean) {
            if ("" === $bagean or "." === $bagean or ".." === $bagean) {
                throw new HttpException(422, "Folder tujuan tidak valid");
            }

            if (!preg_match('/^[A-Za-z0-9._-]+$/', $bagean)) {
                throw new HttpException(422, "Folder tujuan tidak valid");
            }
        }

        return $folder;
    }

    public static function store($file, array $options = [])
    {
        $options = array_merge(self::$bawaan, $options);

        if (!is_array($file) or !isset($file["tmp_name"])) {
            abort(422, "Tidak ada berkas yang dikirim");
        }

        // beberapa berkas sekaligus durung didhukung — ben cetha, dudu meneng
        if (is_array($file["tmp_name"])) {
            abort(422, "Upload banyak berkas sekaligus belum didukung");
        }

        $code = isset($file["error"]) ? (int) $file["error"] : UPLOAD_ERR_OK;

        if (UPLOAD_ERR_OK !== $code) {
            abort(422, self::errorMessage($code));
        }

        // mesthekake iki pancen berkas seko unggahan HTTP, dudu path apa wae
        // sing disisipake liwat parameter
        if (!is_uploaded_file($file["tmp_name"])) {
            abort(422, "Berkas tidak berasal dari unggahan yang sah");
        }

        $ukuran = filesize($file["tmp_name"]);

        if ($ukuran > $options["max"]) {
            abort(422, sprintf(
                "Ukuran berkas %s melebihi batas %s",
                self::formatSize($ukuran),
                self::formatSize($options["max"])
            ));
        }

        $ext = self::extension(isset($file["name"]) ? $file["name"] : "");

        $oleh = array_map("strtolower", $options["extensions"]);

        if ("" === $ext or !in_array($ext, $oleh, true)) {
            abort(422, "Ekstensi berkas harus salah satu dari: " . implode(", ", $oleh));
        }

        // daftar putih tingkat framework — senajan 'extensions' salah tulis,
        // tipe sing ora dikenal ora bakal lolos
        if (!isset(self::$tipe[$ext])) {
            abort(422, "Ekstensi '{$ext}' tidak diizinkan");
        }

        $mime = self::detectMime($file["tmp_name"]);

        if (null !== $mime and !in_array($mime, self::$tipe[$ext], true)) {
            abort(422, "Isi berkas ({$mime}) tidak cocok dengan ekstensi .{$ext}");
        }

        $folder = self::safeFolder($options["folder"]);

        $tujuan = self::basePath($options["temp"]) . ("" === $folder ? "" : "/" . $folder);

        if (!is_dir($tujuan) and !@mkdir($tujuan, 0775, true)) {
            throw new RuntimeException("Gagal nggawe folder {$tujuan}");
        }

        $nama = null === $options["name"]
            ? self::randomName($ext)
            : basename($options["name"]);

        $path = ("" === $folder ? "" : $folder . "/") . $nama;

        if (!@move_uploaded_file($file["tmp_name"], $tujuan . "/" . $nama)) {
            throw new RuntimeException("Gagal mindhah berkas unggahan menyang {$tujuan}");
        }

        @chmod($tujuan . "/" . $nama, 0644);

        return [
            "nama" => $nama,
            "nama_asli" => isset($file["name"]) ? basename($file["name"]) : null,
            "path" => $path,
            "url" => $options["temp"] ? null : self::url($path),
            "ukuran" => $ukuran,
            "mime" => $mime,
            "ekstensi" => $ext,
        ];
    }

    // Jeneng acak nganggo random_bytes — beda karo generateToken() sing
    // nganggo rand(). Ing kene jeneng sing bisa ditebak ateges berkas
    // wong liya bisa dibedhek alamate.
    public static function randomName($ext)
    {
        if (function_exists("random_bytes")) {
            $acak = bin2hex(random_bytes(16));
        } else {
            $acak = md5(uniqid("", true));
        }

        return date("Ymd") . "-" . $acak . "." . $ext;
    }

    public static function delete($path, $temp = false)
    {
        $folder = self::basePath($temp);

        $penuh = $folder . "/" . ltrim(str_replace("\\", "/", (string) $path), "/");

        $nyata = realpath($penuh);

        // ojo nganti path seko luar bisa mbusak berkas ing njaba storage
        if (false === $nyata or 0 !== strpos($nyata, realpath($folder) . "/")) return false;

        return @unlink($nyata);
    }

    public static function formatSize($bytes)
    {
        if ($bytes >= 1048576) return round($bytes / 1048576, 1) . " MB";

        if ($bytes >= 1024) return round($bytes / 1024) . " KB";

        return $bytes . " B";
    }
}
