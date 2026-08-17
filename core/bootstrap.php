<?php

// ============================================================================
// BOOTSTRAP
//
// Cendhak, lan pancen kudune cendhak: kabeh perpustakaan wujude kelas, dadi
// autoloader sing nggoleki nalika sepisanan dienggo. Sing kudu di-require
// manual mung helpers.php, merga PHP ora nduwe autoload kanggo fungsi.
//
// Berkas iki mung NDEFINISIKAN. Sing NGLAKONI ono ing index.php — dadi
// bootstrap aman di-require seko skrip CLI (test, seeder, cron) tanpa ndadak
// ngurupake handler utawa maca request.
// ============================================================================

require __DIR__ . "/autoload.php";

require __DIR__ . "/helpers.php";
