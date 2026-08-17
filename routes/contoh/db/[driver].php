<?php

require_once __DIR__ . "/../_seed.php";

/**
* @method GET
*/
return function () {

    $con = Router::param("driver");

    // ruas dinamis kudu dicocokake karo kunci ing config.php dhisik —
    // ojo tau langsung dilebokake dadi jeneng koneksi
    $tersedia = Config::connections();

    if (!in_array($con, $tersedia, true)) {
        abort(404, "Koneksi '{$con}' ora ono. Sing kasedhiya: " . implode(", ", $tersedia));
    }

    contohSiapkanProduk($con);

    // Kode ing ngisor iki pancen padha kanggo telu driver. Sing mbedakake
    // mung kunci koneksi — dudu SQL-e, dudu cara macane.
    $aktif = DB::table("produk_contoh", $con)
        ->casts(["id" => "int", "stok" => "int", "harga" => "float", "aktif" => "bool"])
        ->where("aktif", true)
        ->orderBy("harga", "desc")
        ->limit(3)
        ->get();

    $lewati_siji = DB::table("produk_contoh", $con)
        ->select("id", "nama")
        ->orderBy("id")
        ->offset(1)
        ->get();

    return [
        "koneksi" => $con,
        "driver" => DB::driver($con),
        "sql_sing_digawe" => DB::table("produk_contoh", $con)
            ->where("aktif", true)
            ->orderBy("harga", "desc")
            ->limit(3)
            ->toSql(),
        "cacah_kabeh" => DB::table("produk_contoh", $con)->count(),
        "cacah_aktif" => DB::table("produk_contoh", $con)->where("aktif", true)->count(),
        "telu_paling_larang" => $aktif,
        "offset_tanpa_limit" => $lewati_siji,
    ];
};
