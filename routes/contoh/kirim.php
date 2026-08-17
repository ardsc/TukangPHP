<?php

/**
* @method POST
*/
return function () {

    // dijajal nganggo GET bakal oleh 405 + header Allow: POST
    $data = Request::data();

    return [
        "message" => "Body ditampa",
        "content_type" => isset($_SERVER["CONTENT_TYPE"]) ? $_SERVER["CONTENT_TYPE"] : null,
        "data" => $data,
    ];
};
