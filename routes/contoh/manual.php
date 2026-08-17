<?php

/**
* @method GET
*/
return function () {

    // Route sing pengin ngatur response-e dhewe: gawe response nganggo
    // Response::*, banjur mbalekake null. Framework ora bakal nempel
    // header maneh sawise kuwi.
    Response::json([
        "message" => "Response iki digawe langsung liwat Response::json()",
        "status_khusus" => 201,
    ], 201);

    return null;
};
