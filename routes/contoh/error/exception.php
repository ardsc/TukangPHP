<?php

/**
* @method GET
*/
return function () {

    // exception seko njero callback ora bakal nggawe halaman putih —
    // dicekel set_exception_handler, dicathet lengkap, banjur dirender
    // manut APP_DEBUG lan header Accept
    throw new RuntimeException("Sengaja mbledhos kanggo nduduhake error handler");
};
