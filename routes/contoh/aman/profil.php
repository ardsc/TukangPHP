<?php

/**
* @method GET
*/
return function ($pengguna) {

    // $pengguna kuwi persis apa sing dibalekake middleware liwat $next(...)
    return [
        "message" => "Kowe wis mlebu",
        "pengguna" => $pengguna,
        "middleware" => "routes/contoh/aman/middleware.php",
    ];
};
