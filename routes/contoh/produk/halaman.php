<?php

require_once __DIR__ . "/../_seed.php";

/**
* @method GET
*/
return function () {

    contohSiapkanProduk();

    // Ruas harfiah menang tinimbang [id].php, dadi /contoh/produk/halaman
    // tekan berkas iki — dudu dianggep id sing jenenge "halaman".
    $filter = Request::validate([
        "per_page" => "int|min:1|max:100",
        "page" => "int|min:1",
    ]);

    $perPage = null === $filter["per_page"] ? 2 : $filter["per_page"];

    // paginate() ngitung total seko salinan builder tanpa limit/offset, dadi
    // filter tetep melu nanging potongan kacane ora
    $hasil = DB::table("produk_contoh")
        ->casts(["id" => "int", "stok" => "int", "harga" => "float", "aktif" => "bool"])
        ->where("aktif", true)
        ->orderBy("id")
        ->paginate($perPage, $filter["page"]);

    $hasil["ringkesan"] = [
        "cacah_aktif" => DB::table("produk_contoh")->where("aktif", true)->count(),
        "total_stok" => DB::table("produk_contoh")->sum("stok"),
        "rata_harga" => DB::table("produk_contoh")->avg("harga"),
        "paling_larang" => DB::table("produk_contoh")->max("harga"),
    ];

    return $hasil;
};
