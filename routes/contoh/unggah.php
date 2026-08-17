<?php

/**
* @method POST
*/
return function () {

    // Gagal validasi nglempar 422 dhewe, dadi ora perlu cabang error ing kene.
    // Ekstensi nganggo daftar putih; tipe isine dipriksa nganggo finfo, dudu
    // manut apa sing dikandhakake klien.
    $berkas = Upload::store(Request::file("berkas"), [
        "folder" => "contoh",
        "extensions" => ["jpg", "jpeg", "png", "webp", "pdf", "txt"],
        "max" => 1024 * 1024,
    ]);

    return [
        "message" => "Berkas ditampa",
        "berkas" => $berkas,
    ];
};
