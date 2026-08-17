<?php

require_once __DIR__ . "/../_seed.php";

/**
* @method GET
*/
return function () {

    contohSiapkanProduk();

    // nilai ruas dinamis dijukuk seko Router::param(), dudu seko argumen —
    // argumen kapisan wis kanggo asil middleware
    $id = Router::param("id");

    if (!is_numeric($id)) {
        abort(404, "Id produk kudu angka, oleh '{$id}'");
    }

    $produk = DB::table("produk_contoh")
        ->casts(["id" => "int", "stok" => "int", "harga" => "float", "aktif" => "bool"])
        ->where("id", (int) $id)
        ->first();

    if (null === $produk) {
        abort(404, "Produk {$id} ora ketemu");
    }

    return [
        "driver" => DB::driver(),
        "params" => Router::param(),
        "data" => $produk,
    ];
};
