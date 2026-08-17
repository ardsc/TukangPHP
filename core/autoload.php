<?php

// ============================================================================
// AUTOLOAD
//
// Watesan sing kudu dingerteni: spl_autoload_register mung nggarap KELAS.
// PHP ora nduwe mekanisme autoload kanggo fungsi, mangka framework iki
// mayoritas isine fungsi. Mula:
//
//   - kelas   -> ditemokake otomatis ing core/classes/
//   - fungsi  -> berkase kudu tetep di-require, delengen core/bootstrap.php
//
// Ora ono namespace lan ora ono PSR-4 ing kene. Kelase mung telu, lan kabeh
// manggon ing siji folder — peta jeneng-kelas-dadi-jeneng-berkas wis cukup.
// ============================================================================

spl_autoload_register(function ($class) {

    // jeneng kelas sing sah dadi jeneng berkas: huruf, angka, garis ngisor.
    // Sing nganggo namespace utawa karakter aneh langsung ditolak, ben ora ono
    // jeneng kelas sing bisa nuding menyang berkas ing njaba core/classes/.
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $class)) return;

    $file = __DIR__ . "/classes/{$class}.php";

    if (is_file($file)) require $file;
});
