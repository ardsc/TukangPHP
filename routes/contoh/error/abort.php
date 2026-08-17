<?php

/**
* @method GET
*/
return function () {

    // abort() nggawe HttpException. Pesene dianggep pancen ditulis kanggo
    // klien, dadi tetep katon senajan mode production.
    abort(404, "Barang sing kokgoleki ora ono ing katalog");
};
