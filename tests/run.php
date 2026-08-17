<?php

// Nglakoni kabeh test. Dijalanke ing njero container php72:
//
//   container exec php72 sh /var/www/html/simple_php_framework/container/test.sh

$berkas = [
    __DIR__ . "/core.php",
    __DIR__ . "/database.php",
    __DIR__ . "/http.php",
];

$kode = 0;

foreach ($berkas as $file) {
    echo "\n" . str_repeat("=", 72) . "\n";
    echo strtoupper(basename($file, ".php")) . "\n";
    echo str_repeat("=", 72) . "\n";

    // saben berkas mlaku ing proses dhewe supaya jeneng fungsi ora tabrakan
    // lan siji suite sing mbledhos ora nyeret liyane
    $perintah = escapeshellarg(PHP_BINARY) . " " . escapeshellarg($file);

    passthru($perintah, $status);

    if (0 !== $status) $kode = 1;
}

echo "\n" . str_repeat("=", 72) . "\n";

if (0 === $kode) {
    echo "\033[32mKABEH SUITE LULUS\033[0m\n";
} else {
    echo "\033[31mONO SUITE SING GAGAL\033[0m\n";
}

exit($kode);
