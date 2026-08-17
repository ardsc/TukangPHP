<?php

/**
* @method GET
*/
return function () {

    // route sing mbalekake array otomatis dadi application/json —
    // iki dhewe wis dadi conto aturan kuwi
    return [
        "framework" => "TukangPHP",
        "keterangan" => "Dokumentasi urip. Saben tautan ing ngisor iki route tenanan sing bisa dijajal.",
        "mode_debug" => Config::debug(),
        "driver_default" => DB::driver(),
        "contoh" => [
            [
                "route" => "GET /contoh",
                "fitur" => "Return array dadi JSON",
                "keterangan" => "Halaman iki dhewe. Content-Type: application/json; charset=UTF-8",
            ],
            [
                "route" => "GET /contoh/teks",
                "fitur" => "Return string dadi teks polos",
                "keterangan" => "Content-Type: text/plain; charset=UTF-8",
            ],
            [
                "route" => "GET /contoh/produk",
                "fitur" => "Query database",
                "keterangan" => "Nganggo koneksi default. Query builder + LIMIT/OFFSET.",
            ],
            [
                "route" => "GET /contoh/produk/{id}",
                "fitur" => "Ruas dinamis",
                "keterangan" => "Berkas routes/contoh/produk/[id].php, njukuk nilaine nganggo Router::param('id').",
            ],
            [
                "route" => "GET /contoh/produk/halaman?per_page=2&page=1",
                "fitur" => "Paginasi + agregat",
                "keterangan" => "paginate() lan sum/avg/max. Ruas harfiah 'halaman' menang tinimbang [id].php.",
            ],
            [
                "route" => "POST /contoh/unggah",
                "fitur" => "Unggah berkas",
                "keterangan" => "Field 'berkas'. Ekstensi nganggo daftar putih, isine dipriksa finfo.",
            ],
            [
                "route" => "GET /contoh/manual",
                "fitur" => "Ngatur response dhewe",
                "keterangan" => "Response::json(..., 201) banjur return null.",
            ],
            [
                "route" => "GET /contoh/db/{driver}",
                "fitur" => "Ganti driver liwat konfigurasi",
                "keterangan" => "driver: sqlite | mysql | pgsql. Query sing padha, kode sing padha.",
            ],
            [
                "route" => "GET /contoh/aman/profil",
                "fitur" => "Middleware",
                "keterangan" => "Butuh header Authorization: Bearer rahasia-banget. Tanpa kuwi balik 401.",
            ],
            [
                "route" => "GET /contoh/validasi?nama=Aan&umur=30",
                "fitur" => "Validasi request",
                "keterangan" => "Gagal validasi otomatis balik 422.",
            ],
            [
                "route" => "GET /contoh/error/exception",
                "fitur" => "Exception ing njero callback",
                "keterangan" => "Balik 500. Isi response manut APP_DEBUG.",
            ],
            [
                "route" => "GET /contoh/error/fatal",
                "fitur" => "Fatal error PHP",
                "keterangan" => "Dicekel shutdown handler, tetep dadi 500 sing rapi.",
            ],
            [
                "route" => "GET /contoh/error/abort",
                "fitur" => "404 sing digawe dhewe",
                "keterangan" => "abort(404, 'pesen') seko njero callback.",
            ],
            [
                "route" => "GET /contoh/error/database",
                "fitur" => "Query gagal",
                "keterangan" => "Mode production ora oleh mbocorake SQL utawa path berkas.",
            ],
            [
                "route" => "GET /contoh/apa-wae-sing-ora-ono",
                "fitur" => "404 otomatis",
                "keterangan" => "Route sing ora ketemu.",
            ],
        ],
        "catatan_format" => "Tambahke header 'Accept: application/json' nalika njaluk halaman error supaya laporane dadi JSON, dudu HTML.",
    ];
};
