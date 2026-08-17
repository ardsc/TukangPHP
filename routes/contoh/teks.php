<?php

/**
* @method GET
*/
return function () {

    // apa wae sing dudu array metu dadi text/plain — ora dibungkus JSON,
    // ora diwenehi tag HTML
    return "Halo seko TukangPHP.\n"
        . "Route iki mbalekake string, dadi Content-Type-e text/plain; charset=UTF-8.\n"
        . "Bandhingake karo /contoh sing mbalekake array lan dadi application/json.\n";
};
