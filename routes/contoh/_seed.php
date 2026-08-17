<?php

// Dudu route — berkas iki ora mbalekake Closure, dadi /contoh/_seed tetep 404.
// Isine mung nyiapke tabel demo ben route /contoh bisa dijajal ing driver apa
// wae tanpa migrasi manual. Panggilen nganggo require_once.

function contohSiapkanProduk($con = "default")
{
    if (Schema::hasTable("produk_contoh", $con)) return;

    Schema::create("produk_contoh", [
        "id" => "id",
        "nama" => "string:100",
        "kategori" => "string:50",
        "harga" => "decimal:12,2",
        "stok" => "int",
        "aktif" => "bool",
    ], $con);

    $benih = [
        ["nama" => "Keyboard Mekanik", "kategori" => "aksesoris", "harga" => "750000.00", "stok" => 12, "aktif" => true],
        ["nama" => "Mouse Wireless", "kategori" => "aksesoris", "harga" => "185000.00", "stok" => 0, "aktif" => false],
        ["nama" => "Monitor 24 Inci", "kategori" => "display", "harga" => "1850000.00", "stok" => 4, "aktif" => true],
        ["nama" => "Kabel HDMI 2m", "kategori" => "aksesoris", "harga" => "45000.00", "stok" => 30, "aktif" => true],
        ["nama" => "Docking USB-C", "kategori" => "aksesoris", "harga" => "620000.00", "stok" => 7, "aktif" => true],
    ];

    foreach ($benih as $baris) {
        DB::table("produk_contoh", $con)->insert($baris);
    }
}
