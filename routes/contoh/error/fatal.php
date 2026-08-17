<?php

/**
* @method GET
*/
return function () {

    // fatal error ora bisa dicekel set_error_handler; sing nangkep iki
    // register_shutdown_function ing core/errors.php
    fungsiSingPancenOraTauAno();

    return ["ora" => "bakal tekan kene"];
};
