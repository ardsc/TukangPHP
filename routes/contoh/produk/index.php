<?php

require_once __DIR__ . "/../_seed.php";

/**
* @method GET
*/
return function () {

    contohSiapkanProduk();

    $filter = Request::validate([
        "kategori" => "string|max:50",
        "limit" => "int|min:1|max:100",
        "offset" => "int|min:0",
    ]);

    // ora perlu (int) manual — aturan 'int' wis ngasilake int tenanan,
    // sing kari mung nemtokake nilai bawaan nalika field-e ora dikirim
    $limit = null === $filter["limit"] ? 10 : $filter["limit"];
    $offset = null === $filter["offset"] ? 0 : $filter["offset"];

    $query = DB::table("produk_contoh")
        // tanpa casts kabeh nilai metu dadi string, padha kaya driver liyane
        ->casts(["id" => "int", "stok" => "int", "harga" => "float", "aktif" => "bool"])
        ->orderBy("id")
        ->limit($limit)
        ->offset($offset);

    if (null !== $filter["kategori"]) {
        $query->where("kategori", $filter["kategori"]);
    }

    $data = $query->get();

    // count() digawe seko builder anyar, merga builder ing ndhuwur wis
    // kadhung nggawa limit lan offset
    $total = DB::table("produk_contoh");

    if (null !== $filter["kategori"]) {
        $total->where("kategori", $filter["kategori"]);
    }

    return [
        "driver" => DB::driver(),
        "total" => $total->count(),
        "limit" => $limit,
        "offset" => $offset,
        "data" => $data,
    ];
};
