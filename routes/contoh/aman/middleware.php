<?php

// Middleware ing folder iki mlaku kanggo kabeh route ing sanjerone.
//
// Elingo: pencarian middleware mlaku seko folder njaba mlebu lan MANDHEG ing
// sing pisanan ketemu. Dadi middleware ing routes/ bakal ngalahake middleware
// ing routes/contoh/aman/ — dudu sing paling spesifik sing menang.

return function ($next) {

    // -- bagean logging ------------------------------------------------------

    $mulai = microtime(true);

    // saluran dhewe -> storage/logs/akses-YYYY-MM-DD.log
    Log::write("akses", sprintf(
        "[%s] %s %s\n",
        date("Y-m-d H:i:s"),
        Request::method(),
        isset($_SERVER["REQUEST_URI"]) ? $_SERVER["REQUEST_URI"] : "-"
    ));

    // -- bagean auth ---------------------------------------------------------

    // dijukuk seko header Authorization, ojo percoyo input klien liyane
    $token = Request::bearerToken();

    if (null === $token) {
        abort(401, "Header Authorization: Bearer <token> ora ono");
    }

    if ("rahasia-banget" !== $token) {
        abort(403, "Token ora cocog");
    }

    $pengguna = [
        "id" => 1,
        "nama" => "Aan",
        "peran" => "admin",
        "token" => substr($token, 0, 4) . "...",
    ];

    // apa wae sing dibalekake ing kene mlebu dadi argumen handler
    $hasil = $next($pengguna);

    // sawise handler rampung isih bisa nambahi cathetan
    Log::write("akses", sprintf("    rampung ing %.1f ms\n", (microtime(true) - $mulai) * 1000));

    return $hasil;
};
