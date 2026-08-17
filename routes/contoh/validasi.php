<?php

/**
* @method GET
*/
return function () {

    // gagal validasi otomatis mungkasi request kanthi 422 —
    // ora perlu ngurusi cabang error ing kene
    $input = Request::validate([
        "nama" => "required|string|max:100",
        "umur" => "required|int|min:17|max:100",
        "email" => "email",
        "status" => "in:aktif,nonaktif",
    ]);

    return [
        "message" => "Validasi lolos",
        "data" => $input,
    ];
};
