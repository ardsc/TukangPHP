<?php

// ============================================================================
// FRONT CONTROLLER
//
// Kabeh request mlebu liwat berkas iki (delengen .htaccess). Isine mung urutan
// nguripake — logikane manggon ing core/classes/.
// ============================================================================

require __DIR__ . "/config.php";

// output ditahan dhisik, ben error ing tengah dalan isih bisa mbuwang isi
// setengah mateng sadurunge nulis halaman error
ob_start();

require __DIR__ . "/core/bootstrap.php";

// urutane penting: handler kudu dhisik dhewe, ben kesalahan ing langkah
// sabanjure wis kecekel kanthi rapi
ErrorHandler::boot();

Cors::boot();

Request::boot();

Router::dispatch();
