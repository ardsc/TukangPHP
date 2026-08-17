<?php

// ============================================================================
// HELPER
//
// Isine mung fungsi cilik sing kerep dipanggil seko route. Sing wujude
// perpustakaan — database, request, router, validasi, error handler — kabeh
// dadi kelas ing core/classes/ lan ditemokake autoloader.
//
// Ukuran kanggo mutusake: nek butuh nyimpen kahanan, nduwe sedulur sing
// gegandhengan, utawa arep tuwuh — kuwi kelas. Nek mung siji operasi cendhak
// tanpa kahanan, cukup fungsi.
//
// Berkas iki siji-sijine sing di-require kanthi manual sawise autoload.php,
// merga PHP ora nduwe mekanisme autoload kanggo fungsi.
// ============================================================================

// Mungkasi request kanthi status HTTP tinamtu.
//
// Sengaja fungsi, dudu Response::abort() — iki sing paling kerep ditulis ing
// route, lan abort(404) luwih kebaca tinimbang bentuk sing dawa.
function abort($status, $message = null)
{
    throw new HttpException($status, $message);
}

function escapeHtml($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

function errorInput($errors)
{
    http_response_code(422);

    return [
        "message" => "Validation error",
        "errors" => $errors,
    ];
}

function bcrypt($foo)
{
    return password_hash($foo, PASSWORD_BCRYPT, ["cost" => 11]);
}

function bcrypt_verify($foo, $hash)
{
    return password_verify($foo, $hash);
}

// Kanggo jeneng berkas lan sing sabangsane. DUDU kanggo token keamanan —
// rand() ora aman kanggo kuwi; nganggoa random_bytes().
function generateToken($length = 64)
{
    $characters = "0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ";

    $token = "";

    for ($i = 0; $i < $length; $i++) {
        $token .= $characters[rand(0, strlen($characters) - 1)];
    }

    return $token;
}

function dd($foo)
{
    if (!headers_sent()) header("Content-Type: text/plain; charset=UTF-8");

    var_dump($foo);

    exit;
}
